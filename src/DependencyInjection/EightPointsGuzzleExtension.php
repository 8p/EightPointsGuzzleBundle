<?php

namespace EightPoints\Bundle\GuzzleBundle\DependencyInjection;

use EightPoints\Bundle\GuzzleBundle\Log\Logger;
use EightPoints\Bundle\GuzzleBundle\PluginInterface;
use EightPoints\Bundle\GuzzleBundle\Twig\Extension\DebugExtension;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\HandlerStack;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\BadMethodCallException;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\ExpressionLanguage\Expression;

class EightPointsGuzzleExtension extends Extension
{
    /** @var PluginInterface[] */
    protected array $plugins;

    /**
     * @param PluginInterface[] $plugins
     */
    public function __construct(array $plugins = [])
    {
        $this->plugins = $plugins;
    }

    /**
     * @param array<int, array<string, mixed>> $config
     */
    public function getConfiguration(array $config, ContainerBuilder $container): Configuration
    {
        return new Configuration($this->getAlias(), (bool) $container->getParameter('kernel.debug'), $this->plugins);
    }

    /**
     * Loads the Guzzle configuration.
     *
     * @param array<int, array<string, mixed>> $configs an array of configuration settings
     * @param ContainerBuilder $container a ContainerBuilder instance
     *
     * @throws BadMethodCallException
     * @throws InvalidArgumentException
     * @throws \Exception
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configPath = implode(DIRECTORY_SEPARATOR, [__DIR__, '..', 'Resources', 'config']);
        $loader = new PhpFileLoader($container, new FileLocator($configPath));

        $loader->load('services.php');

        $configuration = new Configuration($this->getAlias(), (bool) $container->getParameter('kernel.debug'), $this->plugins);
        $config = $this->processConfiguration($configuration, $configs);
        $logging = $config['logging'] === true;
        $profiling = $config['profiling'] === true;

        foreach ($this->plugins as $plugin) {
            $container->addObjectResource(new \ReflectionClass(get_class($plugin)));
            $plugin->load($config, $container);
        }

        foreach ($config['clients'] as $name => $options) {
            $options['logging'] = $logging ? ($options['logging'] ?? true) : false;

            $this->createHandler($container, $name, $options, $profiling);

            $argument = [
                'base_uri' => $options['base_url'],
                // reference the handler stack service, so the client and the service share one HandlerStack instance
                'handler' => new Reference($this->getHandlerStackServiceName($name)),
            ];

            // if present, add default options to the constructor argument for the Guzzle client
            if (isset($options['options']) && is_array($options['options'])) {
                foreach ($options['options'] as $key => $value) {
                    if ($value === null || (is_array($value) && count($value) === 0)) {
                        continue;
                    }

                    // When cookies=true, Guzzle would keep a CookieJar on the singleton client.
                    // Inject a resettable jar so long-running workers (FrankenPHP) do not leak cookies.
                    if ($key === 'cookies' && $value === true) {
                        $argument[$key] = new Reference($this->defineCookieJar($container, $name));
                        continue;
                    }

                    $argument[$key] = $value;
                }
            }

            $client = new Definition($options['class']);
            $client->addArgument($argument);
            $client->setPublic(true);
            $client->setLazy($options['lazy']);

            // set service name based on client name
            $serviceName = sprintf('%s.client.%s', $this->getAlias(), $name);
            $container->setDefinition($serviceName, $client);

            if ('%eight_points_guzzle.http_client.class%' !== $options['class']) {
                $container->registerAliasForArgument($serviceName, $options['class'], $name . 'Client');
            }

            $container->registerAliasForArgument($serviceName, ClientInterface::class, $name . 'Client');
        }

        $clientsWithLogging = array_filter($config['clients'], function ($options) use ($logging) {
            return $options['logging'] !== false && $logging !== false;
        });

        if (count($clientsWithLogging) > 0) {
            $this->defineTwigDebugExtension($container);
            $this->defineDataCollector($container, $config['slow_response_time'] / 1000);
            $this->defineFormatter($container);
            $this->defineSymfonyLogFormatter($container);
            $this->defineSymfonyLogMiddleware($container);
        }
    }

    /**
     * Registers the handler stack of the client as the "eight_points_guzzle.handler_stack.<client>" service.
     *
     * @todo 10.0: return the service id instead of the Definition (it is not used by load() anymore)
     *
     * @param array<string, mixed> $options
     *
     * @throws BadMethodCallException
     * @throws InvalidArgumentException
     */
    protected function createHandler(ContainerBuilder $container, string $clientName, array $options, bool $profiling): Definition
    {
        // Event Dispatching service
        $eventServiceName = sprintf('eight_points_guzzle.middleware.event_dispatch.%s', $clientName);
        $eventService = $this->createEventMiddleware($clientName);
        $container->setDefinition($eventServiceName, $eventService);

        // Create the event Dispatch Middleware
        $eventExpression = new Expression(sprintf("service('%s').dispatchEvent()", $eventServiceName));

        $handler = new Definition(HandlerStack::class);
        $handler->setFactory([HandlerStack::class, 'create']);
        if (isset($options['handler'])) {
            $handlerServiceName = sprintf('eight_points_guzzle.handler.%s', $clientName);
            $handlerService = new Definition($options['handler']);
            $container->setDefinition($handlerServiceName, $handlerService);

            $handler->addArgument(new Reference($handlerServiceName));
        }
        $handler->setPublic(true);
        $handler->setLazy($options['lazy']);

        $container->setDefinition($this->getHandlerStackServiceName($clientName), $handler);

        if ($profiling) {
            $this->defineProfileMiddleware($container, $handler, $clientName);
        }

        foreach ($this->plugins as $plugin) {
            if (isset($options['plugin'][$plugin->getPluginName()])) {
                $plugin->loadForClient($options['plugin'][$plugin->getPluginName()], $container, $clientName, $handler);
            }
        }

        $logMode = $this->convertLogMode($options['logging']);
        if ($logMode > Logger::LOG_MODE_NONE) {
            $loggerName = $this->defineLogger($container, $logMode, $clientName);
            $this->defineLogMiddleware($container, $handler, $clientName, $loggerName);
            $this->defineRequestTimeMiddleware($container, $handler, $clientName, $loggerName);

            // load() always passes "log_channel" (the configuration has a default), but a subclass can call this
            // protected method with options built before the option existed (9.1)
            $logChannel = $options['log_channel'] ?? Configuration::DEFAULT_LOG_CHANNEL;
            if ($logChannel === Configuration::DEFAULT_LOG_CHANNEL) {
                $this->attachSymfonyLogMiddlewareToHandler($handler);
            } else {
                $this->attachClientSymfonyLogMiddlewareToHandler($container, $handler, $clientName, $logChannel);
            }
        }

        // goes on the end of the stack.
        $handler->addMethodCall('unshift', [$eventExpression, 'events']);

        return $handler;
    }

    private function getHandlerStackServiceName(string $clientName): string
    {
        return sprintf('eight_points_guzzle.handler_stack.%s', $clientName);
    }

    private function convertLogMode(bool|int $logMode): int
    {
        if ($logMode === true) {
            return Logger::LOG_MODE_REQUEST_AND_RESPONSE;
        } elseif ($logMode === false) {
            return Logger::LOG_MODE_NONE;
        }

        return $logMode;
    }

    protected function defineTwigDebugExtension(ContainerBuilder $container): void
    {
        $twigDebugExtensionDefinition = new Definition(DebugExtension::class);
        $twigDebugExtensionDefinition->addTag('twig.extension');
        $twigDebugExtensionDefinition->setPublic(false);
        $container->setDefinition('eight_points_guzzle.twig_extension.debug', $twigDebugExtensionDefinition);
    }

    /**
     * Define Logger
     *
     * @throws BadMethodCallException
     */
    protected function defineLogger(ContainerBuilder $container, int $logMode, string $clientName): string
    {
        $loggerDefinition = new Definition('%eight_points_guzzle.logger.class%');
        $loggerDefinition->setPublic(false);
        $loggerDefinition->setArgument(0, $logMode);
        $loggerDefinition->addTag('eight_points_guzzle.logger');
        $loggerDefinition->addTag('kernel.reset', ['method' => 'reset']);

        $loggerName = sprintf('eight_points_guzzle.%s_logger', $clientName);
        $container->setDefinition($loggerName, $loggerDefinition);

        return $loggerName;
    }

    /**
     * Define Data Collector
     *
     * @throws BadMethodCallException
     */
    protected function defineDataCollector(ContainerBuilder $container, float $slowResponseTime): void
    {
        $dataCollectorDefinition = new Definition('%eight_points_guzzle.data_collector.class%');
        $dataCollectorDefinition->addArgument(array_map(function ($loggerId): Reference {
            return new Reference($loggerId);
        }, array_keys($container->findTaggedServiceIds('eight_points_guzzle.logger'))));

        $dataCollectorDefinition->addArgument($slowResponseTime);
        $dataCollectorDefinition->setPublic(false);
        $dataCollectorDefinition->addTag('data_collector', [
            'id' => 'eight_points_guzzle',
            'template' => '@EightPointsGuzzle/debug.html.twig',
        ]);
        $container->setDefinition('eight_points_guzzle.data_collector', $dataCollectorDefinition);
    }

    /**
     * Define Formatter
     *
     * @throws BadMethodCallException
     */
    protected function defineFormatter(ContainerBuilder $container): void
    {
        $formatterDefinition = new Definition('%eight_points_guzzle.formatter.class%');
        $formatterDefinition->setPublic(true);
        $container->setDefinition('eight_points_guzzle.formatter', $formatterDefinition);
    }

    /**
     * Define Request Time Middleware
     */
    protected function defineRequestTimeMiddleware(ContainerBuilder $container, Definition $handler, string $clientName, string $loggerName): void
    {
        $requestTimeMiddlewareDefinitionName = sprintf('eight_points_guzzle.middleware.request_time.%s', $clientName);
        $requestTimeMiddlewareDefinition = new Definition('%eight_points_guzzle.middleware.request_time.class%');
        $requestTimeMiddlewareDefinition->addArgument(new Reference($loggerName));
        $requestTimeMiddlewareDefinition->addArgument(new Reference('eight_points_guzzle.data_collector'));
        $requestTimeMiddlewareDefinition->setPublic(true);
        $container->setDefinition($requestTimeMiddlewareDefinitionName, $requestTimeMiddlewareDefinition);

        $requestTimeExpression = new Expression(sprintf("service('%s')", $requestTimeMiddlewareDefinitionName));
        $handler->addMethodCall('after', ['log', $requestTimeExpression, 'request_time']);
    }

    /**
     * Define Log Middleware for client
     */
    protected function defineLogMiddleware(ContainerBuilder $container, Definition $handler, string $clientName, string $loggerName): void
    {
        $logMiddlewareDefinitionName = sprintf('eight_points_guzzle.middleware.log.%s', $clientName);
        $logMiddlewareDefinition = new Definition('%eight_points_guzzle.middleware.log.class%');
        $logMiddlewareDefinition->addArgument(new Reference($loggerName));
        $logMiddlewareDefinition->addArgument(new Reference('eight_points_guzzle.formatter'));
        $logMiddlewareDefinition->setPublic(true);
        $container->setDefinition($logMiddlewareDefinitionName, $logMiddlewareDefinition);

        $logExpression = new Expression(sprintf("service('%s').log()", $logMiddlewareDefinitionName));
        $handler->addMethodCall('push', [$logExpression, 'log']);
    }

    /**
     * Define Profile Middleware for client
     */
    protected function defineProfileMiddleware(ContainerBuilder $container, Definition $handler, string $clientName): void
    {
        $profileMiddlewareDefinitionName = sprintf('eight_points_guzzle.middleware.profile.%s', $clientName);
        $profileMiddlewareDefinition = new Definition('%eight_points_guzzle.middleware.profile.class%');
        $profileMiddlewareDefinition->addArgument(new Reference('debug.stopwatch'));
        $profileMiddlewareDefinition->setPublic(true);
        $container->setDefinition($profileMiddlewareDefinitionName, $profileMiddlewareDefinition);

        $profileExpression = new Expression(sprintf("service('%s').profile()", $profileMiddlewareDefinitionName));
        $handler->addMethodCall('push', [$profileExpression, 'profile']);
    }

    protected function attachSymfonyLogMiddlewareToHandler(Definition $handler): void
    {
        $logExpression = new Expression(sprintf("service('%s')", 'eight_points_guzzle.middleware.symfony_log'));
        $handler->addMethodCall('push', [$logExpression, 'symfony_log']);
    }

    /**
     * Logs the requests of the client to its own Monolog channel (the "log_channel" option),
     * instead of the shared "eight_points_guzzle.middleware.symfony_log" service.
     *
     * Its definition comes from createSymfonyLogMiddlewareDefinition(), not from defineSymfonyLogMiddleware(),
     * so overriding defineSymfonyLogMiddleware() or attachSymfonyLogMiddlewareToHandler() in a subclass
     * does not affect clients with their own channel.
     */
    private function attachClientSymfonyLogMiddlewareToHandler(ContainerBuilder $container, Definition $handler, string $clientName, string $logChannel): void
    {
        $logMiddlewareDefinitionName = sprintf('eight_points_guzzle.middleware.symfony_log.%s', $clientName);
        $container->setDefinition($logMiddlewareDefinitionName, $this->createSymfonyLogMiddlewareDefinition($logChannel));

        $logExpression = new Expression(sprintf("service('%s')", $logMiddlewareDefinitionName));
        $handler->addMethodCall('push', [$logExpression, 'symfony_log']);
    }

    /**
     * Create Middleware For dispatching events
     */
    protected function createEventMiddleware(string $name): Definition
    {
        $eventMiddleWare = new Definition('%eight_points_guzzle.middleware.event_dispatcher.class%');
        $eventMiddleWare->addArgument(new Reference('event_dispatcher'));
        $eventMiddleWare->addArgument($name);
        $eventMiddleWare->setPublic(true);

        return $eventMiddleWare;
    }

    protected function defineSymfonyLogFormatter(ContainerBuilder $container): void
    {
        $formatterDefinition = new Definition('%eight_points_guzzle.symfony_log_formatter.class%');
        $formatterDefinition->setArguments(['%eight_points_guzzle.symfony_log_formatter.pattern%']);
        $formatterDefinition->setPublic(true);
        $container->setDefinition('eight_points_guzzle.symfony_log_formatter', $formatterDefinition);
    }

    protected function defineSymfonyLogMiddleware(ContainerBuilder $container): void
    {
        $container->setDefinition('eight_points_guzzle.middleware.symfony_log', $this->createSymfonyLogMiddlewareDefinition(Configuration::DEFAULT_LOG_CHANNEL));
    }

    /**
     * Definition of the middleware that writes the requests to the Symfony logger, on the given Monolog channel.
     */
    private function createSymfonyLogMiddlewareDefinition(string $logChannel): Definition
    {
        $logMiddlewareDefinition = new Definition('%eight_points_guzzle.middleware.symfony_log.class%');
        $logMiddlewareDefinition->addArgument(new Reference('logger'));
        $logMiddlewareDefinition->addArgument(new Reference('eight_points_guzzle.symfony_log_formatter'));
        $logMiddlewareDefinition->setPublic(true);
        $logMiddlewareDefinition->addTag('monolog.logger', ['channel' => $logChannel]);

        return $logMiddlewareDefinition;
    }

    /**
     * Define a CookieJar that is cleared between requests (worker / FrankenPHP safe).
     *
     * @return string service id
     */
    protected function defineCookieJar(ContainerBuilder $container, string $clientName): string
    {
        $cookieJarServiceName = sprintf('eight_points_guzzle.cookie_jar.%s', $clientName);

        if (!$container->hasDefinition($cookieJarServiceName)) {
            $cookieJarDefinition = new Definition(CookieJar::class);
            $cookieJarDefinition->setPublic(false);
            $cookieJarDefinition->addTag('kernel.reset', ['method' => 'clear']);
            $container->setDefinition($cookieJarServiceName, $cookieJarDefinition);
        }

        return $cookieJarServiceName;
    }

    /**
     * Returns alias of extension
     */
    public function getAlias(): string
    {
        return 'eight_points_guzzle';
    }
}
