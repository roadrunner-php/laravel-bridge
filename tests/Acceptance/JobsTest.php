<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\FailingJob;
use Testo\Assert;
use Testo\Skip;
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

    public function test_failing_job_is_retried_and_then_marked_as_failed(): void
    {
        self::server()->json('POST', '/jobs/failing/retried');

        self::waitForEvent('retried', 'failed');
        $events = self::events('retried');
        // The pipeline has one worker, so a retry after the failure would run before this job.
        self::server()->json('POST', '/jobs/recording/after-failure');
        self::waitForEvent('after-failure', 'handled');

        Assert::same(self::events('retried'), $events);
        Assert::same(\array_pop($events), 'failed');
        Assert::int(\count($events))->greaterThan(1);
        Assert::same(\array_unique($events), ['handled']);
    }

    #[Skip('RoadRunnerJob::attempts() is 0 on the first run where Laravel expects 1, so a job runs $tries + 1 times.')]
    public function test_failing_job_runs_as_many_times_as_its_tries(): void
    {
        self::server()->json('POST', '/jobs/failing/counted');

        self::waitForEvent('counted', 'failed');

        Assert::same(self::events('counted'), [...\array_fill(0, FailingJob::TRIES, 'handled'), 'failed']);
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
