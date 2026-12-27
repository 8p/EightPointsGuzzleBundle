**[Prerequisites](#prerequisites)** |
**[Installation](#installation)** |
**[Configuration](#configuration)** |
**[Usage](#usage)** |
**[Plugins](#plugins)** |
**[Events](#events)** |
**[Features](#features)** |
**[Suggestions](#suggestions)** |
**[Contributing](#contributing)** |
**[FrankenPHP / worker mode](#frankenphp--worker-mode)** |
**[Learn more](#learn-more)** |
**[License](#license)**

# EightPoints GuzzleBundle for Symfony

[![Total Downloads](https://poser.pugx.org/eightpoints/guzzle-bundle/downloads.png)](https://packagist.org/packages/eightpoints/guzzle-bundle)
[![Monthly Downloads](https://poser.pugx.org/eightpoints/guzzle-bundle/d/monthly.png)](https://packagist.org/packages/eightpoints/guzzle-bundle)
[![Latest Stable Version](https://poser.pugx.org/eightpoints/guzzle-bundle/v/stable.png)](https://packagist.org/packages/eightpoints/guzzle-bundle)
[![Build Status](https://github.com/8p/EightPointsGuzzleBundle/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/8p/EightPointsGuzzleBundle/actions/workflows/ci.yml?query=branch%3Amaster)
[![Scrutinizer Score](https://scrutinizer-ci.com/g/8p/EightPointsGuzzleBundle/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/8p/EightPointsGuzzleBundle/)
[![License](https://poser.pugx.org/eightpoints/guzzle-bundle/license)](https://packagist.org/packages/eightpoints/guzzle-bundle)

This bundle integrates [Guzzle 7.x|8.x][1] into [Symfony][15]. Guzzle is a PHP library for building RESTful web service clients.

GuzzleBundle follows semantic versioning. Read more on [semver.org][2].

----

## Prerequisites
 - PHP 8.1 or higher
 - Symfony 6.x or 7.x or 8.x

----

## Installation

### Installing the bundle

To install this bundle, run the command below on the command line and you will get the latest stable version from [Packagist][3].

``` bash
composer require eightpoints/guzzle-bundle
```

_Note: this bundle has a [Symfony Flex Recipe][13] to automatically register and configure this bundle into your symfony application._

If your project does *not* use Symfony Flex the following needs to be added to `config/bundles.php` manually:

```php
<?php

return [
    // other bundles here
    EightPoints\Bundle\GuzzleBundle\EightPointsGuzzleBundle::class => ['all' => true],
];
```

----

## Configuration

Guzzle clients can be configured in `config/packages/eight_points_guzzle.yaml`. For projects that use Symfony Flex this file is created
automatically upon installation of this bundle. For projects that don't use Symfony Flex this file should be created manually.

```yaml
eight_points_guzzle:
    # (de)activate logging/profiler; default: %kernel.debug%
    logging: true

    # configure when a response is considered to be slow (in ms); default 0 (disabled)
    slow_response_time: 1000

    clients:
        payment:
            base_url: 'http://api.payment.example'

            # NOTE: This option marks this Guzzle Client as lazy (https://symfony.com/doc/current/service_container/lazy_services.html)
            lazy: true # Default `false`

            # guzzle client options (full description here: https://guzzle.readthedocs.org/en/latest/request-options.html)
            options:
                auth:
                    - acme     # login
                    - pa55w0rd # password

                headers:
                    Accept: 'application/json'

                # Find proper php const, for example CURLOPT_SSLVERSION, remove CURLOPT_ and transform to lower case.
                # List of curl options: http://php.net/manual/en/function.curl-setopt.php
                curl:
                    sslversion: 1

                timeout: 30

            # plugin settings
            plugin: ~

        crm:
            base_url: 'http://api.crm.tld'
            options:
                headers:
                    Accept: 'application/json'

        # More clients here
```

Please refer to the [Configuration Reference](src/Resources/doc/configuration-reference.md) for a complete list of all options.

## Usage

Guzzle clients configured through this bundle are available in the Symfony Dependency Injection container under the name
`eight_points_guzzle.client.<name of client>`. So for example a client configured in the configuration with name `payment` is available
as `eight_points_guzzle.client.payment`.

Suppose you have the following controller that requires a Guzzle Client:

```php
<?php

namespace App\Controller;

use GuzzleHttp\Client;

class ExampleController
{
    public function __construct(private Client $client)
    {
    }
}
```

Using manual wiring this controller can be wired as follows:

```yaml
services:
    my.example.controller:
        class: App\Controller\ExampleController
        arguments: ['@eight_points_guzzle.client.payment']
```

For projects that use [autowiring][16], please refer to [our documentation on autowiring](src/Resources/doc/autowiring-clients.md).

----

## Plugins

This bundle allows to register and integrate plugins to extend functionality of guzzle and this bundle.

### Installation

Plugins are passed to the constructor of the bundle. Bundles are instantiated by `registerBundles()`, which by default
comes from `MicroKernelTrait`, so in order to install a plugin, override this method in `src/Kernel.php`:

```php
class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        $contents = require $this->getBundlesPath();
        foreach ($contents as $class => $envs) {
            if ($envs[$this->environment] ?? $envs['all'] ?? false) {
                if ($class === \EightPoints\Bundle\GuzzleBundle\EightPointsGuzzleBundle::class) {
                    yield new $class([
                        new \Gregurco\Bundle\GuzzleBundleOAuth2Plugin\GuzzleBundleOAuth2Plugin(),
                    ]);
                } else {
                    yield new $class();
                }
            }
        }
    }
}
```

### Known and Supported Plugins
- [gregurco/GuzzleBundleWssePlugin][4]
- [gregurco/GuzzleBundleCachePlugin][5]
- [gregurco/GuzzleBundleOAuth2Plugin][6]
- [neirda24/GuzzleBundleHeaderForwardPlugin][11]
- [neirda24/GuzzleBundleHeaderDisableCachePlugin][12]
- [EugenGanshorn/GuzzleBundleRetryPlugin][14]

----

## Events

This bundle dispatches Symfony events right before a client makes a call and right after a client has made a call.
There are two types of events dispatched every time; a _generic_ event, that is dispatched regardless of which client is doing the request,
and a _client specific_ event, that is dispatched only to listeners specifically subscribed to events from a specific client.
These events can be used to intercept requests to a remote system as well as responses from a remote system.
In case a generic event listener and a client specific event listener both change a request/response, the changes from the client
specific listener override those of the generic listener in case of a collision (both setting the same header for example).

### Listening To Events

In order to listen to these events you should create a listener and register that listener in the Symfony services configuration as usual:

```yaml
services:
    my_guzzle_listener:
        class: App\Service\MyGuzzleBundleListener
        tags:
            # Listen for generic pre transaction event (will receive events for all clients)
            - { name: 'kernel.event_listener', event: 'eight_points_guzzle.pre_transaction', method: 'onPreTransaction' }
            # Listen for client specific pre transaction events (will only receive events for the "payment" client)
            - { name: 'kernel.event_listener', event: 'eight_points_guzzle.pre_transaction.payment', method: 'onPrePaymentTransaction' }

            # Listen for generic post transaction event (will receive events for all clients)
            - { name: 'kernel.event_listener', event: 'eight_points_guzzle.post_transaction', method: 'onPostTransaction' }
            # Listen for client specific post transaction events (will only receive events for the "payment" client)
            - { name: 'kernel.event_listener', event: 'eight_points_guzzle.post_transaction.payment', method: 'onPostPaymentTransaction' }
```

For more information, read the docs on [intercepting requests and responses](src/Resources/doc/intercept-request-and-response.md).

----

## Features

### Symfony Debug Toolbar / Profiler
<img src="/src/Resources/doc/img/debug_logs.png" alt="Debug Logs" title="Symfony Debug Toolbar - Guzzle Logs" style="width: 360px" />

The Guzzle panel shows how the time of each request was spent: DNS lookup, TCP connection, TLS handshake, waiting for
the response and download. Phases that did not happen are hidden (e.g. a reused connection has no TCP connection and TLS handshake).
When a request fails before the response is complete, the time after the last completed connection phase is shown as "Until failure".

The breakdown comes from cURL, so it is not available with the `stream` option or a mock handler. The time spent on sending
the request is shown separately on PHP 8.4+ with libcurl 8.10+, otherwise it is a part of the waiting time.
Waiting and download are shown together for requests with the `Expect: 100-Continue` header (Guzzle adds it to bodies over 1 MB),
because cURL can't tell when the real response started.

### Logging

When logging is enabled (`logging` option, enabled by default only when `%kernel.debug%` is true), all requests are logged
to Symfony's default logger (`@logger` service, `eight_points_guzzle` channel by default) with the following format:
```
[<date>] <channel>.<LEVEL>: <message> [] []
```

Example:
```
[2017-12-01T00:00:00.000000+00:00] eight_points_guzzle.INFO: GET http://api.domain.tld 200 [] []
```

Requests that received a response are logged with `INFO` level (including 4xx and 5xx responses),
requests that failed without a response (e.g. connection errors) are logged with `NOTICE` level.

You can change `<message>` by overriding the `eight_points_guzzle.symfony_log_formatter.pattern` parameter
(default: `{method} {uri} {code}`). For all placeholders please refer to [Guzzle's MessageFormatter][7].
The rest of the line comes from Monolog and is changed in its configuration (see the logging guide below).

Read the [logging guide](src/Resources/doc/logging.md) to write the logs to their own file, log a client
to its own channel (`log_channel` option) or change the format.

----

## Suggestions

### Create aliases for clients

In case your project uses manual wiring it is recommended to create aliases for the clients created with this bundle to
get easier service names and also to make it easier to switch to other implementations in the future, might the need arise.

``` yaml
services:
   crm.client: '@eight_points_guzzle.client.crm'
```

In case your project uses autowiring this suggestion does not apply.

----

## Contributing
👍 If you would like to contribute to this bundle, please read [CONTRIBUTING.md](CONTRIBUTING.md).

<img src="/src/Resources/doc/img/icon_slack.png" alt="Slack" title="Slack" style="width: 23px; margin-right: -4px;" /> Join our Slack channel on [Symfony Devs][8] for discussions, questions and more: [#8p-guzzlebundle][9].

🎉 Thanks to all [contributors][10] who participated in this project.

----

## FrankenPHP / worker mode

This bundle resets in-memory log buffers and cookie jars between requests via Symfony `kernel.reset`,
so it is safe to use with [FrankenPHP worker mode](src/Resources/doc/frankenphp-worker-mode.md) and similar long-running runtimes.

## Learn more
- [Autowiring Clients](src/Resources/doc/autowiring-clients.md)
- [Configuration Reference](src/Resources/doc/configuration-reference.md)
- [Disable throwing exceptions on HTTP errors (4xx and 5xx responses)](src/Resources/doc/disable-exception-on-http-error.md)
- [Environment variables integration](src/Resources/doc/environment-variables-integration.md)
- [FrankenPHP / long-running worker compatibility](src/Resources/doc/frankenphp-worker-mode.md)
- [How to create a single-file plugin](src/Resources/doc/how-to-create-a-single-file-plugin.md)
- [How to mock clients in tests](src/Resources/doc/how-to-mock-clients-in-tests.md)
- [How to redefine class used for clients](src/Resources/doc/redefine-client-class.md)
- [Intercept request and response](src/Resources/doc/intercept-request-and-response.md)
- [Logging](src/Resources/doc/logging.md)

----

## License

This bundle is released under the [MIT license](LICENSE).

[1]: http://guzzlephp.org/
[2]: http://semver.org/
[3]: https://packagist.org/packages/eightpoints/guzzle-bundle
[4]: https://github.com/gregurco/GuzzleBundleWssePlugin
[5]: https://github.com/gregurco/GuzzleBundleCachePlugin
[6]: https://github.com/gregurco/GuzzleBundleOAuth2Plugin
[7]: https://github.com/guzzle/guzzle/blob/7.4.5/src/MessageFormatter.php#L13
[8]: https://symfony.com/slack-invite
[9]: https://symfony-devs.slack.com/messages/C8LUKU6JD
[10]: https://github.com/8p/EightPointsGuzzleBundle/graphs/contributors
[11]: https://github.com/Neirda24/GuzzleBundleHeaderForwardPlugin
[12]: https://github.com/Neirda24/GuzzleBundleHeaderDisableCachePlugin
[13]: https://github.com/symfony/recipes-contrib/tree/master/eightpoints/guzzle-bundle
[14]: https://github.com/EugenGanshorn/GuzzleBundleRetryPlugin
[15]: https://symfony.com/
[16]: https://symfony.com/doc/current/service_container/autowiring.html
