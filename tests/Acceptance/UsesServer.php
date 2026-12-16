<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Testo\Lifecycle\AfterClass;

/**
 * One server per test class.
 */
trait UsesServer
{
    private static ?Server $server = null;

    #[AfterClass]
    public static function stopServer(): void
    {
        self::$server?->stop();
        self::$server = null;
    }

    /**
     * Called from the test body, not from a hook: Testo turns SkipTest into a skipped test only there.
     */
    private static function server(): Server
    {
        return self::$server ??= Server::start();
    }
}
