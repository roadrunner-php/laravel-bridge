<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Temporal\Config;

use Spiral\RoadRunnerLaravel\Temporal\Config\ClientConfig;
use Spiral\RoadRunnerLaravel\Temporal\Config\ConnectionConfig;
use Spiral\RoadRunnerLaravel\Temporal\Config\TemporalConfig;
use Spiral\RoadRunnerLaravel\Temporal\Config\TlsConfig;
use Spiral\RoadRunnerLaravel\Temporal\Interceptor\HandleActivityInterceptor;
use Temporal\Client\ClientOptions;
use Temporal\Exception\ExceptionInterceptorInterface;
use Temporal\Worker\WorkerFactoryInterface;
use Temporal\Worker\WorkerOptions;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Test;

#[Test]
final class TemporalConfigTest
{
    public function test_defaults(): void
    {
        $config = new TemporalConfig();

        Assert::same($config->getDefaultClient(), 'default');
        Assert::same($config->getDefaultWorker(), WorkerFactoryInterface::DEFAULT_TASK_QUEUE);
        Assert::same($config->getWorkers(), []);
        Assert::same($config->getDeclarations(), []);
        Assert::same($config->getInterceptors(), [HandleActivityInterceptor::class]);
        Assert::same($config->getTemporalNamespace(), 'default');
        Assert::same($config->getClientOptions()->namespace, 'default');
    }

    public function test_client_config_is_resolved_by_name(): void
    {
        $client = new ClientConfig(
            new ConnectionConfig('temporal:7233'),
            (new ClientOptions())->withNamespace('billing'),
        );

        $config = new TemporalConfig([
            'client' => 'main',
            'clients' => ['main' => $client],
        ]);

        Assert::same($config->getDefaultClient(), 'main');
        Assert::same($config->getClientConfig('main'), $client);
        Assert::same($config->getAddress(), 'temporal:7233');
        Assert::same($config->getTemporalNamespace(), 'billing');
        Assert::same($config->getClientOptions(), $client->options);
    }

    public function test_client_is_built_from_an_array(): void
    {
        $config = new TemporalConfig([
            'client' => 'main',
            'clients' => ['main' => [
                'address' => 'temporal:7233',
                'namespace' => 'billing',
                'tls' => [
                    'rootCerts' => '/ca.pem',
                    'privateKey' => '/client.key',
                    'certChain' => '/client.crt',
                    'serverName' => 'temporal.local',
                ],
                'authToken' => 'secret',
            ]],
        ]);

        $client = $config->getClientConfig('main');

        Assert::equals($client->connection, new ConnectionConfig(
            'temporal:7233',
            new TlsConfig('/ca.pem', '/client.key', '/client.crt', 'temporal.local'),
            'secret',
        ));
        Assert::same($client->options->namespace, 'billing');
        Assert::same($config->getAddress(), 'temporal:7233');
        Assert::same($config->getTemporalNamespace(), 'billing');
        Assert::same($config->getClientOptions()->namespace, 'billing');
    }

    public function test_array_client_needs_only_the_address(): void
    {
        $client = self::arrayClient(['address' => 'temporal:7233']);

        Assert::null($client->connection->tls);
        Assert::null($client->connection->authToken);
        Assert::same($client->options->namespace, 'default');
    }

    public function test_empty_optional_values_of_an_array_client_mean_not_set(): void
    {
        $client = self::arrayClient([
            'address' => 'temporal:7233',
            'namespace' => '',
            'tls' => ['rootCerts' => '', 'privateKey' => null],
            'authToken' => '',
        ]);

        Assert::same($client->options->namespace, 'default');
        Assert::equals($client->connection->tls, new TlsConfig());
        Assert::null($client->connection->authToken);
    }

    public function test_empty_tls_array_makes_the_connection_secure(): void
    {
        Assert::true(self::arrayClient(['address' => 'temporal:7233', 'tls' => []])->connection->isSecure());
    }

    public function test_stringable_token_of_an_array_client_stays_dynamic(): void
    {
        $token = new class implements \Stringable {
            public function __toString(): string
            {
                return 'dynamic';
            }
        };

        $client = self::arrayClient(['address' => 'temporal:7233', 'authToken' => $token]);

        Assert::same($client->connection->authToken, $token);
    }

    #[DataSet([[], '`clients.default.address`'], 'no address')]
    #[DataSet([['address' => ''], '`clients.default.address`'], 'empty address')]
    #[DataSet([['address' => 'a:1', 'namespace' => 5], '`clients.default.namespace`'], 'namespace of a wrong type')]
    #[DataSet([['address' => 'a:1', 'tls' => true], '`clients.default.tls` must be an array'], 'tls is not an array')]
    #[DataSet([['address' => 'a:1', 'tls' => ['rootCerts' => 5]], '`clients.default.tls.rootCerts`'], 'root certificates')]
    #[DataSet([['address' => 'a:1', 'tls' => ['privateKey' => 5]], '`clients.default.tls.privateKey`'], 'private key')]
    #[DataSet([['address' => 'a:1', 'tls' => ['certChain' => 5]], '`clients.default.tls.certChain`'], 'certificate chain')]
    #[DataSet([['address' => 'a:1', 'tls' => ['serverName' => 5]], '`clients.default.tls.serverName`'], 'server name')]
    #[DataSet([['address' => 'a:1', 'authToken' => false], '`clients.default.authToken`'], 'token of a wrong type')]
    public function test_invalid_array_client_is_rejected(array $client, string $message): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessageContaining($message);

        self::arrayClient($client);
    }

    public function test_unknown_client_config_throws(): never
    {
        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('Temporal client config `missing` is not defined.');

        (new TemporalConfig())->getClientConfig('missing');
    }

    public function test_legacy_address_creates_a_default_client_and_is_deprecated(): void
    {
        $deprecations = [];
        \set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = [$level, $message];
            return true;
        });

        try {
            $config = new TemporalConfig([
                'address' => 'legacy:7233',
                'temporalNamespace' => 'legacy-ns',
            ]);
        } finally {
            \restore_error_handler();
        }

        Assert::count($deprecations, 1);
        Assert::same($deprecations[0][0], \E_USER_DEPRECATED);
        Assert::same($config->getAddress(), 'legacy:7233');
        Assert::same($config->getTemporalNamespace(), 'legacy-ns');
        Assert::same($config->getClientConfig('default')->options->namespace, 'legacy-ns');
    }

    public function test_namespace_and_options_fall_back_to_legacy_keys_without_a_client(): void
    {
        $options = (new ClientOptions())->withNamespace('opts-ns');
        $config = new TemporalConfig([
            'temporalNamespace' => 'legacy-ns',
            'clientOptions' => $options,
        ]);

        Assert::same($config->getTemporalNamespace(), 'legacy-ns');
        Assert::same($config->getClientOptions(), $options);
    }

    public function test_legacy_address_keeps_client_options_and_other_clients(): void
    {
        $other = new ClientConfig(new ConnectionConfig('other:7233'));

        \set_error_handler(static fn(): bool => true, \E_USER_DEPRECATED);
        try {
            $config = new TemporalConfig([
                'address' => 'legacy:7233',
                'clientOptions' => (new ClientOptions())->withIdentity('worker-1'),
                'clients' => ['other' => $other],
            ]);
        } finally {
            \restore_error_handler();
        }

        Assert::same($config->getClientConfig('default')->options->identity, 'worker-1');
        Assert::same($config->getClientConfig('default')->options->namespace, 'default');
        Assert::same($config->getClientConfig('other'), $other);
    }

    public function test_legacy_client_options_must_be_client_options(): never
    {
        \set_error_handler(static fn(): bool => true, \E_USER_DEPRECATED);

        Expect::exception(\InvalidArgumentException::class)->withMessageContaining('`clientOptions`');

        try {
            new TemporalConfig(['address' => 'legacy:7233', 'clientOptions' => 'default']);
        } finally {
            \restore_error_handler();
        }
    }

    public function test_workers_are_normalized(): void
    {
        $options = WorkerOptions::new();
        $interceptor = \Mockery::mock(ExceptionInterceptorInterface::class);
        $config = new TemporalConfig([
            'workers' => [
                'plain' => $options,
                'full' => ['options' => $options, 'exception_interceptor' => $interceptor],
            ],
        ]);

        Assert::same($config->getWorkers(), [
            'plain' => $options,
            'full' => ['options' => $options, 'exception_interceptor' => $interceptor],
        ]);
    }

    #[DataSet([['queue' => 'options'], '`queue`'], 'worker is neither options nor an array')]
    #[DataSet([['queue' => ['options' => 'x']], 'Option `options`'], 'options of a wrong type')]
    #[DataSet([['queue' => ['exception_interceptor' => 5]], 'Option `exception_interceptor`'], 'interceptor of a wrong type')]
    #[DataSet([['queue' => ['exception_interceptor' => '']], 'Option `exception_interceptor`'], 'empty interceptor')]
    #[DataSet([[0 => WorkerOptions::class], '`workers`'], 'worker without a name')]
    public function test_invalid_workers_are_rejected(array $workers, string $message): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessageContaining($message);

        (new TemporalConfig(['workers' => $workers]))->getWorkers();
    }

    #[DataSet([''], 'empty')]
    #[DataSet([5], 'not a string')]
    public function test_invalid_default_client_is_rejected(mixed $client): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessageContaining('`client`');

        (new TemporalConfig(['client' => $client]))->getDefaultClient();
    }

    public function test_single_interceptor_is_accepted(): void
    {
        $config = new TemporalConfig(['interceptors' => 'App\\Interceptor']);

        Assert::same($config->getInterceptors(), ['App\\Interceptor', HandleActivityInterceptor::class]);
    }

    public function test_configured_interceptors_come_before_the_activity_interceptor(): void
    {
        $config = new TemporalConfig([
            'interceptors' => ['App\\FirstInterceptor'],
            'declarations' => ['App\\Workflow'],
            'workers' => ['queue' => ['exception_interceptor' => 'App\\Interceptor']],
        ]);

        Assert::same($config->getInterceptors(), ['App\\FirstInterceptor', HandleActivityInterceptor::class]);
        Assert::same($config->getDeclarations(), ['App\\Workflow']);
        Assert::same($config->getWorkers(), ['queue' => ['exception_interceptor' => 'App\\Interceptor']]);
    }

    public function test_listed_activity_interceptor_is_not_added_again(): void
    {
        $instance = new HandleActivityInterceptor();

        Assert::same(
            (new TemporalConfig(['interceptors' => [HandleActivityInterceptor::class, 'App\\Interceptor']]))->getInterceptors(),
            [HandleActivityInterceptor::class, 'App\\Interceptor'],
        );
        Assert::same(
            (new TemporalConfig(['interceptors' => ['App\\Interceptor', $instance]]))->getInterceptors(),
            ['App\\Interceptor', $instance],
        );
    }

    /**
     * @param array<string, mixed> $client
     */
    private static function arrayClient(array $client): ClientConfig
    {
        return (new TemporalConfig(['clients' => ['default' => $client]]))->getClientConfig('default');
    }
}
