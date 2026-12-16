<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Grpc;

use Illuminate\Foundation\Application;
use RoadRunner\Jobs\DTO\V1\Stat;
use Spiral\RoadRunnerLaravel\Grpc\GrpcWorker;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordedRelay;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordingExceptionHandler;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\WorkerApplication;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\EchoServiceInterface;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\PlainEchoService;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\RecordingInterceptor;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\ScriptedEchoService;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class GrpcWorkerTest
{
    private FrameworkState $state;
    private RecordedRelay $relay;

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigs(): iterable
    {
        $service = EchoServiceInterface::class;

        yield 'services are not an array' => [
            ['services' => 'echo'],
            'The `roadrunner.grpc.services` option must be an array.',
        ];
        yield 'service key is not a service interface' => [
            ['services' => [\stdClass::class => PlainEchoService::class]],
            'gRPC service key must be an interface extending ServiceInterface, `stdClass` given.',
        ];
        yield 'services are a list' => [
            ['services' => [PlainEchoService::class]],
            'gRPC service key must be an interface extending ServiceInterface, `0` given.',
        ];
        yield 'service array without a class' => [
            ['services' => [$service => ['interceptors' => []]]],
            "Service array must have a class name at index 'service' for interface: {$service}",
        ];
        yield 'service array with an object' => [
            ['services' => [$service => ['service' => new PlainEchoService()]]],
            "Service array must have a class name at index 'service' for interface: {$service}",
        ];
        yield 'service is an object' => [
            ['services' => [$service => new PlainEchoService()]],
            "Service for interface `{$service}` must be a class name.",
        ];
        yield 'class does not implement the interface' => [
            ['services' => [$service => \stdClass::class]],
            "Service `stdClass` must implement `{$service}`.",
        ];
        yield 'interceptors are not an array' => [
            ['interceptors' => 'audit'],
            'gRPC interceptors must be listed in an array.',
        ];
        yield 'interceptor of a wrong type' => [
            ['interceptors' => [new \stdClass()]],
            'gRPC interceptor must be a class name or an instance of Spiral\Interceptors\InterceptorInterface, stdClass given.',
        ];
        yield 'empty interceptor name' => [
            ['interceptors' => ['']],
            'gRPC interceptor must be a class name or an instance of Spiral\Interceptors\InterceptorInterface, string given.',
        ];
        yield 'service interceptors are not an array' => [
            ['services' => [$service => ['service' => PlainEchoService::class, 'interceptors' => 'audit']]],
            'gRPC interceptors must be listed in an array.',
        ];
    }

    public function test_configured_service_handles_calls(): void
    {
        $this->pushCall('ping');
        $this->relay->stop();

        $this->runWorker([
            'services' => [EchoServiceInterface::class => PlainEchoService::class],
            'interceptors' => [new RecordingInterceptor('global')],
        ]);

        $frames = $this->relay->sent();
        Assert::count($frames, 1);
        Assert::same((string) $frames[0]->payload, '{}' . (new Stat(['pipeline' => 'ping']))->serializeToString());
        Assert::same(RecordingInterceptor::$log, ['global']);
    }

    public function test_service_interceptors_run_after_the_global_ones(): void
    {
        $this->pushCall('ping');
        $this->relay->stop();

        $this->runWorker(
            [
                'services' => [
                    EchoServiceInterface::class => [
                        'service' => PlainEchoService::class,
                        'interceptors' => ['service.interceptor'],
                    ],
                ],
                'interceptors' => [new RecordingInterceptor('first'), new RecordingInterceptor('second')],
            ],
            static fn(Application $app) => $app->instance('service.interceptor', new RecordingInterceptor('service')),
        );

        Assert::same(RecordingInterceptor::$log, ['first', 'second', 'service']);
    }

    public function test_application_debug_mode_exposes_the_exception(): void
    {
        $failure = new \LogicException('Service failed');
        $this->pushCall('ping');
        $this->relay->stop();

        $this->runWorker(
            ['services' => [EchoServiceInterface::class => 'echo']],
            static function (Application $app) use ($failure): void {
                $app->make('config')->set('app.debug', true);
                $app->instance('echo', new ScriptedEchoService(static fn(): never => throw $failure));
            },
        );

        Assert::same((string) $this->relay->sent()[0]->payload, (string) $failure);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigs')]
    public function test_invalid_config_is_rejected(array $config, string $message): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        $this->runWorker($config);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        RecordingInterceptor::$log = [];
        $this->state = FrameworkState::capture();
        $this->relay = new RecordedRelay();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->state->restore();
        WorkerApplication::cleanUp();
        $this->relay->close();
    }

    private function pushCall(string $pipeline): void
    {
        $this->relay->push(
            \json_encode(
                ['service' => EchoServiceInterface::NAME, 'method' => 'Echo', 'context' => []],
                \JSON_THROW_ON_ERROR,
            ),
            (new Stat(['pipeline' => $pipeline]))->serializeToString(),
        );
    }

    /**
     * @param array<string, mixed> $config
     * @param \Closure(Application): mixed|null $configure
     */
    private function runWorker(array $config, ?\Closure $configure = null): void
    {
        $options = WorkerApplication::options(
            new RecordingExceptionHandler(),
            static function (Application $app) use ($config, $configure): void {
                $app->make('config')->set('roadrunner.grpc', $config);
                $configure === null or $configure($app);
            },
        );

        (new GrpcWorker())->start($options);
    }
}
