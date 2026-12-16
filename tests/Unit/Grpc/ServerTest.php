<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Grpc;

use Google\Rpc\Status;
use Illuminate\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Psr\Container\ContainerInterface;
use RoadRunner\Jobs\DTO\V1\Stat;
use Spiral\Interceptors\Context\CallContextInterface;
use Spiral\Interceptors\HandlerInterface;
use Spiral\Interceptors\InterceptorInterface;
use Spiral\RoadRunner\GRPC\ContextInterface;
use Spiral\RoadRunner\GRPC\Exception\GRPCException;
use Spiral\RoadRunner\GRPC\ResponseHeaders;
use Spiral\RoadRunner\GRPC\ResponseTrailers;
use Spiral\RoadRunner\GRPC\StatusCode;
use Spiral\RoadRunner\Payload;
use Spiral\RoadRunner\WorkerInterface;
use Spiral\RoadRunnerLaravel\Grpc\Server;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordingExceptionHandler;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\EchoServiceInterface;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\PlainEchoService;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\RecordingInterceptor;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\RecordingOctaneWorker;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\ScriptedEchoService;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class ServerTest
{
    private ?Container $previousContainer = null;
    private RecordingExceptionHandler $exceptions;

    /** @var list<Payload> */
    private array $responses = [];

    /** @var list<string> */
    private array $errors = [];

    public function test_operation_is_released_after_each_call(): void
    {
        $octane = new RecordingOctaneWorker();
        $header = \json_encode(['service' => 'Unknown', 'method' => 'Call', 'context' => []], \JSON_THROW_ON_ERROR);
        $relay = \Mockery::mock(WorkerInterface::class);
        $relay->shouldReceive('waitPayload')->andReturn(new Payload('', $header), new Payload('', $header), null);
        $relay->shouldReceive('respond')->twice();

        (new Server($octane))->serve($relay);

        Assert::same($octane->log, ['task', 'released', 'task', 'released']);
    }

    public function test_service_result_is_sent_back(): void
    {
        $server = new Server(new RecordingOctaneWorker());
        $server->registerService(EchoServiceInterface::class, new PlainEchoService());

        $server->serve($this->relay(['ping']));

        Assert::count($this->responses, 1);
        Assert::same(self::pipeline($this->responses[0]->body), 'ping');
        Assert::same($this->responses[0]->header, '{}');
        Assert::same($this->errors, []);
    }

    public function test_call_context_and_response_metadata_are_passed_to_the_service(): void
    {
        $requestId = null;
        $server = new Server(new RecordingOctaneWorker());
        $server->registerService(EchoServiceInterface::class, new ScriptedEchoService(
            static function (ContextInterface $ctx, Stat $in) use (&$requestId): Stat {
                $requestId = $ctx->getValue('x-request-id');
                $ctx->getValue(ResponseHeaders::class)->set('x-header', 'h');
                $ctx->getValue(ResponseTrailers::class)->set('x-trailer', 't');

                return $in;
            },
        ));

        $server->serve($this->relay(['ping'], ['x-request-id' => ['42']]));

        Assert::same($requestId, ['42']);
        Assert::same(
            self::headers($this->responses[0]),
            ['headers' => '{"x-header":"h"}', 'trailers' => '{"x-trailer":"t"}'],
        );
    }

    public function test_grpc_exception_is_sent_as_a_status(): void
    {
        $server = new Server(new RecordingOctaneWorker());
        $server->registerService(EchoServiceInterface::class, new ScriptedEchoService(
            static function (ContextInterface $ctx): never {
                $ctx->getValue(ResponseHeaders::class)->set('x-header', 'h');
                $ctx->getValue(ResponseTrailers::class)->set('x-trailer', 't');

                throw GRPCException::create('Not enough money', StatusCode::FAILED_PRECONDITION, details: [
                    new Stat(['pipeline' => 'detail']),
                ]);
            },
        ));

        $server->serve($this->relay(['ping']));

        Assert::same($this->responses[0]->body, '');
        $headers = self::headers($this->responses[0]);
        Assert::same(\array_keys($headers), ['error', 'headers', 'trailers']);
        Assert::same($headers['headers'], '{"x-header":"h"}');
        Assert::same($headers['trailers'], '{"x-trailer":"t"}');

        $status = self::status($headers['error']);
        Assert::same($status->getCode(), StatusCode::FAILED_PRECONDITION);
        Assert::same($status->getMessage(), 'Not enough money');
        Assert::count($status->getDetails(), 1);
        Assert::same($status->getDetails()[0]->unpack()->getPipeline(), 'detail');
        Assert::same($this->exceptions->reported, []);
        Assert::same($this->errors, []);
    }

    public function test_unknown_service_is_answered_with_not_found(): void
    {
        $server = new Server(new RecordingOctaneWorker());

        $server->serve($this->relay(['ping']));

        $headers = self::headers($this->responses[0]);
        Assert::same(\array_keys($headers), ['error']);
        $status = self::status($headers['error']);
        Assert::same($status->getCode(), StatusCode::NOT_FOUND);
        Assert::same($status->getMessage(), 'Service `test.Echo` not found.');
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataSet([[]], 'no options')]
    #[DataSet([['debug' => false]], 'disabled')]
    #[DataSet([['debug' => 'off']], 'disabled with a string')]
    public function test_unexpected_exception_is_reported_and_only_its_message_is_sent(array $options): void
    {
        $failure = new \LogicException('Service failed');

        $this->serveFailing($failure, $options);

        Assert::same($this->errors, ['Service failed']);
        Assert::same($this->responses, []);
        Assert::same($this->exceptions->reported, [$failure]);
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataSet([['debug' => true]], 'enabled')]
    #[DataSet([['debug' => 'on']], 'enabled with a string')]
    public function test_debug_mode_sends_the_whole_exception(array $options): void
    {
        $failure = new \LogicException('Service failed');

        $this->serveFailing($failure, $options);

        Assert::same($this->errors, [(string) $failure]);
    }

    public function test_finalizer_is_called_after_each_call_with_its_exception(): void
    {
        $failure = new \LogicException('Service failed');
        $server = new Server(new RecordingOctaneWorker());
        $server->registerService(EchoServiceInterface::class, new ScriptedEchoService(
            static fn(ContextInterface $ctx, Stat $in): Stat => $in->getPipeline() === 'fail' ? throw $failure : $in,
        ));
        $finalized = [];

        $server->serve($this->relay(['ok', 'fail']), static function (mixed ...$args) use (&$finalized): void {
            $finalized[] = $args;
        });

        Assert::same($finalized, [[], [$failure]]);
    }

    public function test_interceptors_run_in_the_given_order(): void
    {
        $container = \Mockery::mock(ContainerInterface::class);
        $container->shouldReceive('get')->once()->with('audit')->andReturn(new RecordingInterceptor('from container'));
        $server = new Server(new RecordingOctaneWorker(), container: $container);
        $server->registerService(EchoServiceInterface::class, new PlainEchoService(), [
            new RecordingInterceptor('instance'),
            'audit',
        ]);

        $server->serve($this->relay(['ping']));

        Assert::same(RecordingInterceptor::$log, ['instance', 'from container']);
        Assert::same(self::pipeline($this->responses[0]->body), 'ping');
    }

    public function test_interceptor_class_is_instantiated_without_a_container(): void
    {
        $interceptor = new class implements InterceptorInterface {
            public static int $calls = 0;

            public function intercept(CallContextInterface $context, HandlerInterface $handler): mixed
            {
                ++self::$calls;

                return $handler->handle($context);
            }
        };
        $server = new Server(new RecordingOctaneWorker());
        $server->registerService(EchoServiceInterface::class, new PlainEchoService(), [$interceptor::class]);

        $server->serve($this->relay(['ping']));

        Assert::same($interceptor::$calls, 1);
    }

    public function test_class_that_is_not_an_interceptor_is_rejected(): never
    {
        $server = new Server(new RecordingOctaneWorker());

        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('Interceptor stdClass must implement Spiral\Interceptors\InterceptorInterface.');

        $server->registerService(EchoServiceInterface::class, new PlainEchoService(), [\stdClass::class]);
    }

    public function test_object_that_is_not_an_interceptor_is_rejected(): never
    {
        $server = new Server(new RecordingOctaneWorker());

        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('Invalid interceptor instance of class stdClass.');

        $server->registerService(EchoServiceInterface::class, new PlainEchoService(), [new \stdClass()]);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->responses = [];
        $this->errors = [];
        $this->exceptions = new RecordingExceptionHandler();
        RecordingInterceptor::$log = [];

        $this->previousContainer = Container::getInstance();
        $container = new Container();
        $container->instance(ExceptionHandler::class, $this->exceptions);
        Container::setInstance($container);
    }

    #[AfterTest]
    public function tearDown(): void
    {
        Container::setInstance($this->previousContainer);
    }

    private static function pipeline(string $body): string
    {
        $message = new Stat();
        $message->mergeFromString($body);

        return $message->getPipeline();
    }

    /**
     * @return array<string, string>
     */
    private static function headers(Payload $payload): array
    {
        return \json_decode($payload->header, true, flags: \JSON_THROW_ON_ERROR);
    }

    private static function status(string $encoded): Status
    {
        $status = new Status();
        $status->mergeFromString((string) \base64_decode($encoded, true));

        return $status;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function serveFailing(\Throwable $failure, array $options): void
    {
        $server = new Server(new RecordingOctaneWorker(), $options);
        $server->registerService(
            EchoServiceInterface::class,
            new ScriptedEchoService(static fn(): never => throw $failure),
        );

        $server->serve($this->relay(['ping']));
    }

    /**
     * Calls `Echo` once for every pipeline name and then stops the worker.
     *
     * @param non-empty-list<string> $pipelines
     * @param array<string, list<string>> $context
     */
    private function relay(array $pipelines, array $context = []): WorkerInterface
    {
        $header = \json_encode(
            ['service' => EchoServiceInterface::NAME, 'method' => 'Echo', 'context' => $context],
            \JSON_THROW_ON_ERROR,
        );
        $payloads = \array_map(
            static fn(string $name): Payload => new Payload((new Stat(['pipeline' => $name]))->serializeToString(), $header),
            $pipelines,
        );

        $relay = \Mockery::mock(WorkerInterface::class);
        $relay->shouldReceive('waitPayload')->andReturn(...[...$payloads, null]);
        $relay->shouldReceive('respond')->andReturnUsing(function (Payload $payload): void {
            $this->responses[] = $payload;
        });
        $relay->shouldReceive('error')->andReturnUsing(function (string $error): void {
            $this->errors[] = $error;
        });

        return $relay;
    }
}
