<?php

use Symfony\Component\Yaml\Yaml;

/**
 * The parts of docker-compose.production.yml whose loss would go unnoticed until it hurts the
 * live site or its data.
 *
 * @return array<string, mixed>
 */
function productionCompose(): array
{
    return Yaml::parseFile(base_path('docker-compose.production.yml'));
}

it('reaches its own redis and reverb by names no other application uses', function () {
    $services = productionCompose()['services'];
    $environment = $services['web']['environment'];

    expect($services)
        ->toHaveKeys([$environment['REDIS_HOST'], $environment['REVERB_HOST']])
        ->not->toHaveKeys(['redis', 'reverb', 'mysql'])
        ->and(file_get_contents(base_path('resources/scripts/docker/nginx-reverb.conf')))
        ->toContain("{$environment['REVERB_SCHEME']}://{$environment['REVERB_HOST']}:{$environment['REVERB_PORT']};");
});

it('stops the deployment when a required value is missing', function (string $key) {
    expect(productionCompose()['services']['web']['environment'][$key])->toBe('${'.$key.':?}');
})->with(['APP_KEY', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD']);

it('keeps every volume when the application is deleted in Coolify', function () {
    expect(productionCompose()['volumes'])
        ->toHaveKeys(['storage', 'snapshots', 'redis-data'])
        ->each(fn ($volume) => $volume->toMatchArray(['external' => true])->toHaveKey('name'));
});

it('never migrates when a container starts', function () {
    $services = productionCompose()['services'];

    expect($services['web']['environment']['AUTORUN_LARAVEL_MIGRATION'])->toBe('false')
        ->and(array_keys(array_filter($services, fn (array $service): bool => isset($service['environment']['AUTORUN_ENABLED']))))
        ->toBe(['web'])
        ->and(json_encode(array_column($services, 'command')))
        ->not->toContain('migrate', 'quizpal-release');
});

it('runs the scheduler only when the workers are enabled, and reaps its processes', function () {
    $scheduler = productionCompose()['services']['scheduler'];

    expect($scheduler['environment']['WORKERS_ENABLED'])->toBe('${WORKERS_ENABLED:-false}')
        ->and($scheduler['command'])->toBe(['quizpal-scheduler'])
        ->and($scheduler['init'])->toBeTrue();
});

it('writes the logs to a server folder that docker never creates as root', function (string $service) {
    $volumes = productionCompose()['services'][$service]['volumes'];

    expect(collect($volumes)->firstWhere('target', '/var/www/html/storage/logs'))->toBe([
        'type' => 'bind',
        'source' => '/data/logs/quizpal',
        'target' => '/var/www/html/storage/logs',
        'bind' => ['create_host_path' => false],
    ]);
})->with(['web', 'scheduler', 'quizpal-reverb']);
