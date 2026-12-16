<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Fixture;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Laravel\Octane\OctaneServiceProvider;
use Spiral\RoadRunnerLaravel\ServiceProvider;
use Spiral\RoadRunnerLaravel\Temporal\TemporalServiceProvider;
use Spiral\RoadRunnerLaravel\WorkerOptions;

/**
 * The Laravel application a worker boots from `app/bootstrap/app.php`.
 *
 * The worker creates the application itself, so a test hands its setup over through the static state.
 */
final class WorkerApplication
{
    private static ?ExceptionHandler $exceptions = null;

    /** @var \Closure(Application): void|null */
    private static ?\Closure $configure = null;

    /**
     * @param ExceptionHandler $exceptions Receives what the worker reports.
     * @param \Closure(Application): void $configure Runs before the service providers are booted.
     */
    public static function options(ExceptionHandler $exceptions, \Closure $configure): WorkerOptions
    {
        self::$exceptions = $exceptions;
        self::$configure = $configure;

        return new WorkerOptions(__DIR__ . '/app', RecordedRelay::DSN);
    }

    public static function create(): Application
    {
        // Outside the repository and apart from concurrent runs.
        $basePath = self::basePath();
        \is_dir("$basePath/bootstrap/cache") or \mkdir("$basePath/bootstrap/cache", recursive: true);

        return Application::configure($basePath)
            ->withProviders([OctaneServiceProvider::class, ServiceProvider::class, TemporalServiceProvider::class])
            ->withRouting(using: static function (): void {
                Route::get('/hello', static fn(): string => 'Hello, ' . \request()->query('name'));
            })
            ->withExceptions()
            ->booting(static function (Application $app): void {
                // Octane warms the encrypter on boot, which needs a key.
                $app->make('config')->set('app.key', 'base64:' . \base64_encode(\str_repeat('k', 32)));
                $app->make('config')->set('cache.default', 'array');
                // Laravel 12 fails to load its default database session handler on PHP 8.6.
                $app->make('config')->set('session.driver', 'array');

                self::$exceptions === null or $app->instance(ExceptionHandler::class, self::$exceptions);
                self::$configure === null or (self::$configure)($app);
            })
            ->create();
    }

    public static function cleanUp(): void
    {
        self::$exceptions = null;
        self::$configure = null;
        FrameworkState::removeDirectory(self::basePath());
    }

    private static function basePath(): string
    {
        return \sys_get_temp_dir() . '/roadrunner-laravel-bridge-worker-' . \getmypid();
    }
}
