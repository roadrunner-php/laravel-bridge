<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Foundation\Application;
use Laravel\Octane\OctaneServiceProvider;

// Package discovery reads the vendor directory of the application, which this one does not have,
// so the providers come from the manifest of the package, as discovery would take them.
$manifest = \json_decode(
    (string) \file_get_contents(InstalledVersions::getInstallPath('roadrunner-php/laravel-bridge') . '/composer.json'),
    true,
    flags: \JSON_THROW_ON_ERROR,
);

return Application::configure(\dirname(__DIR__))
    ->withProviders([OctaneServiceProvider::class, ...$manifest['extra']['laravel']['providers']])
    ->withRouting(using: static fn() => require \base_path('routes/api.php'))
    ->withExceptions()
    ->create();
