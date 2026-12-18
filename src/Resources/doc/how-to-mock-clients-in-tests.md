# How to mock clients in tests

Every client of this bundle is a `GuzzleHttp\Client` that sends requests through a [handler stack][1]: the bundle
middleware (events, logging, profiler, plugins) and Guzzle's own middleware (`http_errors`, redirects, cookies) wrap
a handler, which is the part that actually sends the request over the network.

To keep tests away from real APIs, replace only that handler, for example with Guzzle's [`MockHandler`][2].
Everything else keeps working: event listeners are called, plugins run, the profiler shows the calls
and 4xx/5xx responses are turned into exceptions unless `http_errors` is `false`.

Keep in mind that a plugin can send requests with its own client (e.g. to fetch an OAuth2 token), which this
handler doesn't mock, and that a caching plugin can answer from its cache without calling the handler at all.

## Unit tests

In a unit test you don't need the bundle at all. Type-hint `GuzzleHttp\ClientInterface` in your service
and pass a client built around a `MockHandler`:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

$mock = new MockHandler([
    new Response(200, ['Content-Type' => 'application/json'], '{"id": 42}'),
]);
$gateway = new PaymentGateway(new Client(['handler' => HandlerStack::create($mock)]));
```

See [Guzzle's testing documentation][3] for more.

## Functional tests: the `handler` option

For tests that boot the kernel (`KernelTestCase`, `WebTestCase`), set the `handler` option of the client
**in the test environment only**:

```yaml
# config/packages/eight_points_guzzle.yaml
eight_points_guzzle:
    clients:
        payment:
            base_url: '%env(PAYMENT_API_URL)%'

when@test:
    eight_points_guzzle:
        clients:
            payment:
                handler: GuzzleHttp\Handler\MockHandler
```

The rest of the client configuration (`base_url`, `options`, `plugin`, ...) is kept: only the handler changes.

The bundle registers the handler as the `eight_points_guzzle.handler.<client name>` service.
It is private, so get it from the test container (`static::getContainer()`, or `getContainer()` of the
`KernelBrowser`) and queue the responses the client should return:

```php
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CheckoutControllerTest extends WebTestCase
{
    public function testCheckout(): void
    {
        $browser = static::createClient();

        /** @var MockHandler $mock */
        $mock = static::getContainer()->get('eight_points_guzzle.handler.payment');
        $mock->append(new Response(201, ['Content-Type' => 'application/json'], '{"id": "ch_1"}'));

        $browser->request('POST', '/checkout');

        self::assertResponseIsSuccessful();
        self::assertSame('/charges', $mock->getLastRequest()?->getUri()->getPath());
        self::assertCount(0, $mock); // every queued response was used
    }
}
```

Besides responses, the queue accepts:
- exceptions, to simulate failures, e.g. `new ConnectException('Connection refused', new Request('GET', '/'))`
  (`GuzzleHttp\Exception\ConnectException`, `GuzzleHttp\Psr7\Request`);
- callables receiving the request and its options, to check the request and build a response for it:

```php
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

$mock->append(function (RequestInterface $request, array $options): Response {
    self::assertSame('application/json', $request->getHeaderLine('Accept'));

    return new Response(200, [], '{"status": "paid"}');
});
```

When the client sends a request and the queue is empty, `MockHandler` throws an `OutOfBoundsException`
(`Mock queue is empty`). In a `KernelTestCase` it reaches the test, but in a `WebTestCase` the kernel turns it into
a 500 response, and code that catches all exceptions hides it: assert the response status and that every queued
response was used (`self::assertCount(0, $mock)`) so unexpected or missing calls make the test fail.

## Functional tests without configuration: swap the handler at runtime

The handler stack of each client is available as the public `eight_points_guzzle.handler_stack.<client name>`
service, the same instance the client uses. Instead of configuring a handler, you can swap it in the test itself,
and also record every request with Guzzle's [history middleware][4]:

```php
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

$history = [];

/** @var HandlerStack $stack */
$stack = static::getContainer()->get('eight_points_guzzle.handler_stack.payment');
$stack->setHandler(new MockHandler([new Response(200)]));
$stack->push(Middleware::history($history));

// ... run the code under test ...

self::assertCount(1, $history);
self::assertSame('POST', $history[0]['request']->getMethod());
```

This works for any client, also when the client was already created. Note that this is available since version 9.1:
in earlier versions, `eight_points_guzzle.handler_stack.<client name>` was a copy that the client did not use,
so use the `handler` option described above.

## Several requests in one `WebTestCase` test

By default the `KernelBrowser` reboots the kernel at the start of every request except the first one: a new
container is created, with a new handler, so anything you queued on the handler is lost, even if you queued it
right before the request (it went to the container that is thrown away). Disable the reboot,
or use a handler that doesn't keep its state in memory (see [below](#when-the-test-cant-reach-the-container)):

```php
$browser = static::createClient();
$browser->disableReboot();
```

With the reboot disabled, services tagged with `kernel.reset` are still reset between requests
(the `MockHandler` is not, so its queue stays as it is).

## When the test can't reach the container

Some tests can't touch the container that handles the request: Behat with a browser driver, Panther, or any
setup where the application runs in another process. For them, don't prepare responses from the test.
Use a handler that builds responses by itself, for example from fixture files:

```php
namespace App\Tests\Http;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

final class FixtureHandler
{
    public function __construct(private string $fixturesDir)
    {
    }

    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        // GET /customers/42 => <fixturesDir>/get/customers/42.json
        $file = sprintf('%s/%s%s.json', $this->fixturesDir, strtolower($request->getMethod()), $request->getUri()->getPath());

        if (!is_file($file)) {
            return Create::rejectionFor(new RequestException(sprintf('No fixture "%s".', $file), $request));
        }

        return Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents($file)));
    }
}
```

The bundle creates the handler service without constructor arguments. To pass them, define the
`eight_points_guzzle.handler.<client name>` service yourself: your definition replaces the bundle's one.

```yaml
# config/packages/eight_points_guzzle.yaml
when@test:
    eight_points_guzzle:
        clients:
            payment:
                handler: App\Tests\Http\FixtureHandler

    services:
        eight_points_guzzle.handler.payment:
            class: App\Tests\Http\FixtureHandler
            arguments: ['%kernel.project_dir%/tests/Fixtures/payment']
```

The responses don't depend on state kept in memory, so they survive kernel reboots and process boundaries.

Another option is to point the client to a stub HTTP server in the test environment, by putting `base_url`
in an environment variable (see [Environment variables integration](environment-variables-integration.md)).

## What to avoid

- Don't set a mock handler in the main configuration, only under `when@test` (or in `config/packages/test/`):
  otherwise the client never sends real requests.
- Don't use `$client->getConfig('handler')` to reach the handler stack: it is deprecated and will be removed in Guzzle 8.
  Use the `eight_points_guzzle.handler_stack.<client name>` service instead (since 9.1).
- Don't use reflection to reach the configured handler: get the `eight_points_guzzle.handler.<client name>` service.
- Don't replace the client service with `$container->set()`: it fails once the client was created
  (`The "eight_points_guzzle.client.<client name>" service is already initialized, you cannot replace it.`),
  and the replacement skips the bundle middleware.

[1]: https://docs.guzzlephp.org/en/stable/handlers-and-middleware.html#handlerstack
[2]: https://docs.guzzlephp.org/en/stable/testing.html#mock-handler
[3]: https://docs.guzzlephp.org/en/stable/testing.html
[4]: https://docs.guzzlephp.org/en/stable/testing.html#history-middleware
