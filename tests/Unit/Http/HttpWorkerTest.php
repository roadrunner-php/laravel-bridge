<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Http;

use Illuminate\Foundation\Application;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Events\WorkerStopping;
use Spiral\Goridge\Frame;
use Spiral\RoadRunnerLaravel\Http\HttpWorker;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordedRelay;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordingExceptionHandler;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\WorkerApplication;
use Testo\Assert;
use Testo\Core\Exception\SkipTest;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * Runs the loop until RoadRunner stops the worker. A broken relay ends the process with `exit(1)`, so it cannot be
 * covered here.
 */
#[Test]
final class HttpWorkerTest
{
    private FrameworkState $state;
    private RecordedRelay $relay;

    /** @var list<string> */
    private array $events = [];

    private ?bool $runningInConsole = null;

    /** @var array{mixed, mixed} Prior `$_ENV` and `$_SERVER` values of `APP_RUNNING_IN_CONSOLE`. */
    private array $consoleEnvironment = [null, null];

    public function test_requests_are_handled_until_the_worker_is_stopped(): void
    {
        $this->pushRequest('name=first');
        $this->pushRequest('name=second');
        $this->relay->stop();

        $this->runWorker();

        Assert::same(\array_map(self::response(...), $this->relay->sent()), [
            [200, 'Hello, first'],
            [200, 'Hello, second'],
        ]);
    }

    public function test_worker_is_terminated_after_the_last_request(): void
    {
        $this->pushRequest('name=first');
        $this->relay->stop();

        $this->runWorker();

        Assert::same(\array_values(\array_diff($this->events, ['released'])), ['terminated', 'stopping']);
    }

    public function test_operation_is_released_after_each_request(): void
    {
        \class_exists(OperationReleased::class) or throw new SkipTest('Requires laravel/octane 2.24 or later.');
        $this->pushRequest('name=first');
        $this->pushRequest('name=second');
        $this->relay->stop();

        $this->runWorker();

        Assert::same($this->events, ['terminated', 'released', 'terminated', 'released', 'stopping']);
    }

    public function test_application_does_not_run_in_console(): void
    {
        $_SERVER['APP_RUNNING_IN_CONSOLE'] = 'true';
        $this->relay->stop();

        $this->runWorker();

        Assert::false($this->runningInConsole);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->events = [];
        $this->consoleEnvironment = [$_ENV['APP_RUNNING_IN_CONSOLE'] ?? null, $_SERVER['APP_RUNNING_IN_CONSOLE'] ?? null];
        $this->state = FrameworkState::capture();
        $this->relay = new RecordedRelay();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        [$env, $server] = $this->consoleEnvironment;
        unset($_ENV['APP_RUNNING_IN_CONSOLE'], $_SERVER['APP_RUNNING_IN_CONSOLE']);
        $env === null or $_ENV['APP_RUNNING_IN_CONSOLE'] = $env;
        $server === null or $_SERVER['APP_RUNNING_IN_CONSOLE'] = $server;
        $this->state->restore();
        WorkerApplication::cleanUp();
        $this->relay->close();
    }

    /**
     * @return array{int, string} Status and body.
     */
    private static function response(Frame $frame): array
    {
        $payload = (string) $frame->payload;
        $head = \json_decode(\substr($payload, 0, $frame->options[0]), true, flags: \JSON_THROW_ON_ERROR);

        return [$head['status'], \substr($payload, $frame->options[0])];
    }

    private function pushRequest(string $query): void
    {
        $this->relay->push(\json_encode([
            'remoteAddr' => '127.0.0.1',
            'protocol' => 'HTTP/1.1',
            'method' => 'GET',
            'uri' => 'http://localhost/hello?' . $query,
            'rawQuery' => $query,
            'headers' => ['Host' => ['localhost']],
            'parsed' => false,
        ], \JSON_THROW_ON_ERROR));
    }

    private function runWorker(): void
    {
        $options = WorkerApplication::options(new RecordingExceptionHandler(), function (Application $app): void {
            $this->runningInConsole = $app->runningInConsole();
            $names = [
                RequestTerminated::class => 'terminated',
                OperationReleased::class => 'released',
                WorkerStopping::class => 'stopping',
            ];
            foreach ($names as $event => $name) {
                $app->make('events')->listen($event, function () use ($name): void {
                    $this->events[] = $name;
                });
            }
        });

        // Only the address from the options leads to the recorded relay.
        unset($_SERVER['RR_RELAY']);

        (new HttpWorker())->start($options);
    }
}
