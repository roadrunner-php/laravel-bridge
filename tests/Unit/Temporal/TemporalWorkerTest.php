<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Temporal;

use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Spiral\RoadRunnerLaravel\Temporal\Declaration\DeclarationDto;
use Spiral\RoadRunnerLaravel\Temporal\Declaration\DeclarationType;
use Spiral\RoadRunnerLaravel\Temporal\DeclarationRegistryInterface;
use Spiral\RoadRunnerLaravel\Temporal\TemporalWorker;
use Spiral\RoadRunnerLaravel\Temporal\Worker\WorkersRegistryInterface;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordingExceptionHandler;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\WorkerApplication;
use Spiral\RoadRunnerLaravel\Tests\Unit\Temporal\Fixture\GreetingWorkflow;
use Spiral\RoadRunnerLaravel\Tests\Unit\Temporal\Fixture\PaymentActivity;
use Spiral\RoadRunnerLaravel\Tests\Unit\Temporal\Fixture\PlainService;
use Temporal\Worker\WorkerFactoryInterface;
use Temporal\Worker\WorkerInterface;
use Testo\Assert;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class TemporalWorkerTest
{
    private FrameworkState $state;

    /** @var list<string> What happened to the Temporal workers, as `queue: action`. */
    private array $log = [];

    private ?\Closure $activityFactory = null;
    private ?Container $containerOnRun = null;

    public function test_declarations_are_registered_on_their_task_queues_before_the_loop_starts(): void
    {
        $this->runWorker(['declarations' => [GreetingWorkflow::class, PaymentActivity::class]]);

        Assert::same($this->log, [
            'greetings: workflow ' . GreetingWorkflow::class,
            'payments: activity ' . PaymentActivity::class,
            'billing: activity ' . PaymentActivity::class,
            'run',
        ]);
    }

    public function test_activities_are_created_by_the_application(): void
    {
        $activity = new PaymentActivity();

        $this->runWorker(
            ['declarations' => [PaymentActivity::class]],
            static fn(Application $app) => $app->instance(PaymentActivity::class, $activity),
        );

        Assert::instanceOf($this->activityFactory, \Closure::class);
        Assert::same(($this->activityFactory)(), $activity);
    }

    public function test_task_queue_of_a_declaration_wins_over_the_attributes(): void
    {
        $declarations = \Mockery::mock(DeclarationRegistryInterface::class);
        $declarations->shouldReceive('getDeclarationList')->andReturn([
            new DeclarationDto(DeclarationType::Activity, new \ReflectionClass(PaymentActivity::class), 'explicit'),
            new DeclarationDto(DeclarationType::Workflow, new \ReflectionClass(PlainService::class)),
        ]);

        $this->runWorker(
            ['defaultWorker' => 'fallback'],
            static fn(Application $app) => $app->instance(DeclarationRegistryInterface::class, $declarations),
        );

        Assert::same($this->log, [
            'explicit: activity ' . PaymentActivity::class,
            'fallback: workflow ' . PlainService::class,
            'run',
        ]);
    }

    public function test_default_worker_is_created_without_declarations(): void
    {
        $this->runWorker([]);

        Assert::same($this->log, ['default: created', 'run']);
    }

    public function test_booted_application_is_the_global_container(): void
    {
        $booted = null;

        $this->runWorker([], static function (Application $app) use (&$booted): void {
            $booted = $app;
            // Warming services is the last step of creating the application: one of them replaces the container.
            $app->make('config')->set('octane.warm', ['container.replaced']);
            $app->bind('container.replaced', static fn() => Container::setInstance(new Container()));
        });

        Assert::instanceOf($booted, Application::class);
        Assert::same($this->containerOnRun, $booted);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->log = [];
        $this->activityFactory = null;
        $this->containerOnRun = null;
        $this->state = FrameworkState::capture();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->state->restore();
        WorkerApplication::cleanUp();
    }

    /**
     * @param array<string, mixed> $config
     * @param \Closure(Application): mixed|null $configure
     */
    private function runWorker(array $config, ?\Closure $configure = null): void
    {
        $registry = \Mockery::mock(WorkersRegistryInterface::class);
        $registry->shouldReceive('get')->andReturnUsing(fn(string $queue): WorkerInterface => $this->worker($queue));

        $factory = \Mockery::mock(WorkerFactoryInterface::class);
        $factory->shouldReceive('run')->once()->andReturnUsing(function (): void {
            $this->log[] = 'run';
            $this->containerOnRun = Container::getInstance();
        });

        (new TemporalWorker())->start(WorkerApplication::options(
            new RecordingExceptionHandler(),
            static function (Application $app) use ($config, $configure, $registry, $factory): void {
                $app->make('config')->set('roadrunner.temporal', $config);
                $app->instance(WorkersRegistryInterface::class, $registry);
                $app->instance(WorkerFactoryInterface::class, $factory);
                $configure === null or $configure($app);
            },
        ));
    }

    private function worker(string $queue): WorkerInterface
    {
        $position = \count($this->log);
        $this->log[] = "{$queue}: created";

        $worker = \Mockery::mock(WorkerInterface::class);
        $worker->shouldReceive('registerWorkflowTypes')->andReturnUsing(
            function (string ...$types) use ($position, $queue, $worker): WorkerInterface {
                $this->log[$position] = "{$queue}: workflow " . \implode(', ', $types);

                return $worker;
            },
        );
        $worker->shouldReceive('registerActivity')->andReturnUsing(
            function (string $type, ?callable $factory = null) use ($position, $queue, $worker): WorkerInterface {
                $this->log[$position] = "{$queue}: activity {$type}";
                $this->activityFactory = $factory === null ? null : $factory(...);

                return $worker;
            },
        );

        return $worker;
    }
}
