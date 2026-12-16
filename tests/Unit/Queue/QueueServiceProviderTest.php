<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Queue;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Foundation\Application;
use Illuminate\Queue\QueueManager;
use RoadRunner\Jobs\DTO\V1\Stat;
use RoadRunner\Jobs\DTO\V1\Stats;
use Spiral\RoadRunnerLaravel\Queue\QueueServiceProvider;
use Spiral\RoadRunnerLaravel\Queue\RoadRunnerQueue;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordedRelay;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class QueueServiceProviderTest
{
    private FrameworkState $state;
    private RecordedRelay $relay;

    public function test_roadrunner_connection_reads_the_configured_queue_over_rpc(): void
    {
        $this->relay->reply((new Stats(['stats' => [
            new Stat(['pipeline' => 'default', 'active' => 1]),
            new Stat(['pipeline' => 'mails', 'active' => 7]),
        ]]))->serializeToString());

        $queue = self::connect(['queue' => 'mails']);

        Assert::instanceOf($queue, RoadRunnerQueue::class);
        Assert::same($queue->getConnectionName(), 'rr');
        Assert::same($queue->pendingSize(), 7);
        Assert::same($this->relay->calls(), [['jobs.Stat', '']]);
    }

    public function test_connection_options_are_the_defaults_of_the_queue(): never
    {
        $queue = self::connect(['queue' => 'mails', 'options' => ['priority' => -1]]);

        // The options are validated only when a job is pushed.
        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('The `priority` queue option must be a non-negative integer.');

        $queue->pushRaw('{}');
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataSet([[], 'The `queue` option of a RoadRunner queue connection must be a non-empty string.'], 'no queue')]
    #[DataSet([['queue' => ''], 'The `queue` option of a RoadRunner queue connection must be a non-empty string.'], 'empty queue')]
    #[DataSet([['queue' => ['mails']], 'The `queue` option of a RoadRunner queue connection must be a non-empty string.'], 'queue array')]
    #[DataSet([['queue' => 'mails', 'options' => 'fast'], 'The `options` option of a RoadRunner queue connection must be an array.'], 'options string')]
    public function test_invalid_connection_config_is_rejected(array $config, string $message): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        self::connect($config);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->state = FrameworkState::capture();
        $this->relay = new RecordedRelay();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->state->restore();
        $this->relay->close();
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function connect(array $config): Queue
    {
        $app = new Application(\sys_get_temp_dir());
        $app->instance('config', new Repository([
            'queue' => ['connections' => ['rr' => ['driver' => 'roadrunner'] + $config]],
        ]));
        $app->singleton('queue', static fn(Application $app): QueueManager => new QueueManager($app));
        $app->register(QueueServiceProvider::class);
        $app->boot();

        return $app->make('queue')->connection('rr');
    }
}
