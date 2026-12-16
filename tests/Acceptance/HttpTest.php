<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Testo\Assert;
use Testo\Test;

#[Test]
final class HttpTest
{
    use UsesServer;

    public function test_request_gets_the_response_of_its_route(): void
    {
        $response = self::server()->request('POST', '/echo/bridge?greeting=hello', ['items' => [1, 2]]);

        Assert::same($response->getStatusCode(), 201);
        Assert::same($response->getHeaderLine('X-Fixture'), 'yes');
        Assert::same(\json_decode((string) $response->getBody(), true), [
            'name' => 'bridge',
            'greeting' => 'hello',
            'items' => [1, 2],
        ]);
    }

    public function test_application_state_does_not_leak_into_the_next_request(): void
    {
        $first = self::server()->json('POST', '/state');
        $second = self::server()->json('POST', '/state');

        Assert::same($second['pid'], $first['pid'], 'Both requests must be served by one worker.');
        Assert::same($first['before'], ['config' => 'initial', 'instance' => false]);
        Assert::same($first['after'], ['config' => 'changed', 'instance' => true]);
        Assert::same($second['before'], $first['before']);
    }

    public function test_worker_keeps_serving_after_an_exception_in_a_route(): void
    {
        $pid = self::server()->json('GET', '/pid');

        $response = self::server()->request('GET', '/boom');

        Assert::same($response->getStatusCode(), 500);
        Assert::same(self::server()->json('GET', '/pid'), $pid);
    }
}
