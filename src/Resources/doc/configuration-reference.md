# Configuration Reference

##### Minimal Configuration

```yaml
eight_points_guzzle:
    clients:
        api_payment: ~
```

##### Full Configuration

```yaml
eight_points_guzzle:
    # (de)activate logging (Symfony logger and Guzzle panel in Symfony Profiler); default: %kernel.debug%
    logging: true

    # (de)activate request timing in the "Performance" panel of Symfony Profiler; default: %kernel.debug%
    profiling: true

    # configure when a response is considered to be slow (in ms); default 0 (disabled)
    slow_response_time: 500

    clients:
        api_payment:
            base_url: "http://api.domain.tld"

            # Read more here: https://github.com/8p/EightPointsGuzzleBundle/blob/master/src/Resources/doc/redefine-client-class.md
            class: 'Namespace\Of\Your\Client\AwesomeClient'

            # NOTE: This option makes Guzzle Client as lazy (https://symfony.com/doc/current/service_container/lazy_services.html)
            lazy: true # Default `false`

            # Allows to configure logging mode on a specific client.
            # Default: the global `logging` setting (omit the option to use it).
            # Possible values: true (same as request_and_response), false (same as none), none, request,
            # request_and_response_headers, request_and_response.
            # It only applies when global `logging` is enabled: it can restrict logging for a client, not enable it.
            logging: request

            # Monolog channel of the log lines of this client (since 9.1); default: eight_points_guzzle
            # Only used when logging is enabled for the client (see `logging`): it doesn't enable it.
            # Read more here: https://github.com/8p/EightPointsGuzzleBundle/blob/master/src/Resources/doc/logging.md
            log_channel: payment_api

            # Class of the handler that sends the requests (default: chosen by Guzzle, usually cURL).
            # Mostly used to mock the client in tests: set it only for the test environment.
            # Read more here: https://github.com/8p/EightPointsGuzzleBundle/blob/master/src/Resources/doc/how-to-mock-clients-in-tests.md
            handler: 'GuzzleHttp\Handler\MockHandler'

            # guzzle client options (full description here: https://guzzle.readthedocs.org/en/latest/request-options.html)
            options:
                auth:
                    - acme     # login
                    - pa55w0rd # password

                headers:
                    Accept: "application/json"

                # Find proper php const, for example CURLOPT_SSLVERSION, remove CURLOPT_ and transform to lower case.
                # List of curl options: http://php.net/manual/en/function.curl-setopt.php
                curl:
                    sslversion: 1 # or !php/const CURL_SSLVERSION_TLSv1

                timeout: 30

                read_timeout: 5.0

                connect_timeout: 3.14

                allow_redirects: true

                query:
                    foo: bar

                debug: true

                decode_content: true

                delay: 1000

                http_errors: true

                synchronous: false

                verify: true

                version: 1.1

                cert: ['/path/server.pem', 'password']

                # NOTE: form_params and multipart cannot be used at the same time
                form_params:
                    foo: 'bar'
                    baz: ['hi', 'there!']

                # multipart:
                #     - name: 'foo'
                #       contents: 'data'
                #       headers:
                #           X-Baz: 'bar'

                sink: '/path/to/file'

                expect: 1048576

                ssl_key: '/path/to/file'

                force_ip_resolve: 'v4'

                stream: false

                cookies: false

                # NOTE: a string value is applied to "http" requests only (it is converted to `http: 'tcp://localhost:8125'`),
                # use the array form below to proxy "https" requests too
                proxy: 'tcp://localhost:8125'

                # proxy:
                #     http: 'tcp://localhost:8125'
                #     https: 'tcp://localhost:9124'
                #     no: ['.mit.edu', 'foo.com'] # hosts that should not be proxied

            # plugin settings
            plugin:
                # More information: https://packagist.org/packages/gregurco/guzzle-bundle-oauth2-plugin
                oauth2:
                    base_uri:       "https://example.com"
                    token_url:      "/oauth/token"
                    client_id:      "test-client-id"
                    client_secret:  "test-client-secret" # optional
                    scope:          "administration"

                # More information: https://packagist.org/packages/gregurco/guzzle-bundle-cache-plugin
                cache:
                    enabled: true

                # More information: https://packagist.org/packages/gregurco/guzzle-bundle-wsse-plugin
                wsse:
                    username:   "acme"
                    password:   "pa55w0rd"
                    created_at: "-10 seconds" # optional

                # More information: https://packagist.org/packages/neirda24/guzzle-bundle-header-forward-plugin
                header_forward:
                    enabled: true
                    headers:
                        - 'Accept-Language'

                # More information: https://packagist.org/packages/neirda24/guzzle-bundle-header-disable-cache-plugin
                header_disable_cache:
                    enabled: true
                    header: 'X-Guzzle-Skip-Cache' # Optional
```

Description for all options and examples of parameters can be found [here][1].



[1]: http://docs.guzzlephp.org/en/latest/request-options.html
