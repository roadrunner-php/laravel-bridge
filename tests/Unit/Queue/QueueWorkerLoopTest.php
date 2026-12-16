<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Queue;

use Illuminate\Foundation\Application;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Jobs\Job;
use Laravel\Octane\Events\OperationReleased;
use Spiral\RoadRunner\Jobs\Task\Type;
use Spiral\RoadRunnerLaravel\Queue\QueueWorker;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordedRelay;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordingExceptionHandler;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\WorkerApplication;
use Testo\Assert;
use Testo\Core\Exception\SkipTest;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Skip;
use Testo\Test;

/**
 * Runs the whole loop: the tasks come from the relay and the replies are what RoadRunner would receive.
 */
#[Test]
final class QueueWorkerLoopTest
{
    private FrameworkState $state;
    private RecordedRelay $relay;
    private RecordingExceptionHandler $exceptions;

    /** @var list<array{string, mixed}> */
    private array $handled = [];

    /** @var list<string> */
    private array $events = [];

    public function test_tasks_are_processed_until_the_worker_is_stopped(): void
    {
        $this->pushTask('first', ['data' => ['n' => 1]]);
        $this->pushTask('second', ['data' => ['n' => 2]]);
        $this->relay->stop();

        $this->runWorker();

        Assert::same($this->handled, [['first', ['n' => 1]], ['second', ['n' => 2]]]);
        Assert::same($this->replies(), [
            ['type' => Type::SUCCESS, 'data' => []],
            ['type' => Type::SUCCESS, 'data' => []],
        ]);
        Assert::same($this->exceptions->reported, []);
    }

    public function test_operation_is_released_after_each_task(): void
    {
        \class_exists(OperationReleased::class) or throw new SkipTest('Requires laravel/octane 2.24 or later.');
        $this->pushTask('first');
        $this->pushTask('second');
        $this->relay->stop();

        $this->runWorker();

        Assert::same($this->events, ['processed', 'released', 'processed', 'released']);
    }

    public function test_failing_task_is_requeued_and_does_not_stop_the_worker(): void
    {
        $failure = new \RuntimeException('boom');
        $this->pushTask('failing', ['maxTries' => 5]);
        $this->pushTask('next');
        $this->relay->stop();

        $this->runWorker(static fn(Job $job) => $job->getJobId() === 'failing' ? throw $failure : null);

        Assert::same($this->replies(), [
            [
                'type' => Type::REQUEUE,
                'data' => ['message' => 'release', 'delay_seconds' => 0, 'headers' => ['attempts' => ['1']]],
            ],
            ['type' => Type::SUCCESS, 'data' => []],
        ]);
        Assert::true(($this->exceptions->reported[0] ?? null) === $failure);
    }

    public function test_backoff_delays_are_used_from_the_first_one(): void
    {
        $this->pushTask('first delivery', ['maxTries' => 5, 'backoff' => '5,15']);
        $this->pushTask('second delivery', ['maxTries' => 5, 'backoff' => '5,15'], attempts: 1);
        $this->relay->stop();

        $this->runWorker(static fn() => throw new \RuntimeException('boom'));

        Assert::same(\array_column(\array_column($this->replies(), 'data'), 'delay_seconds'), [5, 15]);
    }

    public function test_job_with_a_single_try_is_not_requeued(): void
    {
        $this->pushTask('only try', ['maxTries' => 1]);
        $this->pushTask('worker default');
        $this->relay->stop();

        $this->runWorker(static fn() => throw new \RuntimeException('boom'));

        Assert::same(\array_column($this->replies(), 'type'), [Type::ERROR, Type::ERROR]);
    }

    public function test_job_is_failed_on_its_last_try(): void
    {
        $this->pushTask('first try', ['maxTries' => 2]);
        $this->pushTask('second try', ['maxTries' => 2], attempts: 1);
        $this->relay->stop();

        $this->runWorker(static fn() => throw new \RuntimeException('boom'));

        Assert::same(\array_column($this->replies(), 'type'), [Type::REQUEUE, Type::ERROR]);
    }

    #[Skip('Bug: both QueueWorker::process() and runJob() report the job exception')]
    public function test_job_exception_is_reported_once(): void
    {
        $this->pushTask('failing', ['maxTries' => 5]);
        $this->relay->stop();

        $this->runWorker(static fn() => throw new \RuntimeException('boom'));

        // Only the messages: a failed comparison of the exceptions would dump the whole application.
        Assert::same(
            \array_map(static fn(\Throwable $e): string => $e->getMessage(), $this->exceptions->reported),
            ['boom'],
        );
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->handled = [];
        $this->events = [];
        $this->exceptions = new RecordingExceptionHandler();
        $this->state = FrameworkState::capture();
        $this->relay = new RecordedRelay();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        // The traces of the reported exceptions hold the worker and its relay.
        unset($this->exceptions);
        $this->state->restore();
        WorkerApplication::cleanUp();
        $this->relay->close();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function pushTask(string $id, array $payload = [], ?int $attempts = null): void
    {
        $this->relay->push(
            \json_encode([
                'id' => $id,
                'job' => 'demo',
                'pipeline' => 'default',
                'headers' => $attempts === null ? [] : ['attempts' => [(string) $attempts]],
            ], \JSON_THROW_ON_ERROR),
            \json_encode($payload + ['job' => 'demo@handle', 'data' => []], \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param \Closure(Job): void|null $onHandle
     */
    private function runWorker(?\Closure $onHandle = null): void
    {
        $handler = new class(function (Job $job, mixed $data) use ($onHandle): void {
            $this->handled[] = [$job->getJobId(), $data];
            $onHandle === null or $onHandle($job);
        }) {

            public function __construct(private readonly \Closure $handler) {}

            public function handle(Job $job, mixed $data): void
            {
                ($this->handler)($job, $data);
            }
        };

        $options = WorkerApplication::options($this->exceptions, function (Application $app) use ($handler): void {
            $app->instance('demo', $handler);
            $app->make('events')->listen(JobProcessed::class, function (): void {
                $this->events[] = 'processed';
            });
            $app->make('events')->listen(OperationReleased::class, function (): void {
                $this->events[] = 'released';
            });
        });

        (new QueueWorker())->start($options);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function replies(): array
    {
        $replies = [];
        foreach ($this->relay->sent() as $frame) {
            $replies[] = \json_decode((string) $frame->payload, true, flags: \JSON_THROW_ON_ERROR);
        }

        return $replies;
    }
}
