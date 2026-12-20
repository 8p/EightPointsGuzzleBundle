# Logging

When logging is enabled, the bundle writes one line per request to the Symfony logger (the `@logger` service),
on the `eight_points_guzzle` channel:

```
[2026-12-01T10:00:00.000000+00:00] eight_points_guzzle.INFO: GET http://api.domain.tld/status 200 [] []
```

Requests that received a response are logged with `INFO` level (including 4xx and 5xx responses),
requests that failed without a response (e.g. connection errors) are logged with `NOTICE` level and the code `NULL`.

Channels, separate files and formatters below are features of [MonologBundle][1] (`composer require symfony/monolog-bundle`).
Without it, the `@logger` service is Symfony's minimal logger, which ignores the channel and by default writes only
errors to PHP's error log, so these lines don't show up.

## Enable logging

The `logging` option is `%kernel.debug%` by default, so it is enabled in `dev` and disabled in `prod`.
To log the requests in production too, enable it for that environment:

```yaml
# config/packages/eight_points_guzzle.yaml
when@prod:
    eight_points_guzzle:
        logging: true
```

A client can opt out with its own `logging: false`. The client option can only restrict logging, not enable it when
the global `logging` is off.

The `logging` option also feeds the Guzzle panel of the Symfony Profiler: every request (and by default its response,
including the body) is kept in memory until the end of the request (`kernel.reset`). Nothing reads it in production,
so you can keep less in memory with the client `logging: request` mode, which doesn't change the log lines.

With the default `prod` configuration of the MonologBundle recipe (a `fingers_crossed` handler that waits for an
`error`), the `INFO` lines of the bundle are written only together with an error, as part of the last records
kept before it (`buffer_size: 50` in the recipe, shared by all channels).

## Write the logs to their own file

Route the `eight_points_guzzle` channel to its own handler, and exclude it from the main one:

```yaml
# config/packages/monolog.yaml
monolog:
    channels:
        - eight_points_guzzle

    handlers:
        guzzle:
            type: stream
            path: '%kernel.logs_dir%/guzzle_%kernel.environment%.log'
            level: info
            channels: [eight_points_guzzle]

        main:
            # ...
            channels: ['!eight_points_guzzle']
```

Declare the channel under `monolog.channels`. The bundle creates it only when logging is enabled, so in an environment
where it is disabled (`prod` by default) a handler that lists it breaks the container build:

```
Monolog configuration error: The logging channel "eight_points_guzzle" assigned to the "guzzle" handler does not exist.
```

## Log a client to its own channel

Since version 9.1, the `log_channel` option of a client sends its lines to another channel, for example to keep
the calls to one API in their own file or to send an e-mail when it fails:

```yaml
# config/packages/eight_points_guzzle.yaml
eight_points_guzzle:
    clients:
        payment:
            base_url: '%env(PAYMENT_API_URL)%'
            log_channel: payment_api # default: eight_points_guzzle
```

```yaml
# config/packages/monolog.yaml
monolog:
    channels:
        - payment_api

    handlers:
        payment_api:
            type: stream
            path: '%kernel.logs_dir%/payment_api_%kernel.environment%.log'
            channels: [payment_api]

        main:
            # ...
            channels: ['!payment_api']
```

As above, declare the channel when a handler lists it. The channel can be one your application already uses
(with `app`, the lines go to the main channel), and your services can get its logger with the
`Psr\Log\LoggerInterface $paymentApiLogger` argument. The name is used when the container is built,
so it can't come from an environment variable.

The option only chooses the channel: it doesn't enable logging, so the client logs only when logging is
enabled for it (see [Enable logging](#enable-logging)). Clients without the option keep the `eight_points_guzzle` channel.

## Change the format

In `[2026-12-01T10:00:00.000000+00:00] eight_points_guzzle.INFO: GET http://api.domain.tld/status 200 [] []`,
only `GET http://api.domain.tld/status 200` is the message of the bundle: the rest of the line is added by Monolog.

The message is built by Guzzle's [`MessageFormatter`][2] from the `eight_points_guzzle.symfony_log_formatter.pattern`
parameter (default: `{method} {uri} {code}`):

```yaml
# config/services.yaml
parameters:
    eight_points_guzzle.symfony_log_formatter.pattern: '{method} {uri} -> {code} {phrase} ({res_header_content-type})'
```

Only the placeholders of `MessageFormatter` are replaced, and the unknown ones become empty strings: a pattern like
`[{datetime}] {log_level}: {method}` gives `[] : GET`.
The date, the channel and the level are added by Monolog. To change them, set a formatter on the handler:

```yaml
# config/services.yaml
services:
    app.monolog.guzzle_formatter:
        class: Monolog\Formatter\LineFormatter
        arguments:
            - "%%datetime%% [%%level_name%%] %%message%%\n" # `%` is escaped as `%%` in the service container
            - 'Y-m-d H:i:s'
```

```yaml
# config/packages/monolog.yaml
monolog:
    handlers:
        guzzle:
            # ...
            formatter: app.monolog.guzzle_formatter
```

```
2026-12-01 10:00:00 [INFO] GET http://api.domain.tld/status -> 200 OK (application/json)
```

Read more about [Monolog formatters][3] in the Symfony documentation.

**Be careful** with `{request}`, `{req_headers}` and `{req_body}` (and their response counterparts): they write
credentials (e.g. the `Authorization` header), tokens and personal data to your logs.

[1]: https://symfony.com/doc/current/logging/channels_handlers.html
[2]: https://github.com/guzzle/guzzle/blob/7.4.5/src/MessageFormatter.php#L13
[3]: https://symfony.com/doc/current/logging/formatter.html
