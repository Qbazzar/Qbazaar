<?php

declare(strict_types=1);

use Tests\Support\ConfigEnvironment;

/*
 * OPS-18.12: production runs the cache on its own Redis (allkeys-lru, port
 * 6380) while queues, Horizon, sessions and locks stay on the `default` one
 * (noeviction + AOF). The server sets REDIS_CACHE_HOST, REDIS_CACHE_PORT and
 * REDIS_CACHE_PASSWORD (deploy/scripts/batch-b.sh b3); until then every key
 * falls back to the shared value, so nothing moves.
 */

/**
 * The shared (queue) Redis server, as production sets it.
 *
 * @return array<string, string|null>
 */
function sharedRedisEnv(): array
{
    return [
        'REDIS_URL' => null,
        'REDIS_CACHE_URL' => null,
        'REDIS_HOST' => 'queue-redis.test',
        'REDIS_PORT' => '6379',
        'REDIS_PASSWORD' => 'queue-password',
        'REDIS_DB' => '0',
        'REDIS_CACHE_DB' => '1',
    ];
}

it('points the cache connection at the REDIS_CACHE_* keys and leaves the default one alone', function (): void {
    $redis = ConfigEnvironment::load('database.php', [
        ...sharedRedisEnv(),
        'REDIS_CACHE_HOST' => 'cache-redis.test',
        'REDIS_CACHE_PORT' => '6380',
        'REDIS_CACHE_PASSWORD' => 'cache-password',
    ])['redis'];

    expect($redis['cache'])->toMatchArray([
        'host' => 'cache-redis.test',
        'port' => '6380',
        'password' => 'cache-password',
        'database' => '1',
    ])
        ->and($redis['default'])->toMatchArray([
            'host' => 'queue-redis.test',
            'port' => '6379',
            'password' => 'queue-password',
            'database' => '0',
        ])
        ->and($redis['health'])->toMatchArray([
            'host' => 'queue-redis.test',
            'port' => '6379',
            'password' => 'queue-password',
        ]);
});

it('falls back to the shared Redis server while the REDIS_CACHE_* keys are unset', function (): void {
    $redis = ConfigEnvironment::load('database.php', [
        ...sharedRedisEnv(),
        'REDIS_CACHE_HOST' => null,
        'REDIS_CACHE_PORT' => null,
        'REDIS_CACHE_PASSWORD' => null,
    ])['redis'];

    expect($redis['cache'])->toMatchArray([
        'host' => 'queue-redis.test',
        'port' => '6379',
        'password' => 'queue-password',
        'database' => '1',
    ]);
});

it('keeps sessions, queues, Horizon and cache locks on the default connection', function (): void {
    $cache = ConfigEnvironment::load('cache.php', [
        'REDIS_CACHE_CONNECTION' => null,
        'REDIS_CACHE_LOCK_CONNECTION' => null,
    ]);
    $session = ConfigEnvironment::load('session.php', ['SESSION_CONNECTION' => null]);
    $queue = ConfigEnvironment::load('queue.php', ['REDIS_QUEUE_CONNECTION' => null]);
    $horizon = ConfigEnvironment::load('horizon.php', []);

    expect($cache['stores']['redis']['connection'])->toBe('cache')
        ->and($cache['stores']['redis']['lock_connection'])->toBe('default')
        // A null session connection makes Laravel's redis session handler
        // use the `default` connection, not the cache store's.
        ->and($session['connection'])->toBeNull()
        ->and($queue['connections']['redis']['connection'])->toBe('default')
        ->and($horizon['use'])->toBe('default');
});
