<?php

/*
| Read by Laravel's TrustProxies middleware. Behind Cloudflare or a load balancer set TRUSTED_PROXIES
| ("*" or a comma-separated CIDR list) so request()->ip() is the visitor's IP, which is sent to Meta.
| It must be a config value: .env is not loaded yet when bootstrap/app.php runs, nor with cached config.
*/

return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
