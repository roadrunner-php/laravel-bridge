<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Grpc;

use Spiral\RoadRunner\Payload;
use Spiral\RoadRunner\WorkerInterface;
use Spiral\RoadRunnerLaravel\Grpc\Server;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\RecordingOctaneWorker;
use Testo\Assert;
use Testo\Test;

#[Test]
final class ServerTest
{
    public function test_operation_is_released_after_each_call(): void
    {
        $octane = new RecordingOctaneWorker();
        $header = \json_encode(['service' => 'Unknown', 'method' => 'Call', 'context' => []], \JSON_THROW_ON_ERROR);
        $relay = \Mockery::mock(WorkerInterface::class);
        $relay->shouldReceive('waitPayload')->andReturn(new Payload('', $header), new Payload('', $header), null);
        $relay->shouldReceive('respond')->twice();

        (new Server($octane))->serve($relay);

        Assert::same($octane->log, ['task', 'released', 'task', 'released']);
    }
}
