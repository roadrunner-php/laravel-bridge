<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Fixture;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Facade;

/**
 * Snapshot of the global state that booting a Laravel application changes.
 */
final class FrameworkState
{
    private readonly ?Container $container;
    private readonly mixed $facadeApplication;
    private readonly mixed $errorHandler;
    private readonly mixed $exceptionHandler;
    private readonly int $errorReporting;
    private readonly string|false $displayErrors;
    private readonly string $timezone;
    private readonly string $encoding;

    private function __construct()
    {
        $this->container = Container::getInstance();
        $this->facadeApplication = Facade::getFacadeApplication();
        $this->errorHandler = self::currentErrorHandler();
        $this->exceptionHandler = self::currentExceptionHandler();
        $this->errorReporting = \error_reporting();
        $this->displayErrors = \ini_get('display_errors');
        $this->timezone = \date_default_timezone_get();
        $this->encoding = \mb_internal_encoding();
    }

    public static function capture(): self
    {
        return new self();
    }

    public static function removeDirectory(string $path): void
    {
        if (!\is_dir($path)) {
            return;
        }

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

    public function restore(): void
    {
        Container::setInstance($this->container);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->facadeApplication);
        Queue::createPayloadUsing(null);
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();

        // HandleExceptions::flushState() would pop every handler, including the test runner's own.
        for ($i = 0; $i < 10 && self::currentErrorHandler() !== $this->errorHandler; ++$i) {
            \restore_error_handler();
        }
        for ($i = 0; $i < 10 && self::currentExceptionHandler() !== $this->exceptionHandler; ++$i) {
            \restore_exception_handler();
        }
        \Closure::bind(static function (): void {
            static::$app = null;
            static::$reservedMemory = null;
        }, null, HandleExceptions::class)();
        \error_reporting($this->errorReporting);
        $this->displayErrors === false or \ini_set('display_errors', $this->displayErrors);
        \date_default_timezone_set($this->timezone);
        \mb_internal_encoding($this->encoding);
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
}
