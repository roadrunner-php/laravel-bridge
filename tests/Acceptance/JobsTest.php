<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\FailingJob;
use Testo\Assert;
use Testo\Test;

#[Test]
final class JobsTest
{
    use UsesServer;

    public function test_dispatched_job_is_executed(): void
    {
        self::server()->json('POST', '/jobs/recording/simple');

        self::waitForEvent('simple', 'handled');

        Assert::same(self::events('simple'), ['handled']);
    }

    public function test_failing_job_is_marked_as_failed_after_its_last_try(): void
    {
        self::server()->json('POST', '/jobs/failing/retried');

        self::waitForEvent('retried', 'failed');
        // The pipeline has one worker, so a retry after the failure would run before this job.
        self::server()->json('POST', '/jobs/recording/after-failure');
        self::waitForEvent('after-failure', 'handled');

        Assert::same(self::events('retried'), [...\array_fill(0, FailingJob::TRIES, 'handled'), 'failed']);
    }

    private static function waitForEvent(string $id, string $event): void
    {
        self::server()->waitFor(
            static fn(): bool => \in_array($event, self::events($id), true),
            "the job `$id` to be $event",
        );
    }

    /**
     * @return list<string>
     */
    private static function events(string $id): array
    {
        $events = [];
        foreach (\explode("\n", self::server()->file('storage/jobs.log')) as $line) {
            [$job, $event] = \explode(' ', $line) + ['', ''];
            $job === $id and $events[] = $event;
        }

        return $events;
    }
}
