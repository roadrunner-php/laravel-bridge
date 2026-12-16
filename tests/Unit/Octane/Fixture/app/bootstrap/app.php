<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Laravel\Octane\OctaneServiceProvider;
use Spiral\RoadRunnerLaravel\Tests\Unit\Octane\OctaneWorkerTest;

// Outside the repository and apart from concurrent runs; the test removes it afterwards.
$basePath = OctaneWorkerTest::basePath();
\is_dir("$basePath/bootstrap/cache") or \mkdir("$basePath/bootstrap/cache", recursive: true);

return Application::configure($basePath)
    ->withProviders([OctaneServiceProvider::class])
    ->withRouting(using: static function (): void {
        Route::get('/', static fn(): string => 'ok');
    })
    ->withExceptions()
    // Octane warms the encrypter on boot, which needs a key.
    ->booting(static function (Application $app): void {
        $app->make('config')->set('app.key', 'base64:' . \base64_encode(\str_repeat('k', 32)));
        // Laravel 12 fails to load its default database session handler on PHP 8.6.
        $app->make('config')->set('session.driver', 'array');
    })
    ->create();
