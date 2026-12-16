<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Octane;

use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\RequestContext;
use Spiral\RoadRunnerLaravel\OctaneWorker;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Octane\Fixture\RecordingClient;
use Testo\Assert;
use Testo\Core\Exception\SkipTest;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * Boots a real application, so the hooks restore the global state the framework bootstrap changes.
 */
#[Test]
final class OctaneWorkerTest
{
    private RecordingClient $client;
    private FrameworkState $state;

    /**
     * Where the fixture application lives: Laravel writes its package manifest under the base path.
     */
    public static function basePath(): string
    {
        return \sys_get_temp_dir() . '/roadrunner-laravel-bridge-octane-' . \getmypid();
    }

    public function test_worker_serves_consecutive_requests(): void
    {
        $worker = $this->worker();

        $worker->handle(Request::create('/'), new RequestContext());
        $worker->handle(Request::create('/'), new RequestContext());

        Assert::same($this->client->errors, []);
        Assert::same($this->client->responses, ['ok', 'ok']);
        Assert::same(Container::getInstance(), $worker->application());
    }

    public function test_base_application_gets_boot_request_back(): void
    {
        // Octane restores the boot request since 2.24, the release that added OperationReleased.
        \class_exists(OperationReleased::class) or throw new SkipTest('Requires laravel/octane 2.24 or later.');
        $worker = $this->worker();
        $bootRequest = $worker->application()->make('request');

        $worker->handle(Request::create('/'), new RequestContext());

        Assert::same($worker->application()->make('request'), $bootRequest);
    }

    public function test_failure_after_flush_restores_base_application(): void
    {
        $worker = $this->worker();
        $worker->application()->instance('view.engine.resolver', new class {
            public function forget(string $engine): never
            {
                throw new \RuntimeException('Cleanup failed');
            }
        });

        $error = null;
        try {
            $worker->handle(Request::create('/'), new RequestContext());
        } catch (\RuntimeException $e) {
            $error = $e;
        }

        Assert::same($error?->getMessage(), 'Cleanup failed');
        Assert::same(Container::getInstance(), $worker->application());
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->state = FrameworkState::capture();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->state->restore();
        FrameworkState::removeDirectory(self::basePath());
    }

    private function worker(): OctaneWorker
    {
        $worker = new OctaneWorker(
            new ApplicationFactory(__DIR__ . '/Fixture/app'),
            $this->client = new RecordingClient(),
        );
        $worker->boot();

        return $worker;
    }
}
