# How to redefine class used for clients

GuzzleBundle is using `GuzzleHttp\Client` class to create clients. In some cases you may need to extend/rewrite it.
First of all you need to create your own class, but don't forget to extend `GuzzleHttp\Client`:

```php

namespace Namespace\Of\Your\Client;

use GuzzleHttp\Client;

class AwesomeClient extends Client
{

}
```

And now we have two possibilities to change the default class:

#### Global

Redefine `eight_points_guzzle.http_client.class` parameter, for example in `config/services.yaml`:

```yaml
parameters:
    eight_points_guzzle.http_client.class: Namespace\Of\Your\Client\AwesomeClient
```

Note that this method will redefine class for **all** clients.

#### For specific client

```yaml
eight_points_guzzle:
    clients:
        api_payment:
            class: 'Namespace\Of\Your\Client\AwesomeClient'
```

This method will redefine client class only for specific GuzzleBundle client.

#### Autowiring

With both methods each client can be autowired by `GuzzleHttp\ClientInterface` and the variable name
(read more in [Autowiring Clients](autowiring-clients.md)).
Only the second method also registers an alias for the custom class, so a client can be autowired by it as well:

```php
public function __construct(AwesomeClient $apiPaymentClient)
```
