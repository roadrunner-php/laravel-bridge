<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Temporal\Interceptor;

use Illuminate\Container\Container;
use Illuminate\Contracts\Events\Dispatcher as DispatcherContract;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\Events\WorkerErrorOccurred;
use Laravel\Octane\Events\WorkerStarting;
use Laravel\Octane\Listeners\StopWorkerIfNecessary;
use Spiral\RoadRunnerLaravel\Temporal\Interceptor\HandleActivityInterceptor;
use Temporal\DataConverter\EncodedValues;
use Temporal\Interceptor\ActivityInbound\ActivityInput;
use Temporal\Interceptor\Header;
use Testo\Assert;
use Testo\Core\Exception\SkipTest;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class HandleActivityInterceptorTest
{
    private ?Container $previousContainer = null;

    public function test_activity_result_is_returned(): void
    {
        $result = self::handle(static fn(): string => 'done');

        Assert::same($result, 'done');
    }

    public function test_activity_exception_is_rethrown(): void
    {
        $exception = new \DomainException('Activity failed', 42);

        try {
            self::handle(static fn() => throw $exception);
        } catch (\Throwable $e) {
            Assert::same($e, $exception);

            return;
        }

        Assert::fail('The activity exception was swallowed.');
    }

    public function test_worker_is_booted_once_per_application(): void
    {
        $app = new Application(\sys_get_temp_dir());
        $events = new Dispatcher($app);
        $app->instance(DispatcherContract::class, $events);
        $starts = 0;
        $events->listen(WorkerStarting::class, static function () use (&$starts): void {
            ++$starts;
        });
        $interceptor = new HandleActivityInterceptor();

        self::handle(static fn(): string => 'first', $interceptor, $app);
        self::handle(static fn(): string => 'second', $interceptor, $app);

        Assert::same($starts, 1);
    }

    public function test_failed_boot_is_retried_on_the_next_activity(): void
    {
        $app = new Application(\sys_get_temp_dir());
        $events = new Dispatcher($app);
        $app->instance(DispatcherContract::class, $events);
        $starts = 0;
        $events->listen(WorkerStarting::class, static function () use (&$starts): void {
            ++$starts === 1 and throw new \RuntimeException('Warm-up failed');
        });
        $interceptor = new HandleActivityInterceptor();

        $error = null;
        try {
            self::handle(static fn(): string => 'first', $interceptor, $app);
        } catch (\RuntimeException $e) {
            $error = $e;
        }

        Assert::same($error?->getMessage(), 'Warm-up failed');
        Assert::same(self::handle(static fn(): string => 'second', $interceptor, $app), 'second');
        Assert::same($starts, 2);
    }

    public function test_operation_is_released_after_each_activity(): void
    {
        \class_exists(OperationReleased::class) or throw new SkipTest('Requires laravel/octane 2.24 or later.');
        $app = new Application(\sys_get_temp_dir());
        $events = new Dispatcher($app);
        $app->instance(DispatcherContract::class, $events);
        $log = [];
        $events->listen(OperationReleased::class, static function () use (&$log): void {
            $log[] = 'released';
        });
        $interceptor = new HandleActivityInterceptor();

        self::handle(static function () use (&$log): string {
            $log[] = 'activity';

            return 'done';
        }, $interceptor, $app);
        try {
            self::handle(static function () use (&$log): never {
                $log[] = 'activity';

                throw new \DomainException('Activity failed');
            }, $interceptor, $app);
        } catch (\DomainException) {
        }

        Assert::same($log, ['activity', 'released', 'activity', 'released']);
    }

    public function test_activity_exception_survives_worker_error_listeners(): void
    {
        $app = new Application(\sys_get_temp_dir());
        $events = new Dispatcher($app);
        $app->instance(DispatcherContract::class, $events);
        // Registered by Octane's default config; it resolves the Octane client from the sandbox.
        $events->listen(WorkerErrorOccurred::class, StopWorkerIfNecessary::class);
        $exception = new \DomainException('Activity failed');

        try {
            self::handle(static fn() => throw $exception, app: $app);
        } catch (\Throwable $e) {
            Assert::same($e, $exception);

            return;
        }

        Assert::fail('The activity exception was swallowed.');
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->previousContainer = Container::getInstance();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        // The Application constructor makes every new application the global container.
        Container::setInstance($this->previousContainer);
    }

    private static function handle(
        callable $activity,
        HandleActivityInterceptor $interceptor = new HandleActivityInterceptor(),
        Application $app = new Application(),
    ): mixed {
        $app->setBasePath(sys_get_temp_dir());
        Container::setInstance($app);

        return $interceptor->handleActivityInbound(
            new ActivityInput(EncodedValues::empty(), Header::empty()),
            static fn(ActivityInput $input): mixed => $activity(),
        );
    }
}
