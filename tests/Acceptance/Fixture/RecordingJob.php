<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecordingJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        // SerializesModels restores it from the scope of the child class, which neither a private
        // nor, before PHP 8.4, a readonly property allows.
        protected string $id,
    ) {}

    public function handle(): void
    {
        $this->record('handled');
    }

    protected function record(string $event): void
    {
        \file_put_contents(\storage_path('jobs.log'), "$this->id $event\n", \FILE_APPEND | \LOCK_EX);
    }
}
