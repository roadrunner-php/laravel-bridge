<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Spiral\Attributes\AttributeReader;
use Spiral\Attributes\ReaderInterface;
use Spiral\Core\FactoryInterface;
use Spiral\Grpc\Client\Config\GrpcClientConfig;
use Spiral\Grpc\Client\Config\TlsConfig;
use Spiral\Grpc\Client\ServiceClientProvider;
use Spiral\RoadRunnerLaravel\ServiceProvider;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\EchoServiceInterface;
use Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture\RecordingInterceptor;
use Testo\Assert;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class ServiceProviderTest
{
    private FrameworkState $state;

    public function test_package_config_is_merged_under_the_project_config(): void
    {
        $app = self::application(['cache' => ['storage' => 'custom']]);

        Assert::same($app->make('config')->get('roadrunner.cache.storage'), 'custom');
        Assert::array($app->make('config')->get('roadrunner.workers'))->hasKeys('http', 'jobs', 'grpc', 'temporal');
    }

    public function test_package_config_can_be_published(): void
    {
        $app = self::application();

        $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'config');

        Assert::same($paths, [\realpath(ServiceProvider::getConfigPath()) => $app->configPath('roadrunner.php')]);
    }

    public function test_attribute_reader_is_shared(): void
    {
        $app = self::application();

        Assert::instanceOf($app->make(ReaderInterface::class), AttributeReader::class);
        Assert::same($app->make(ReaderInterface::class), $app->make(ReaderInterface::class));
    }

    public function test_factory_creates_objects_through_the_application(): void
    {
        $app = self::application();
        $app->bind('interceptor', RecordingInterceptor::class);

        $object = $app->make(FactoryInterface::class)->make('interceptor', ['name' => 'from factory']);

        Assert::equals($object, new RecordingInterceptor('from factory'));
    }

    public function test_grpc_client_has_no_services_by_default(): void
    {
        $config = self::clientConfig(self::application());

        Assert::same($config->services, []);
        Assert::same($config->interceptors, []);
    }

    public function test_grpc_client_services_are_built_from_the_config(): void
    {
        $common = new RecordingInterceptor('common');
        $app = self::application(['grpc' => ['clients' => [
            'interceptors' => [$common],
            'services' => [
                ['connection' => 'plain:9002', 'interfaces' => [EchoServiceInterface::class]],
                [
                    'connection' => 'secure:9002',
                    'interfaces' => [],
                    'interceptors' => [RecordingInterceptor::class],
                    'tls' => [
                        'rootCerts' => '/ca.pem',
                        'privateKey' => '/client.key',
                        'certChain' => '/client.crt',
                        'serverName' => 'my.grpc.server',
                    ],
                ],
            ],
        ]]]);

        $config = self::clientConfig($app);

        Assert::same($config->interceptors, [$common]);
        Assert::count($config->services, 2);
        [$plain, $secure] = $config->services;
        Assert::same($plain->interfaces, [EchoServiceInterface::class]);
        Assert::same($plain->interceptors, []);
        Assert::same($plain->connections[0]->address, 'plain:9002');
        Assert::null($plain->connections[0]->tls);
        Assert::same($secure->interceptors, [RecordingInterceptor::class]);
        Assert::same($secure->connections[0]->address, 'secure:9002');
        Assert::equals(
            $secure->connections[0]->tls,
            new TlsConfig('/ca.pem', '/client.key', '/client.crt', 'my.grpc.server'),
        );
        Assert::same($app->make(ServiceClientProvider::class)->getClientInterfaces(), [EchoServiceInterface::class]);
    }

    public function test_empty_and_missing_tls_options_become_null(): void
    {
        $app = self::application(['grpc' => ['clients' => ['services' => [[
            'connection' => 'secure:9002',
            'interfaces' => [],
            'tls' => ['rootCerts' => '', 'privateKey' => false],
        ]]]]]);

        $tls = self::clientConfig($app)->services[0]->connections[0]->tls;

        Assert::instanceOf($tls, TlsConfig::class);
        Assert::same(\array_values((array) $tls), [null, null, null, null]);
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

    /**
     * @param array<string, mixed> $config
     */
    private static function application(array $config = []): Application
    {
        $app = new Application(\sys_get_temp_dir());
        $app->instance('config', new Repository(['roadrunner' => $config]));
        $app->register(ServiceProvider::class);

        return $app;
    }

    /**
     * The client exposes its configuration only by opening connections, which takes the gRPC extension.
     */
    private static function clientConfig(Application $app): GrpcClientConfig
    {
        $config = (new \ReflectionProperty(ServiceClientProvider::class, 'config'))
            ->getValue($app->make(ServiceClientProvider::class));
        \assert($config instanceof GrpcClientConfig);

        return $config;
    }
}
