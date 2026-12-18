<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Testo\Assert;
use Testo\Lifecycle\AfterClass;
use Testo\Test;

/**
 * The HTTP worker starts a workflow through the client from `temporal.clients`, the Temporal workers execute it.
 */
#[Test]
final class TemporalTest
{
    private static ?TemporalServer $temporal = null;
    private static ?Server $server = null;

    #[AfterClass]
    public static function stopServers(): void
    {
        self::$server?->stop();
        self::$temporal?->stop();
        self::$server = self::$temporal = null;
    }

    public function test_workflow_runs_an_activity_in_the_namespace_of_the_configured_client(): void
    {
        $result = self::server()->json('POST', '/greetings/bridge');

        Assert::same($result['message'], 'Hello, bridge');
        Assert::same($result['app'], 'Acceptance', 'The activity must get its dependencies from the application.');
        Assert::same($result['namespace'], TemporalServer::NAMESPACE);
        Assert::same($result['taskQueue'], 'greetings');
    }

    public function test_application_state_does_not_leak_into_the_next_activity(): void
    {
        $first = self::server()->json('POST', '/greetings/first');
        $second = self::server()->json('POST', '/greetings/second');

        Assert::same($second['pid'], $first['pid'], 'One worker must run both activities.');
        Assert::same($first['state'], ['before' => 'initial', 'after' => 'changed']);
        Assert::same($second['state'], $first['state']);
    }

    /**
     * Called from the test body, not from a hook: Testo turns SkipTest into a skipped test only there.
     */
    private static function server(): Server
    {
        \extension_loaded('grpc') or throw Daemon::unavailable('The Temporal client requires the gRPC extension.');

        self::$temporal ??= TemporalServer::start();

        return self::$server ??= Server::start('.rr.temporal.yaml', ['http', 'temporal'], [
            'ACCEPTANCE_TEMPORAL' => self::$temporal->address,
            'ACCEPTANCE_TEMPORAL_NAMESPACE' => TemporalServer::NAMESPACE,
        ]);
    }
}
