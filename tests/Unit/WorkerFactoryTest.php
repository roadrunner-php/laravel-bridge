<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit;

use Spiral\RoadRunner\Environment\Mode;
use Spiral\RoadRunnerLaravel\Grpc\GrpcWorker;
use Spiral\RoadRunnerLaravel\Http\HttpWorker;
use Spiral\RoadRunnerLaravel\Queue\QueueWorker;
use Spiral\RoadRunnerLaravel\Temporal\TemporalWorker;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\ProjectDirectory;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordingWorker;
use Spiral\RoadRunnerLaravel\WorkerFactory;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class WorkerFactoryTest
{
    private ProjectDirectory $project;
    private mixed $previousMode = null;

    /**
     * @param class-string $class
     */
    #[DataSet([Mode::MODE_HTTP, HttpWorker::class], 'http')]
    #[DataSet([Mode::MODE_JOBS, QueueWorker::class], 'jobs')]
    #[DataSet([Mode::MODE_GRPC, GrpcWorker::class], 'grpc')]
    #[DataSet([Mode::MODE_TEMPORAL, TemporalWorker::class], 'temporal')]
    public function test_default_worker_is_created_for_every_mode(string $mode, string $class): void
    {
        $worker = (new WorkerFactory($this->project->path))->make($mode);

        Assert::same($worker::class, $class);
    }

    public function test_auto_mode_is_taken_from_the_environment(): void
    {
        $_SERVER['RR_MODE'] = Mode::MODE_JOBS;

        $worker = (new WorkerFactory($this->project->path))->make();

        Assert::instanceOf($worker, QueueWorker::class);
    }

    public function test_project_config_is_merged_over_the_default_workers(): void
    {
        $this->project->configure(['workers' => ['http' => RecordingWorker::class, 'custom' => RecordingWorker::class]]);
        $factory = new WorkerFactory($this->project->path);

        Assert::instanceOf($factory->make('http'), RecordingWorker::class);
        Assert::instanceOf($factory->make('custom'), RecordingWorker::class);
        Assert::instanceOf($factory->make('jobs'), QueueWorker::class);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataSet([[]], 'no workers')]
    #[DataSet([['workers' => null]], 'null workers')]
    #[DataSet([['workers' => 'http']], 'string workers')]
    public function test_project_config_without_a_worker_map_keeps_the_defaults(array $config): void
    {
        $this->project->configure($config);

        Assert::instanceOf((new WorkerFactory($this->project->path))->make('http'), HttpWorker::class);
    }

    public function test_arguments_are_passed_to_the_worker(): void
    {
        $this->project->configure(['workers' => ['custom' => RecordingWorker::class]]);

        $worker = (new WorkerFactory($this->project->path))->make('custom', 'first', 2);

        Assert::instanceOf($worker, RecordingWorker::class);
        Assert::same($worker->arguments, ['first', 2]);
    }

    public function test_unknown_mode_is_rejected(): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('Unsupported worker mode: smtp');

        (new WorkerFactory($this->project->path))->make('smtp');
    }

    #[DataSet([\stdClass::class, 'stdClass'], 'class without the interface')]
    #[DataSet([42, 'int'], 'not a class name')]
    public function test_invalid_worker_class_is_rejected_for_any_mode(mixed $class, string $reported): never
    {
        $this->project->configure(['workers' => ['custom' => $class]]);

        Expect::exception(\RuntimeException::class)
            ->withMessage("Class [{$reported}] should implements [Spiral\RoadRunnerLaravel\WorkerInterface] interface");

        (new WorkerFactory($this->project->path))->make('http');
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->previousMode = $_SERVER['RR_MODE'] ?? null;
        $this->project = new ProjectDirectory();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        unset($_SERVER['RR_MODE']);
        $this->previousMode === null or $_SERVER['RR_MODE'] = $this->previousMode;
        $this->project->remove();
    }
}
