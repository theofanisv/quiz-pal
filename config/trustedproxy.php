<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Laravel's TrustProxies middleware falls back to this key when nothing is
    | configured in bootstrap/app.php. Behind a proxy that terminates TLS, such
    | as Coolify's Traefik, the app only learns the visitor's address and that
    | the page was served over https from the X-Forwarded-* headers; without
    | trusting them every visitor looks like the proxy and every link is http.
    |
    | Leave it empty where PHP-FPM sits directly behind nginx: a trusted header
    | there could be forged by the visitor.
    |
    | Behind Cloudflare, list the proxy's network and Cloudflare's ranges, as
    | docker-compose.production.yml does. Never use `*` there: it believes the
    | whole X-Forwarded-For chain, and Cloudflare passes on what the visitor put
    | in it.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
