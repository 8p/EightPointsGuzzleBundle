<?php

namespace EightPoints\Bundle\GuzzleBundle\Tests\DependencyInjection;

use EightPoints\Bundle\GuzzleBundle\DependencyInjection\Configuration;
use EightPoints\Bundle\GuzzleBundle\DependencyInjection\EightPointsGuzzleExtension;
use EightPoints\Bundle\GuzzleBundle\Log\DevNullLogger;
use EightPoints\Bundle\GuzzleBundle\Middleware\SymfonyLogMiddleware;
use EightPoints\Bundle\GuzzleBundle\PluginInterface;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Stopwatch\Stopwatch;

class EightPointsGuzzleExtensionTest extends TestCase
{
    public function testGuzzleExtension(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);

        // test Client
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api'));
        $testApi = $container->get('eight_points_guzzle.client.test_api');
        $this->assertInstanceOf(Client::class, $testApi);
        $this->assertEquals(new Uri('//api.domain.tld/path'), $testApi->getConfig('base_uri'));

        if (method_exists($container, 'registerAliasForArgument')) {
            $this->assertTrue($container->hasAlias(ClientInterface::class . ' $testApiClient'));
            $this->assertSame($testApi, $container->get(ClientInterface::class . ' $testApiClient'));

            $this->assertFalse($container->hasAlias('%eight_points_guzzle.http_client.class% $testApiClient'));
        }

        // test Services
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.event_dispatch.test_api'));

        // test Client with custom class
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api_with_custom_class'));
        $definition = $container->getDefinition('eight_points_guzzle.client.test_api_with_custom_class');
        $this->assertSame(CustomClient::class, $definition->getClass());

        if (method_exists($container, 'registerAliasForArgument')) {
            $testApi = $container->get('eight_points_guzzle.client.test_api_with_custom_class');
            $this->assertTrue($container->hasAlias(CustomClient::class . ' $testApiWithCustomClassClient'));
            $this->assertSame($testApi, $container->get(ClientInterface::class . ' $testApiWithCustomClassClient'));
        }

        // test Client with custom handler
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api_with_custom_handler'));
        /** @var ClientInterface $client */
        $client = $container->get('eight_points_guzzle.client.test_api_with_custom_handler');
        $this->assertInstanceOf(HandlerStack::class, $client->getConfig('handler'));

        // The handler property doesn't have a setter so we have to use reflection to get to its value
        $handlerStackRefl = new \ReflectionClass($client->getConfig('handler'));
        $handler = $handlerStackRefl->getProperty('handler');

        $this->assertInstanceOf(MockHandler::class, $handler->getValue($client->getConfig('handler')));
    }

    public function testOverwriteHttpClientClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.http_client.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.client.test_api')
        );
    }

    public function testOverrideFormatterClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.formatter.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.formatter')
        );
    }

    public function testOverrideSymfonyLogFormatterClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.symfony_log_formatter.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.symfony_log_formatter')
        );
    }

    public function testOverrideSymfonyLogFormatterPatternClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.symfony_log_formatter.pattern', '{uri} {code}');

        $container->compile();

        $this->assertEquals(
            '{uri} {code}',
            $container->getDefinition('eight_points_guzzle.symfony_log_formatter')->getArgument(0)
        );
    }

    public function testOverrideDataCollectorClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.data_collector.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.data_collector')
        );
    }

    public function testOverrideLoggerClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.logger.class', DevNullLogger::class);

        $this->assertInstanceOf(
            DevNullLogger::class,
            $container->get('eight_points_guzzle.test_api_logger')
        );
    }

    public function testOverrideLogMiddlewareClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.middleware.log.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.middleware.log.test_api')
        );
    }

    public function testOverrideSymfonyLogMiddlewareClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.middleware.symfony_log.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.middleware.symfony_log')
        );
    }

    public function testOverrideEventDispatchMiddlewareClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.middleware.event_dispatcher.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.middleware.event_dispatch.test_api')
        );
    }

    public function testOverrideRequestTimeMiddlewareClass(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);
        $container->setParameter('eight_points_guzzle.middleware.request_time.class', \stdClass::class);

        $this->assertInstanceOf(
            \stdClass::class,
            $container->get('eight_points_guzzle.middleware.request_time.test_api')
        );
    }

    public function testLoadWithLogging(): void
    {
        $config = $this->getConfigs();
        $config[0]['logging'] = true;

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($config, $container);

        // test Client
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api_with_custom_class'));

        // test Services
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.log.test_api'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.event_dispatch.test_api'));

        // test logging services (logger, data collector and log middleware for each client)
        foreach (['test_api', 'test_api_with_custom_class', 'test_api_with_custom_handler'] as $clientName) {
            $this->assertTrue($container->hasDefinition(sprintf('eight_points_guzzle.%s_logger', $clientName)));
        }
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.data_collector'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.formatter'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.symfony_log_formatter'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.twig_extension.debug'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.symfony_log'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.log.test_api'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.log.test_api_with_custom_class'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.request_time.test_api'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.request_time.test_api_with_custom_class'));

        // test log middleware in handler of the client
        $this->assertCount(1, $this->getClientLogMiddleware($container, 'eight_points_guzzle.client.test_api'));
        $this->assertCount(1, $this->getClientLogMiddleware($container, 'eight_points_guzzle.client.test_api_with_custom_class'));
    }

    public function testLoadWithLoggingSpecificClient(): void
    {
        $config = $this->getConfigs();
        $config[0]['clients']['test_api_with_custom_class']['logging'] = false;

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($config, $container);

        // test Client
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api_with_custom_class'));

        // test logging services (logger, data collector and log middleware for each client)
        $clientLoggingStatuses = [
            'test_api' => true,
            'test_api_with_custom_class' => false,
            'test_api_with_custom_handler' => true,
        ];
        foreach ($clientLoggingStatuses as $clientName => $expectedStatus) {
            $this->assertSame($expectedStatus, $container->hasDefinition(sprintf('eight_points_guzzle.%s_logger', $clientName)));
            $this->assertSame($expectedStatus, $container->hasDefinition(sprintf('eight_points_guzzle.middleware.log.%s', $clientName)));
            $this->assertSame($expectedStatus, $container->hasDefinition(sprintf('eight_points_guzzle.middleware.request_time.%s', $clientName)));

            // test log middleware in handler of the client
            $this->assertCount($expectedStatus ? 1 : 0, $this->getClientLogMiddleware($container, sprintf('eight_points_guzzle.client.%s', $clientName)));
        }

        $this->assertTrue($container->hasDefinition('eight_points_guzzle.data_collector'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.formatter'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.symfony_log_formatter'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.twig_extension.debug'));
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.symfony_log'));
    }

    /**
     * @see https://github.com/8p/EightPointsGuzzleBundle/issues/318
     */
    public function testLoadWithLogChannel(): void
    {
        $config = $this->getConfigs();
        $config[0]['logging'] = true;
        $config[0]['clients']['test_api']['log_channel'] = 'payment_api';
        $config[0]['clients']['test_api_with_custom_class']['log_channel'] = 'crm_api';
        $config[0]['clients']['test_api_with_custom_class']['logging'] = false;

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($config, $container);

        // the client with its own channel gets its own middleware, tagged with that channel
        $this->assertTrue($container->hasDefinition('eight_points_guzzle.middleware.symfony_log.test_api'));
        $middleware = $container->getDefinition('eight_points_guzzle.middleware.symfony_log.test_api');
        $this->assertSame('%eight_points_guzzle.middleware.symfony_log.class%', $middleware->getClass());
        $this->assertEquals([new Reference('logger'), new Reference('eight_points_guzzle.symfony_log_formatter')], $middleware->getArguments());
        $this->assertSame([['channel' => 'payment_api']], $middleware->getTag('monolog.logger'));
        $this->assertSame(["service('eight_points_guzzle.middleware.symfony_log.test_api')"], $this->getClientSymfonyLogMiddleware($container, 'eight_points_guzzle.client.test_api'));

        // the client without the option keeps using the shared middleware and the default channel
        $this->assertFalse($container->hasDefinition('eight_points_guzzle.middleware.symfony_log.test_api_with_custom_handler'));
        $this->assertSame([['channel' => 'eight_points_guzzle']], $container->getDefinition('eight_points_guzzle.middleware.symfony_log')->getTag('monolog.logger'));
        $this->assertSame(["service('eight_points_guzzle.middleware.symfony_log')"], $this->getClientSymfonyLogMiddleware($container, 'eight_points_guzzle.client.test_api_with_custom_handler'));

        // the client without logging gets no middleware
        $this->assertFalse($container->hasDefinition('eight_points_guzzle.middleware.symfony_log.test_api_with_custom_class'));
        $this->assertSame([], $this->getClientSymfonyLogMiddleware($container, 'eight_points_guzzle.client.test_api_with_custom_class'));

        $container->compile();
        $this->assertInstanceOf(
            SymfonyLogMiddleware::class,
            $container->get('eight_points_guzzle.middleware.symfony_log.test_api')
        );
    }

    public function testLoadWithLogChannelSharedByClients(): void
    {
        $config = $this->getConfigs();
        $config[0]['logging'] = true;
        $config[0]['clients']['test_api']['log_channel'] = 'partner_api';
        $config[0]['clients']['test_api_with_custom_class']['log_channel'] = 'partner_api';
        // the default channel set explicitly keeps the shared middleware
        $config[0]['clients']['test_api_with_custom_handler']['log_channel'] = 'eight_points_guzzle';

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($config, $container);

        foreach (['test_api', 'test_api_with_custom_class'] as $clientName) {
            $serviceName = sprintf('eight_points_guzzle.middleware.symfony_log.%s', $clientName);
            $this->assertSame([['channel' => 'partner_api']], $container->getDefinition($serviceName)->getTag('monolog.logger'));
            $this->assertSame([sprintf("service('%s')", $serviceName)], $this->getClientSymfonyLogMiddleware($container, sprintf('eight_points_guzzle.client.%s', $clientName)));
        }

        $this->assertFalse($container->hasDefinition('eight_points_guzzle.middleware.symfony_log.test_api_with_custom_handler'));
        $this->assertSame(["service('eight_points_guzzle.middleware.symfony_log')"], $this->getClientSymfonyLogMiddleware($container, 'eight_points_guzzle.client.test_api_with_custom_handler'));
    }

    public function testLoadWithLogChannelWithoutLogging(): void
    {
        $config = $this->getConfigs();
        $config[0]['logging'] = false;
        $config[0]['clients']['test_api']['log_channel'] = 'payment_api';

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($config, $container);

        $this->assertFalse($container->hasDefinition('eight_points_guzzle.middleware.symfony_log.test_api'));
        $this->assertSame([], $this->getClientSymfonyLogMiddleware($container, 'eight_points_guzzle.client.test_api'));
        $this->assertSame([], $container->findTaggedServiceIds('monolog.logger'));
    }

    public function testLogChannelFromEnvironmentVariableIsRejected(): void
    {
        $container = $this->createContainer();
        $container->registerExtension(new EightPointsGuzzleExtension());
        $container->loadFromExtension('eight_points_guzzle', [
            'logging' => true,
            'clients' => ['test_api' => ['log_channel' => '%env(LOG_CHANNEL)%']],
        ]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('environment variables are not supported');

        $container->compile();
    }

    public function testLoadWithoutLogging(): void
    {
        $config = $this->getConfigs();
        $config[0]['logging'] = false;

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($config, $container);

        // test logging services (logger, data collector and log middleware for each client)
        $clientLoggingStatuses = [
            'test_api' => false,
            'test_api_with_custom_class' => false,
            'test_api_with_custom_handler' => false,
        ];
        foreach ($clientLoggingStatuses as $clientName => $expectedStatus) {
            $this->assertSame($expectedStatus, $container->hasDefinition(sprintf('eight_points_guzzle.%s_logger', $clientName)));
            $this->assertSame($expectedStatus, $container->hasDefinition(sprintf('eight_points_guzzle.middleware.log.%s', $clientName)));
            $this->assertSame($expectedStatus, $container->hasDefinition(sprintf('eight_points_guzzle.middleware.request_time.%s', $clientName)));

            // test log middleware in handler of the client
            $this->assertCount($expectedStatus ? 1 : 0, $this->getClientLogMiddleware($container, sprintf('eight_points_guzzle.client.%s', $clientName)));
        }

        $this->assertFalse($container->hasDefinition('eight_points_guzzle.data_collector'));
        $this->assertFalse($container->hasDefinition('eight_points_guzzle.formatter'));
        $this->assertFalse($container->hasDefinition('eight_points_guzzle.symfony_log_formatter'));
        $this->assertFalse($container->hasDefinition('eight_points_guzzle.twig_extension.debug'));
        $this->assertFalse($container->hasDefinition('eight_points_guzzle.middleware.symfony_log'));
    }

    public function testGetConfiguration(): void
    {
        $extension = new EightPointsGuzzleExtension();
        $configuration = $extension->getConfiguration([], $this->createContainer());

        $this->assertInstanceOf(Configuration::class, $configuration);
    }

    public function testLoadWithPlugin(): void
    {
        $plugin = $this->createMock(PluginInterface::class);
        $plugin->method('getPluginName')
            ->willReturn('test');

        $plugin->expects($this->once())
            ->method('addConfiguration');

        $plugin->expects($this->once())
            ->method('load');

        $plugin->expects($this->once())
            ->method('loadForClient');

        $config = [
            [
                'clients' => [
                    'test_api' => [
                        'base_url' => '//api.domain.tld/path',
                        'plugin' => [
                            'test' => [],
                        ],
                    ],
                ],
            ],
        ];

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension([$plugin]);
        $extension->load($config, $container);
    }

    public function testLoadWithoutPlugin(): void
    {
        $plugin = $this->createMock(PluginInterface::class);
        $plugin->method('getPluginName')
            ->willReturn('test');

        $config = [
            [
                'clients' => [
                    'client_with_plugin' => [
                        'base_url' => '//api.domain.tld/path',
                        'plugin' => [
                            'test' => [],
                        ],
                    ],
                    'client_without_plugin' => [
                        'base_url' => '//api.domain.tld/path',
                    ],
                ],
            ],
        ];

        $plugin->expects($this->once())
            ->method('loadForClient');

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension([$plugin]);
        $extension->load($config, $container);
    }

    public function testLoadWithOptions(): void
    {
        $config = [
            [
                'clients' => [
                    'test_api' => [
                        'base_url' => '//api.domain.tld/path',
                        'options' => [
                            'auth' => ['acme', 'pa55w0rd'],
                            'headers' => [
                                'Accept' => 'application/json',
                            ],
                            'timeout' => 30,
                        ],
                    ],
                ],
            ],
        ];

        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($config, $container);

        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api'));
        $definition = $container->getDefinition('eight_points_guzzle.client.test_api');
        $this->assertCount(1, $definition->getArguments());

        $expectedDefinitionFirstArgumentSubset = [
            'base_uri' => '//api.domain.tld/path',
            'auth' => ['acme', 'pa55w0rd'],
            'headers' => [
                'Accept' => 'application/json',
            ],
            'timeout' => 30.0,
        ];

        $actualDefinitionFirstArgumentSubset = $definition->getArgument(0);

        foreach ($expectedDefinitionFirstArgumentSubset as $expectedKey => $expectedValue) {
            $this->assertArrayHasKey($expectedKey, $actualDefinitionFirstArgumentSubset);
            $this->assertSame($expectedValue, $actualDefinitionFirstArgumentSubset[$expectedKey]);
        }
    }

    /**
     * @see https://github.com/8p/EightPointsGuzzleBundle/issues/235
     */
    public function testLoggerHasKernelResetTag(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $config = $this->getConfigs();
        $config[0]['logging'] = true;
        $extension->load($config, $container);

        $loggerDefinition = $container->getDefinition('eight_points_guzzle.test_api_logger');
        $this->assertTrue($loggerDefinition->hasTag('kernel.reset'));
        $this->assertSame([['method' => 'reset']], $loggerDefinition->getTag('kernel.reset'));
    }

    public function testCookiesTrueInjectsResettableCookieJar(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $config = $this->getConfigs();
        $config[0]['clients']['test_api']['options']['cookies'] = true;
        $extension->load($config, $container);

        $this->assertTrue($container->hasDefinition('eight_points_guzzle.cookie_jar.test_api'));
        $cookieJarDefinition = $container->getDefinition('eight_points_guzzle.cookie_jar.test_api');
        $this->assertSame(CookieJar::class, $cookieJarDefinition->getClass());
        $this->assertTrue($cookieJarDefinition->hasTag('kernel.reset'));
        $this->assertSame([['method' => 'clear']], $cookieJarDefinition->getTag('kernel.reset'));

        $clientArgument = $container->getDefinition('eight_points_guzzle.client.test_api')->getArgument(0);
        $this->assertArrayHasKey('cookies', $clientArgument);
        $this->assertInstanceOf(Reference::class, $clientArgument['cookies']);
        $this->assertSame('eight_points_guzzle.cookie_jar.test_api', (string) $clientArgument['cookies']);

        $client = $container->get('eight_points_guzzle.client.test_api');
        $this->assertInstanceOf(CookieJar::class, $client->getConfig('cookies'));
    }

    /**
     * @see https://github.com/8p/EightPointsGuzzleBundle/issues/177
     */
    public function testClientUsesHandlerStackService(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $config = $this->getConfigs();
        $config[0]['clients']['test_api_lazy'] = ['lazy' => true];
        $extension->load($config, $container);
        $container->compile();

        // swapping the handler on the service affects the client, also for lazy clients
        foreach (['test_api', 'test_api_with_custom_class', 'test_api_lazy'] as $clientName) {
            /** @var HandlerStack $handlerStack */
            $handlerStack = $container->get(sprintf('eight_points_guzzle.handler_stack.%s', $clientName));
            $handlerStack->setHandler(new MockHandler([new Response(418)]));

            /** @var Client $client */
            $client = $container->get(sprintf('eight_points_guzzle.client.%s', $clientName));
            $response = $client->request('GET', 'http://api.domain.tld/', ['http_errors' => false]);
            $this->assertSame(418, $response->getStatusCode());
        }
    }

    public function testCompilation(): void
    {
        $container = $this->createContainer();
        $extension = new EightPointsGuzzleExtension();
        $extension->load($this->getConfigs(), $container);

        $container->compile();

        $this->assertInstanceOf(Client::class, $container->get('eight_points_guzzle.client.test_api'));
        $this->assertInstanceOf(CustomClient::class, $container->get('eight_points_guzzle.client.test_api_with_custom_class'));
        $this->assertInstanceOf(Client::class, $container->get('eight_points_guzzle.client.test_api_with_custom_handler'));
    }

    public function testMergingOfConfigurations(): void
    {
        $container = $this->createContainer();
        $container->registerExtension(new EightPointsGuzzleExtension());
        $container->setResourceTracking(false);
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Fixtures/config'));
        $loader->load('test_api_1.yaml');
        $loader->load('test_api_2.yaml');
        $container->compile();

        $this->assertTrue($container->hasDefinition('eight_points_guzzle.client.test_api'));
        $this->assertEquals(
            ['foobar' => 'test', 'foobaz' => 'test'],
            $container->getDefinition('eight_points_guzzle.client.test_api')->getArgument(0)['headers']
        );

        $this->assertEquals(
            ['param1' => 1, 'param2' => 2],
            $container->getDefinition('eight_points_guzzle.client.test_api')->getArgument(0)['form_params']
        );
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', true);
        $container->set('event_dispatcher', $this->createMock(EventDispatcherInterface::class));
        $container->set('logger', $this->createMock(LoggerInterface::class));
        $container->set('debug.stopwatch', $this->createMock(Stopwatch::class));

        return $container;
    }

    private function getConfigs(): array
    {
        return [
            [
                'clients' => [
                    'test_api' => [
                        'base_url' => '//api.domain.tld/path',
                        'plugin' => [],
                    ],
                    'test_api_with_custom_class' => [
                        'class' => CustomClient::class,
                    ],
                    'test_api_with_custom_handler' => [
                        'handler' => 'GuzzleHttp\Handler\MockHandler',
                    ],
                ],
            ],
        ];
    }

    protected function getClientLogMiddleware(ContainerBuilder $container, string $clientName): array
    {
        $this->assertCount(1, $container->getDefinition($clientName)->getArguments());
        $clientOptions = $container->getDefinition($clientName)->getArgument(0);
        $this->assertArrayHasKey('handler', $clientOptions);

        $this->assertInstanceOf(Reference::class, $clientOptions['handler']);
        $handler = $container->getDefinition((string) $clientOptions['handler']);

        return array_filter($handler->getMethodCalls(), function (array $a) {
            return isset($a[1][1]) && $a[1][1] === 'log';
        });
    }

    /**
     * @return string[] the expressions of the middlewares pushed as "symfony_log" onto the handler stack of the client
     */
    private function getClientSymfonyLogMiddleware(ContainerBuilder $container, string $clientName): array
    {
        $clientOptions = $container->getDefinition($clientName)->getArgument(0);
        $handler = $container->getDefinition((string) $clientOptions['handler']);

        $calls = array_filter($handler->getMethodCalls(), function (array $call) {
            return $call[0] === 'push' && ($call[1][1] ?? null) === 'symfony_log';
        });

        return array_values(array_map(function (array $call) {
            return (string) $call[1][0];
        }, $calls));
    }
}

class CustomClient extends Client
{
}
