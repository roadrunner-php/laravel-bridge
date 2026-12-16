<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Temporal;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Spiral\RoadRunnerLaravel\ServiceProvider;
use Spiral\RoadRunnerLaravel\Temporal\Config\ClientConfig;
use Spiral\RoadRunnerLaravel\Temporal\Config\ConnectionConfig;
use Spiral\RoadRunnerLaravel\Temporal\Config\TemporalConfig;
use Spiral\RoadRunnerLaravel\Temporal\Config\TlsConfig;
use Spiral\RoadRunnerLaravel\Temporal\Declaration\DeclarationDto;
use Spiral\RoadRunnerLaravel\Temporal\DeclarationRegistryInterface;
use Spiral\RoadRunnerLaravel\Temporal\TemporalServiceProvider;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Temporal\Fixture\GreetingWorkflow;
use Spiral\RoadRunnerLaravel\Tests\Unit\Temporal\Fixture\PaymentActivity;
use Temporal\Client\ClientOptions;
use Temporal\Client\GRPC\Context;
use Temporal\Client\GRPC\ContextInterface;
use Temporal\Client\GRPC\ServiceClient;
use Temporal\Client\GRPC\ServiceClientInterface;
use Temporal\Client\ScheduleClientInterface;
use Temporal\Client\WorkflowClientInterface;
use Temporal\DataConverter\EncodedValues;
use Temporal\Interceptor\ActivityInbound\ActivityInput;
use Temporal\Interceptor\ActivityInboundInterceptor;
use Temporal\Interceptor\Header;
use Temporal\Interceptor\PipelineProvider;
use Temporal\Worker\ServiceCredentials;
use Testo\Assert;
use Testo\Core\Exception\SkipTest;
use Testo\Data\DataProvider;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class TemporalServiceProviderTest
{
    private FrameworkState $state;

    /**
     * @return iterable<string, array{string|\Stringable|null, string}>
     */
    public static function authTokens(): iterable
    {
        yield 'no token' => [null, ''];
        yield 'string' => ['secret', 'secret'];
        yield 'stringable' => [
            new class implements \Stringable {
                public function __toString(): string
                {
                    return 'dynamic';
                }
            },
            'dynamic',
        ];
    }

    public function test_configured_declarations_are_registered(): void
    {
        $app = self::application(['declarations' => [GreetingWorkflow::class, PaymentActivity::class]]);

        $declarations = $app->make(DeclarationRegistryInterface::class)->getDeclarationList();

        Assert::same(
            \array_map(static fn(DeclarationDto $dto): string => $dto->class->getName(), [...$declarations]),
            [GreetingWorkflow::class, PaymentActivity::class],
        );
    }

    public function test_config_that_is_not_an_array_is_rejected(): never
    {
        $app = self::application('temporal:7233');

        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('The `roadrunner.temporal` option must be an array.');

        $app->make(TemporalConfig::class);
    }

    #[DataProvider('authTokens')]
    public function test_worker_credentials_carry_the_token_of_the_default_client(
        string|\Stringable|null $token,
        string $apiKey,
    ): void {
        $app = self::application(self::client(new ConnectionConfig('temporal:7233', authToken: $token)));

        Assert::same($app->make(ServiceCredentials::class)->apiKey, $apiKey);
    }

    /**
     * @param class-string $client
     */
    #[DataSet([WorkflowClientInterface::class], 'workflow client')]
    #[DataSet([ScheduleClientInterface::class], 'schedule client')]
    public function test_client_uses_the_configured_namespace(string $client): void
    {
        $metadata = null;
        $service = \Mockery::mock(ServiceClientInterface::class);
        $service->shouldReceive('getContext')->andReturn(Context::default());
        $service->shouldReceive('withContext')->andReturnUsing(
            static function (ContextInterface $context) use (&$metadata, $service): ServiceClientInterface {
                $metadata = $context->getMetadata();

                return $service;
            },
        );
        $app = self::application(self::client(
            new ConnectionConfig('temporal:7233'),
            (new ClientOptions())->withNamespace('billing'),
        ));
        $app->instance(ServiceClientInterface::class, $service);

        Assert::instanceOf($app->make($client), $client);
        Assert::same($metadata['Temporal-Namespace'] ?? null, ['billing']);
    }

    public function test_interceptors_are_resolved_in_the_configured_order(): void
    {
        $outer = self::interceptor(static fn(ActivityInput $input, callable $next): string => 'outer(' . $next($input) . ')');
        $inner = self::interceptor(static fn(): string => 'inner');
        $app = self::application(['interceptors' => ['outer.interceptor', $inner]]);
        $app->instance('outer.interceptor', $outer);

        $result = $app->make(PipelineProvider::class)
            ->getPipeline(ActivityInboundInterceptor::class)
            ->with(static fn(): string => 'activity', 'handleActivityInbound')(
                new ActivityInput(EncodedValues::empty(), Header::empty()),
            );

        Assert::same($result, 'outer(inner)');
    }

    #[DataSet([null, null], 'insecure')]
    #[DataSet([new TlsConfig(serverName: 'temporal.local'), null], 'tls')]
    #[DataSet([null, 'secret'], 'token')]
    public function test_service_client_connects_to_the_default_client_address(?TlsConfig $tls, ?string $token): void
    {
        \extension_loaded('grpc') or throw new SkipTest('Requires the gRPC extension.');
        $context = Context::default()->withTimeout(4.5);
        $app = self::application(self::client(new ConnectionConfig('127.0.0.1:7233', $tls, $token), context: $context));

        $client = $app->make(ServiceClientInterface::class);

        Assert::instanceOf($client, ServiceClient::class);
        Assert::same($client->getContext(), $context);
        $stub = (new \ReflectionProperty($client->getConnection(), 'client'))->getValue($client->getConnection());
        Assert::string($stub->getTarget())->contains('127.0.0.1:7233');
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->state = FrameworkState::capture();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->state->restore();
    }

    private static function application(mixed $config): Application
    {
        $app = new Application(\sys_get_temp_dir());
        $app->instance('config', new Repository(['roadrunner' => ['temporal' => $config]]));
        $app->register(ServiceProvider::class);
        $app->register(TemporalServiceProvider::class);

        return $app;
    }

    /**
     * @return array<string, mixed>
     */
    private static function client(
        ConnectionConfig $connection,
        ClientOptions $options = new ClientOptions(),
        ?ContextInterface $context = null,
    ): array {
        return [
            'client' => 'main',
            'clients' => [
                'main' => new ClientConfig($connection, $options, $context),
                'default' => new ClientConfig(new ConnectionConfig('unused:7233', authToken: 'unused')),
            ],
        ];
    }

    private static function interceptor(\Closure $handler): ActivityInboundInterceptor
    {
        return new class($handler) implements ActivityInboundInterceptor {
            public function __construct(private readonly \Closure $handler) {}

            public function handleActivityInbound(ActivityInput $input, callable $next): mixed
            {
                return ($this->handler)($input, $next);
            }
        };
    }
}
