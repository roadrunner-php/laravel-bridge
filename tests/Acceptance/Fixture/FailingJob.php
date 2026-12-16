<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture;

final class FailingJob extends RecordingJob
{
    public const TRIES = 3;

    public int $tries = self::TRIES;

    #[\Override]
    public function handle(): void
    {
        parent::handle();

        throw new \RuntimeException('The job always fails.');
    }

    public function failed(\Throwable $e): void
    {
        $this->record('failed');
    }
}
