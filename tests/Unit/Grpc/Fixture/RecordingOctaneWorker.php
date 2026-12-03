<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture;

use Illuminate\Http\Request;
use Laravel\Octane\Contracts\Worker;
use Laravel\Octane\RequestContext;

/**
 * Runs tasks inline and records the order of tasks and releases.
 */
final class RecordingOctaneWorker implements Worker
{
    /** @var list<string> */
    public array $log = [];

    #[\Override]
    public function boot(): void {}

    #[\Override]
    public function handle(Request $request, RequestContext $context): void
    {
        throw new \BadMethodCallException('The gRPC server runs tasks only.');
    }

    #[\Override]
    public function handleTask($data): mixed
    {
        $this->log[] = 'task';

        return $data();
    }

    #[\Override]
    public function terminate(): void {}

    public function operationReleased(): void
    {
        $this->log[] = 'released';
    }
}
