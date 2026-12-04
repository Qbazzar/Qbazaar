<?php

declare(strict_types=1);

use Illuminate\Redis\Connectors\PhpRedisConnector;
use Illuminate\Redis\RedisManager;
use Laravel\Horizon\Horizon;
use Tests\Support\ConfigEnvironment;

/*
 * OPS-18.12: production runs the cache on its own Redis (allkeys-lru, port
 * 6380) while queues, Horizon, sessions and locks stay on the queue one
 * (noeviction + AOF), reached through `default` and its non-persistent twin
 * `queue`. The server sets REDIS_CACHE_HOST, REDIS_CACHE_PORT and
 * REDIS_CACHE_PASSWORD (deploy/scripts/batch-b.sh b3); until then every key
 * falls back to the shared value, so nothing moves.
 *
 * The request-path connections (`cache`, `default`) keep phpredis persistent
 * sockets unless REDIS_PERSISTENT=false; workers and Horizon use `queue`.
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
        'REDIS_PERSISTENT' => null,
    ];
}

/**
 * Production: the cache on its own server.
 *
 * @return array<string, string|null>
 */
function productionRedisEnv(): array
{
    return [
        ...sharedRedisEnv(),
        'REDIS_CACHE_HOST' => 'cache-redis.test',
        'REDIS_CACHE_PORT' => '6380',
        'REDIS_CACHE_PASSWORD' => 'cache-password',
    ];
}

/**
 * One server, two databases: the REDIS_CACHE_* keys unset.
 *
 * @return array<string, string|null>
 */
function singleServerRedisEnv(): array
{
    return [
        ...sharedRedisEnv(),
        'REDIS_CACHE_HOST' => null,
        'REDIS_CACHE_PORT' => null,
        'REDIS_CACHE_PASSWORD' => null,
    ];
}

/**
 * What phpredis would be given for each connection, Horizon's included, once
 * Laravel has merged the global options over the connection's own keys. The
 * connector records it and throws instead of opening a socket.
 *
 * @param array<string, string|null> $env
 * @return array<string, array<string, mixed>>
 */
function phpRedisClientSettings(array $env): array
{
    config(['database.redis' => ConfigEnvironment::load('database.php', $env)['redis']]);
    Horizon::use(config('horizon.use'));

    /** @var array<string, mixed> $redis */
    $redis = config('database.redis');

    $connector = new class extends PhpRedisConnector
    {
        /** @var array<string, mixed> */
        public array $settings = [];

        /** @param array<string, mixed> $config */
        protected function createClient(array $config): never
        {
            $this->settings = $config;

            throw new LogicException('Recorded, not connected.');
        }
    };

    $manager = new RedisManager(app(), 'phpredis', $redis);
    $manager->extend('phpredis', function () use ($connector): PhpRedisConnector {
        return $connector;
    });

    $settings = [];

    foreach (['default', 'cache', 'queue', 'health', 'horizon'] as $name) {
        $connector->settings = [];

        try {
            $manager->resolve($name);
        } catch (LogicException) {
            // Thrown by the recording connector above.
        }

        $settings[$name] = $connector->settings;
    }

    return $settings;
}

it('points the cache connection at the REDIS_CACHE_* keys and leaves the queue server alone', function (): void {
    $redis = ConfigEnvironment::load('database.php', productionRedisEnv())['redis'];

    $queueServer = [
        'host' => 'queue-redis.test',
        'port' => '6379',
        'password' => 'queue-password',
        'database' => '0',
    ];

    expect($redis['cache'])->toMatchArray([
        'host' => 'cache-redis.test',
        'port' => '6380',
        'password' => 'cache-password',
        'database' => '1',
    ])
        ->and($redis['default'])->toMatchArray($queueServer)
        // Same server and database (the key prefix is global): queued jobs
        // and Horizon's data stay where they are now that workers use `queue`.
        ->and($redis['queue'])->toMatchArray($queueServer)
        ->and($redis['health'])->toMatchArray($queueServer);
});

it('falls back to the shared Redis server while the REDIS_CACHE_* keys are unset', function (): void {
    $redis = ConfigEnvironment::load('database.php', singleServerRedisEnv())['redis'];

    expect($redis['cache'])->toMatchArray([
        'host' => 'queue-redis.test',
        'port' => '6379',
        'password' => 'queue-password',
        'database' => '1',
    ]);
});

it('keeps sessions and cache locks on default, queues and Horizon on queue', function (): void {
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
        ->and($queue['connections']['redis']['connection'])->toBe('queue')
        ->and($queue['connections']['redis-long']['connection'])->toBe('queue')
        ->and($horizon['use'])->toBe('queue');
});

it('opens persistent sockets for the request-path connections only', function (): void {
    $settings = phpRedisClientSettings(productionRedisEnv());

    expect($settings['default'])->toMatchArray([
        'host' => 'queue-redis.test',
        'database' => '0',
        'persistent' => true,
        'persistent_id' => 'default',
    ])
        ->and($settings['cache'])->toMatchArray([
            'host' => 'cache-redis.test',
            'database' => '1',
            'persistent' => true,
            'persistent_id' => 'cache',
        ])
        ->and($settings['queue'])->toMatchArray(['host' => 'queue-redis.test', 'persistent' => false])
        ->and($settings['horizon'])->toMatchArray(['host' => 'queue-redis.test', 'persistent' => false])
        ->and($settings['health'])->toMatchArray(['host' => 'queue-redis.test', 'persistent' => false]);
});

it('gives every persistent connection its own socket id and database', function (array $env): void {
    $persistent = array_filter(
        phpRedisClientSettings($env),
        fn (array $client): bool => ($client['persistent'] ?? false) === true,
    );

    expect($persistent)->toHaveKeys(['default', 'cache']);

    foreach ($persistent as $client) {
        // Laravel sends SELECT only when a database is set, and a reused
        // socket is still on the database its last user picked.
        expect($client['persistent_id'] ?? null)->toBeString()->toMatch('/^\S+$/')
            ->and($client['database'] ?? null)->not->toBeNull();
    }

    // With phpredis pooling off, a shared id is a shared socket: one
    // connection's SELECT would move the other to its database.
    $ids = array_column($persistent, 'persistent_id');

    expect(array_unique($ids))->toHaveCount(count($persistent));
})->with([
    'cache on its own server' => [productionRedisEnv()],
    'one server, two databases' => [singleServerRedisEnv()],
]);

it('opens a new connection per request again with REDIS_PERSISTENT=false', function (): void {
    $settings = phpRedisClientSettings([...productionRedisEnv(), 'REDIS_PERSISTENT' => 'false']);

    expect(array_map(fn (array $client): mixed => $client['persistent'] ?? null, $settings))->toBe([
        'default' => false,
        'cache' => false,
        'queue' => false,
        'health' => false,
        'horizon' => false,
    ]);
});
