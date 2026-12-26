<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * Behind Coolify's proxy the request reaches PHP from the proxy's address, over plain http.
 * Only trusted X-Forwarded-* headers give back the visitor's address (login throttling counts
 * per address) and the https scheme (every generated link and asset url).
 */
beforeEach(function () {
    Route::get('/_proxy-probe', fn (Request $request): array => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
    ]);
});

// Symfony keeps the trusted proxies in a static, so one test would leak into the next.
afterEach(fn () => Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR));

/**
 * @return array{ip: string, secure: bool}
 */
function requestThroughProxy(string $forwardedFor = '203.0.113.7', string $proxy = '10.0.1.5'): array
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $proxy])
        ->withHeaders([
            'X-Forwarded-For' => $forwardedFor,
            'X-Forwarded-Proto' => 'https',
        ])
        ->get('http://localhost/_proxy-probe')
        ->assertSuccessful()
        ->json();
}

/**
 * The list docker-compose.production.yml falls back to: Docker's networks and Cloudflare.
 */
function productionTrustedProxies(): string
{
    $compose = Yaml::parseFile(base_path('docker-compose.production.yml'));

    return str($compose['services']['web']['environment']['TRUSTED_PROXIES'])->between(':-', '}')->toString();
}

it('ignores the forwarded headers when no proxy is trusted', function () {
    config(['trustedproxy.proxies' => null]);

    expect(requestThroughProxy())->toBe(['ip' => '10.0.1.5', 'secure' => false]);
});

it('finds the visitor behind Cloudflare, whatever address they claim', function (string $forwardedFor) {
    config(['trustedproxy.proxies' => productionTrustedProxies()]);

    expect(requestThroughProxy($forwardedFor))->toBe(['ip' => '203.0.113.7', 'secure' => true]);
})->with([
    'an honest visitor' => '203.0.113.7, 172.70.1.1',
    'a visitor claiming another address' => '198.51.100.9, 203.0.113.7, 172.70.1.1',
    'a visitor claiming an internal address' => '10.0.0.1, 203.0.113.7, 172.70.1.1',
    'Cloudflare over IPv6' => '198.51.100.9, 203.0.113.7, 2606:4700::1',
]);

it('ignores the forwarded headers when they come from a stranger', function () {
    config(['trustedproxy.proxies' => productionTrustedProxies()]);

    expect(requestThroughProxy(proxy: '198.51.100.9'))->toBe(['ip' => '198.51.100.9', 'secure' => false]);
});
