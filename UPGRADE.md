# Upgrade instruction

This document describes the changes needed when upgrading from one version to another.

## Upgrading From 9.0 to 9.1

### Clients use their handler stack service

No changes are needed in application code.

The `eight_points_guzzle.handler_stack.<client name>` service is now the `HandlerStack` instance the client uses
(before, it was a copy the client did not use), so changes made to it in tests, like `setHandler()`, now apply to the client.
See [How to mock clients in tests](src/Resources/doc/how-to-mock-clients-in-tests.md).

The `handler` argument of each client service definition (`eight_points_guzzle.client.<client name>`) is now
a `Reference` to that service instead of an inline `Definition`.
Plugins keep receiving the handler stack `Definition` in `loadForClient()`, nothing changes for them.
If a compiler pass reads the client definition's `handler` argument, get the handler stack definition
with `$container->getDefinition('eight_points_guzzle.handler_stack.<client name>')` instead.

If your application redefines or decorates the `eight_points_guzzle.handler_stack.<client name>` service,
this had no effect on the client before: now it does, so check that it still does what you expect.

## Upgrading From 8.x to 9.0

### Step 1: upgrade PHP, Symfony and Guzzle

Minimum required versions were raised:
- PHP 8.1
- Symfony 6.0 (Symfony 5.x is no longer supported)
- Guzzle 7.4.5 (Guzzle 6.x is no longer supported)

### Step 2: replace usage of `EightPoints\Bundle\GuzzleBundle\Events\Event`

The class `EightPoints\Bundle\GuzzleBundle\Events\Event` was removed.
`PreTransactionEvent` and `PostTransactionEvent` now extend `Symfony\Contracts\EventDispatcher\Event` directly.
If you type-hint or extend the removed class, use `Symfony\Contracts\EventDispatcher\Event` or the concrete event class instead.

### Step 3: remove usage of deprecated parameters

The following container parameters were removed, without replacement:
- `eight_points_guzzle.middleware.class`
- `eight_points_guzzle.plugin.header.headers`

### Step 4: follow native typing rules

Properties and methods of the bundle classes now declare native types (for example `protected array $plugins`
in `EightPointsGuzzleBundle`). If your classes extend classes from the bundle, redeclared properties and overridden
methods must declare compatible types, otherwise PHP throws a fatal error.

`DebugExtension::getName()` was removed: it is not used by Twig anymore.

### Step 5: plugins: `build()` and `boot()` must return `void`

`PluginInterface::build()` and `PluginInterface::boot()` now declare a `void` return type.
Plugins usually extend `Symfony\Component\HttpKernel\Bundle\Bundle`, whose `build()` and `boot()` have no native
return type on Symfony 6.x, so inheriting them causes a fatal error. Override both in the plugin:

```php
public function build(ContainerBuilder $container): void
{
    parent::build($container);
}

public function boot(): void
{
    parent::boot();
}
```

On Symfony 7+ `Bundle` already declares `void`, so the overrides are not required there, but they are harmless.

## FrankenPHP / worker mode (no BC break)

Logger services are tagged with `kernel.reset` and implement `Symfony\Contracts\Service\ResetInterface`.
When `options.cookies: true` is set, a `GuzzleHttp\Cookie\CookieJar` service is injected and cleared between requests.
No application code changes are required for this compatibility work.

See [frankenphp-worker-mode.md](src/Resources/doc/frankenphp-worker-mode.md).

## Upgrading From 7.x to 8.0

### Step 1: upgrade PHP and Symfony

Minimum required PHP version was raised to 7.1 and Symfony to 4.0.  
[Rector](https://github.com/rectorphp/rector) can help you with migration.

### Step 2: remove usage of GuzzleEventListenerInterface

The interface `GuzzleEventListenerInterface` was removed.
Please read the [documentation](https://github.com/8p/EightPointsGuzzleBundle#listening-to-events) in case you want to listen pre/post transaction events for specific client.

### Step 3: follow strict typing rules

If your classes are overriding some classes from bundle, then check that all methods are following arguments and return types.

### Step 4: replace usage of EightPointsGuzzleBundlePlugin interface

before:
```php
use EightPoints\Bundle\GuzzleBundle\EightPointsGuzzleBundlePlugin;

class Foo implements EightPointsGuzzleBundlePlugin
{

}
```

after:
```php
use EightPoints\Bundle\GuzzleBundle\PluginInterface;

class Foo implements PluginInterface
{

}
```

## Upgrading From 6.x to 7.0

### Step 1: change namespace in AppKernel

before:
```php
public function registerBundles()
{
    $bundles = [
        ...
        new EightPoints\Bundle\GuzzleBundle\GuzzleBundle(),
        ...
    ];
}
```

after:
```php
public function registerBundles()
{
    $bundles = [
        ...
        new EightPoints\Bundle\GuzzleBundle\EightPointsGuzzleBundle(),
        ...
    ];
}
```

### Step 2: change config key in app/config/config.yml

before:
```yaml
guzzle:
    clients:
        api_payment:
            base_url: "http://api.domain.tld"
```

after:
```yaml
eight_points_guzzle:
    clients:
        api_payment:
            base_url: "http://api.domain.tld"
```

### Step 3: move headers key under options config

before:
```yaml
guzzle:
    clients:
        api_payment:
            base_url: "http://api.domain.tld"
            headers:
                Accept: "application/json"
```

after:
```yaml
eight_points_guzzle:
    clients:
        api_payment:
            base_url: "http://api.domain.tld"
            options:
                headers:
                    Accept: "application/json"
```

### Step 4: client call

before:
```php
$this->get('guzzle.client.api_crm');
```

after:
```php
$this->get('eight_points_guzzle.client.api_crm');
```

### Step 5: event listeners definition

before:
```xml
<service id="listenerID" class="Your\ListenerClass\That\Implements\GuzzleEventListenerInterface">  
    <tag name="kernel.event_listener" event="guzzle_bundle.pre_transaction" method="onPreTransaction" service="servicename"/>  
</service>  
```

after:
```xml
<service id="listenerID" class="Your\ListenerClass\That\Implements\GuzzleEventListenerInterface">  
    <tag name="kernel.event_listener" event="eight_points_guzzle.pre_transaction" method="onPreTransaction" service="servicename"/>  
</service>  
```

### Step 6: if you have created any services, you should change name

before:
```xml
<argument type="service" id="guzzle.client.xyz" />
```

after:
```xml
<argument type="service" id="eight_points_guzzle.client.xyz" />
```

### Step 7: WSSE plugin

WSSE plugin was moved to separate repository.
If you are using WSSE then follow install guide from [gregurco/guzzle-bundle-wsse-plugin](https://github.com/gregurco/GuzzleBundleWssePlugin).
