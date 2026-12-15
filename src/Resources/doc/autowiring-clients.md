# Autowiring Clients

Autowiring was introduced in Symfony 3.3 and let's read how [Symfony Documentation][1] describes it:

> Autowiring allows you to manage services in the container with minimal configuration. It reads the type-hints on your constructor (or other methods) and automatically passes the correct services to each method. Symfony's autowiring is designed to be predictable: if it is not absolutely clear which dependency should be passed, you'll see an actionable exception.

## Autowiring by type and name
Symfony allows to [bind services by type and name][2]. This feature makes using Guzzle clients a lot easier. Given the following configuration:

```yaml
eight_points_guzzle:
    clients:
        api_payment:
            base_url: "http://api.domain1.tld"
        api_crm:
            class: App\Client\ApiCrmClient
            base_url: "http://api.domain2.tld"
```
The clients can be autowired without further configuration (but mandatory variable names), like this:

```php
namespace App\Controller;

use GuzzleHttp\ClientInterface;
use App\Client\ApiCrmClient;

class FooController extends AbstractController
{
    public function bar(ClientInterface $apiPaymentClient)
    {
        // Default Client class    
    }

    public function baz(ApiCrmClient $apiCrmClient)
    {
        // Custom Client class (must extend GuzzleHttp\Client)    
    }
}
```

Autowiring takes place by the combination of the type and the variable name, as described in [this blog][2].
The variable name is the client name in camelCase followed by `Client` (`api_payment` becomes `$apiPaymentClient`).

For each client an alias is registered for `GuzzleHttp\ClientInterface`. If the client uses a custom `class`,
an alias is registered for that class too (read more in [How to redefine class used for clients](redefine-client-class.md)).

[1]: https://symfony.com/doc/current/service_container/autowiring.html
[2]: https://symfony.com/blog/new-in-symfony-4-2-autowiring-by-type-and-name
