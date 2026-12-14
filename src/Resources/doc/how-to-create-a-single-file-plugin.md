# How to create a single-file plugin

The possibility of creating plugins was introduced in version [7.0][1] of Guzzle Bundle and several plugins have already been published and downloaded thousands of times.

Let’s see how easy it is to create your own single-file plugin!

### Middleware

> If you are not familiar with `middleware` definition, then first read this great article provided by Guzzle team: 
> [http://docs.guzzlephp.org/en/stable/handlers-and-middleware.html#middleware][7]

The primary goal of plugins is to provide possibility of configuration of middlewares for each guzzle client individually.

So, first we need a middleware. Suppose we have one that adds some "magic header" with "magic value" to all the requests:

```php
// src/GuzzleMiddleware/MagicHeaderMiddleware.php

namespace App\GuzzleMiddleware;

use Psr\Http\Message\RequestInterface;

class MagicHeaderMiddleware
{
    private $magicHeaderValue;

    /**
     * @param $magicHeaderValue
     */
    public function __construct($magicHeaderValue)
    {
        $this->magicHeaderValue = $magicHeaderValue;
    }

    /**
     * @param callable $handler
     *
     * @return \Closure
     */
    public function __invoke(callable $handler) : \Closure
    {
        return function (
            RequestInterface $request,
            array $options
        ) use ($handler) {
            $request = $request->withHeader('magic-header', $this->magicHeaderValue);

            // Continue the handler chain.
            return $handler($request, $options);
        };
    }
}
```

### Client

Also we need a guzzle client, that will be used to perform requests:

```yaml
# config/packages/eight_points_guzzle.yaml

eight_points_guzzle:
    clients:
        httpbin_client:
            base_url: "http://httpbin.org"

            plugin: ~
```

Now it’s time to connect middleware with the client through plugin system!

```yaml
# config/packages/eight_points_guzzle.yaml

eight_points_guzzle:
    clients:
        httpbin_client:
            base_url: "http://httpbin.org"

            plugin:
                magic_header:
                    header_value: magic-value
```

Adjust your configuration file and try to clear cache using command `bin/console cache:clear` and you will observe an error:

```bash
Unrecognized option "magic_header" under "eight_points_guzzle.clients.httpbin_client.plugin". Available options are "".
```

It’s OK, because Guzzle Bundle does not know anything about `magic_header` plugin and such a configuration.
The plugin we plan to make will help Guzzle Bundle to do it.

### Plugin

Create plugin file:

```php
// src/GuzzlePlugin/MagicHeaderPlugin.php

namespace App\GuzzlePlugin;

use EightPoints\Bundle\GuzzleBundle\PluginInterface;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class MagicHeaderPlugin extends Bundle implements PluginInterface
{
    /**
     * @return string
     */
    public function getPluginName() : string
    {

    }

    /**
     * @param ArrayNodeDefinition $pluginNode
     */
    public function addConfiguration(ArrayNodeDefinition $pluginNode): void
    {

    }

    /**
     * @param array $config
     * @param ContainerBuilder $container
     * @param string $clientName
     * @param Definition $handler
     */
    public function loadForClient(array $config, ContainerBuilder $container, string $clientName, Definition $handler): void
    {

    }

    /**
     * @param array $configs
     * @param ContainerBuilder $container
     */
    public function load(array $configs, ContainerBuilder $container): void
    {

    }

    /**
     * @param ContainerBuilder $container
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
    }

    public function boot(): void
    {
        parent::boot();
    }
}
```

Note that we implemented `PluginInterface` interface and defined 6 methods:
- `load` - called once with the processed configuration of Guzzle Bundle; used to load xml/yaml/etc service definitions
- `loadForClient` - called for each client while its handler stack is being built (before the client service itself is registered)
- `addConfiguration` - called when configuration tree of Guzzle Bundle is being built
- `getPluginName` - called to get plugin identifier *(plugin name)*
- `build` - called when the bundle is built, e.g. to register compiler passes
- `boot` - called when the bundle is booted

`build` and `boot` only delegate to the parent `Bundle` here, but they must be declared:
`PluginInterface` requires them to return `void`, and on Symfony 6.x `Bundle::build()` and `Bundle::boot()`
have no native return type, so inheriting them causes a fatal error. On Symfony 7+ the overrides are harmless.

First define plugin name:

```php
// ...

class MagicHeaderPlugin extends Bundle implements PluginInterface
{    
    /**
     * @return string
     */
    public function getPluginName() : string
    {
        return 'magic_header';
    }
    
    // ...
}
```

Next add possibility to configure `header_value` value in configuration file:

```php
// ...

class MagicHeaderPlugin extends Bundle implements PluginInterface
{
    // ...

    /**
     * @param ArrayNodeDefinition $pluginNode
     */
    public function addConfiguration(ArrayNodeDefinition $pluginNode): void
    {
        $pluginNode
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('header_value')->defaultNull()->end()
            ->end();
    }
    
    // ...
}
```

During the construction of configuration tree of Guzzle Bundle the node is created for each plugin and this node is passed to each plugin in `addConfiguration` method.
Here you have possibility to add any nodes you want. In our case we added just one scalar and nullable node with key `header_value`.

You can read more about configuration [here][2].

### Connect Plugin with Guzzle Bundle

The plugin does not do anything significant, but it is ready to be connected to Guzzle Bundle.

Bundles are instantiated by `registerBundles()`, which by default comes from `MicroKernelTrait`.
Override it in `src/Kernel.php` to pass the plugin to the constructor of Guzzle Bundle:

```diff
  // src/Kernel.php

  namespace App;

+ use App\GuzzlePlugin\MagicHeaderPlugin;
+ use EightPoints\Bundle\GuzzleBundle\EightPointsGuzzleBundle;
  use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
  use Symfony\Component\HttpKernel\Kernel as BaseKernel;

  class Kernel extends BaseKernel
  {
      use MicroKernelTrait;
+
+     public function registerBundles(): iterable
+     {
+         $contents = require $this->getBundlesPath();
+         foreach ($contents as $class => $envs) {
+             if ($envs[$this->environment] ?? $envs['all'] ?? false) {
+                 if ($class === EightPointsGuzzleBundle::class) {
+                     yield new $class([
+                         new MagicHeaderPlugin(),
+                     ]);
+                 } else {
+                     yield new $class();
+                 }
+             }
+         }
+     }
  }
```

Clearing of cache will end with success.

### Connect Plugin with Middleware

To connect the plugin and middleware we need to modify `loadForClient` method from `MagicHeaderPlugin` class.
At this stage we get control over the process of building the container.
Having the value of `header_value` option provided from configuration file we can define middleware as a service and inject it to handler stack of the client:

```php
// ...
use Symfony\Component\ExpressionLanguage\Expression;
use App\GuzzleMiddleware\MagicHeaderMiddleware;

class MagicHeaderPlugin extends Bundle implements PluginInterface
{
    // ...
    
    /**
     * @param array $config
     * @param ContainerBuilder $container
     * @param string $clientName
     * @param Definition $handler
     */
    public function loadForClient(array $config, ContainerBuilder $container, string $clientName, Definition $handler): void
    {
        if ($config['header_value']) {
            // Create DI definition of middleware
            $middleware = new Definition(MagicHeaderMiddleware::class);
            $middleware->setArguments([$config['header_value']]);
            $middleware->setPublic(true);

            // Register Middleware as a Service
            $middlewareServiceName = sprintf('guzzle_bundle_magic_header_plugin.middleware.magic_header.%s', $clientName);
            $container->setDefinition($middlewareServiceName, $middleware);

            // Inject this service to given Handler Stack
            $middlewareExpression = new Expression(sprintf('service("%s")', $middlewareServiceName));
            $handler->addMethodCall('unshift', [$middlewareExpression]);
        }
    }
    
    // ...
}
```

Note that `loadForClient` method is executed for each client whose configuration contains the `magic_header` key.
Because `addConfiguration` uses `addDefaultsIfNotSet()`, that key is always present, so here it is executed for each client
defined in `eight_points_guzzle` configuration file (with `header_value` set to `null` for clients that don't configure it).

Read more about handler stack [here][6].

### Testing

It’s time to test!

Inject the client anywhere (for example in a controller) and execute GET request:

```php
use GuzzleHttp\ClientInterface;

// ...

public function __construct(private ClientInterface $httpbinClientClient)
{
}

public function callHttpbin(): void
{
    $this->httpbinClientClient->request('GET', '');
}
```

The client is autowired by the argument name: the client name in camelCase followed by `Client`
(read more in [Autowiring Clients](./autowiring-clients.md)).

Trigger this action and open Symfony Profiler:

![Symfony Profiler: check magic-header](./img/magic_header_middleware.png)

Note in the request information the header with name `magic-header` and value provided from configuration: `magic-value`.

### Conclusion

In this article we found out how easy it is to create single-file plugin and to extend base functionality provided by Guzzle Bundle.

In the next article, we'll figure out how to create standalone plugin ready to be published on [packagist.org][3].

### Additional information

- [Known and Supported Guzzle Bundle Plugins][4]
- [More Guzzle Middlewares][5]

[1]: https://github.com/8p/EightPointsGuzzleBundle/releases/tag/v7.0.0
[2]: https://symfony.com/doc/current/components/config/definition.html
[3]: https://packagist.org
[4]: https://github.com/8p/EightPointsGuzzleBundle#known-and-supported-plugins
[5]: https://packagist.org/?query=middleware&tags=guzzle~middleware
[6]: http://docs.guzzlephp.org/en/stable/handlers-and-middleware.html#handlerstack
[7]: http://docs.guzzlephp.org/en/stable/handlers-and-middleware.html#middleware
