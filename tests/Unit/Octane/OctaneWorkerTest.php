<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Octane;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Facade;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\RequestContext;
use Spiral\RoadRunnerLaravel\OctaneWorker;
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
    private ?Container $previousContainer = null;
    private mixed $previousFacadeApplication = null;
    private mixed $previousErrorHandler = null;
    private mixed $previousExceptionHandler = null;
    private int $previousErrorReporting = 0;
    private string|false $previousDisplayErrors = false;
    private string $previousTimezone = "UTC";
    private string $previousEncoding = "UTF-8";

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
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();
        $this->previousErrorHandler = self::currentErrorHandler();
        $this->previousExceptionHandler = self::currentExceptionHandler();
        $this->previousErrorReporting = \error_reporting();
        $this->previousDisplayErrors = \ini_get('display_errors');
        $this->previousTimezone = \date_default_timezone_get();
        $this->previousEncoding = \mb_internal_encoding();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        Container::setInstance($this->previousContainer);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousFacadeApplication);
        Queue::createPayloadUsing(null);
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();

        // HandleExceptions::flushState() would pop every handler, including the test runner's own.
        for ($i = 0; $i < 10 && self::currentErrorHandler() !== $this->previousErrorHandler; ++$i) {
            \restore_error_handler();
        }
        for ($i = 0; $i < 10 && self::currentExceptionHandler() !== $this->previousExceptionHandler; ++$i) {
            \restore_exception_handler();
        }
        \Closure::bind(static function (): void {
            static::$app = null;
            static::$reservedMemory = null;
        }, null, HandleExceptions::class)();
        \error_reporting($this->previousErrorReporting);
        $this->previousDisplayErrors === false or \ini_set('display_errors', $this->previousDisplayErrors);
        \date_default_timezone_set($this->previousTimezone);
        \mb_internal_encoding($this->previousEncoding);

        \is_dir(self::basePath()) and self::removeDirectory(self::basePath());
    }

    private static function currentErrorHandler(): mixed
    {
        $handler = \set_error_handler(null);
        \restore_error_handler();

        return $handler;
    }

    private static function currentExceptionHandler(): mixed
    {
        $handler = \set_exception_handler(null);
        \restore_exception_handler();

        return $handler;
    }

    private static function removeDirectory(string $path): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            \assert($item instanceof \SplFileInfo);
            $item->isDir() ? \rmdir($item->getPathname()) : \unlink($item->getPathname());
        }
        \rmdir($path);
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
