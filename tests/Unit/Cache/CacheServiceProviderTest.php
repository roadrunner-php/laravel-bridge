<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Cache;

use Illuminate\Cache\CacheManager;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use RoadRunner\KV\DTO\V1\Request;
use RoadRunner\KV\DTO\V1\Response;
use Spiral\RoadRunnerLaravel\Cache\CacheServiceProvider;
use Spiral\RoadRunnerLaravel\Cache\RoadRunnerStore;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordedRelay;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class CacheServiceProviderTest
{
    private FrameworkState $state;
    private RecordedRelay $relay;

    /**
     * @param array<string, mixed> $config
     */
    #[DataSet([[], 'cache'], 'default storage')]
    #[DataSet([['storage' => 'sessions'], 'sessions'], 'configured storage')]
    public function test_cache_driver_writes_to_the_storage_over_rpc(array $config, string $storage): void
    {
        $this->relay->reply((new Response())->serializeToString());
        $cache = self::cacheManager($config)->store('rr');

        $stored = $cache->forever('key', 'value');

        Assert::true($stored);
        Assert::instanceOf($cache->getStore(), RoadRunnerStore::class);
        $calls = $this->relay->calls();
        Assert::count($calls, 1);
        [$method, $payload] = $calls[0];
        Assert::same($method, 'kv.Set');
        $request = new Request();
        $request->mergeFromString($payload);
        Assert::same($request->getStorage(), $storage);
        Assert::same($request->getItems()[0]->getKey(), 'key');
        Assert::same($request->getItems()[0]->getTimeout(), '');
    }

    #[DataSet([''], 'empty')]
    #[DataSet([['cache']], 'array')]
    public function test_invalid_storage_name_is_rejected(mixed $storage): never
    {
        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('The `roadrunner.cache.storage` option must be a non-empty string.');

        self::cacheManager(['storage' => $storage])->store('rr');
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->state = FrameworkState::capture();
        $this->relay = new RecordedRelay();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->state->restore();
        $this->relay->close();
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function cacheManager(array $config): CacheManager
    {
        $app = new Application(\sys_get_temp_dir());
        $app->instance('config', new Repository([
            'cache' => ['stores' => ['rr' => ['driver' => 'roadrunner']]],
            'roadrunner' => ['cache' => $config],
        ]));
        $app->singleton('cache', static fn(Application $app): CacheManager => new CacheManager($app));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);

        $app->register(CacheServiceProvider::class);
        $app->boot();

        return $app->make('cache');
    }
}
