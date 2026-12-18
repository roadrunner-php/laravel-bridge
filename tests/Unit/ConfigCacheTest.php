<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Spiral\RoadRunnerLaravel\ServiceProvider;
use Spiral\RoadRunnerLaravel\Temporal\Config\TemporalConfig;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\ProjectDirectory;
use Testo\Assert;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * Runs the real `artisan config:cache`, which fails on a value that `var_export()` cannot restore.
 */
#[Test]
final class ConfigCacheTest
{
    /**
     * Variables of the developer the tests must not see: the package config reads the first ones, and a cache path
     * outside the project would let the command overwrite the cache of a real application.
     */
    private const ISOLATED_ENV = [
        'TEMPORAL_ADDRESS',
        'TEMPORAL_NAMESPACE',
        'TEMPORAL_TASK_QUEUE',
        'APP_CONFIG_CACHE',
        'APP_SERVICES_CACHE',
        'APP_PACKAGES_CACHE',
        'APP_EVENTS_CACHE',
        'APP_ROUTES_CACHE',
    ];

    private FrameworkState $state;
    private ProjectDirectory $project;

    /** @var array<string, array{string|false, mixed, mixed}> Values from getenv(), $_ENV and $_SERVER. */
    private array $environment = [];

    public static function createApplication(string $basePath): Application
    {
        return Application::configure($basePath)
            ->withProviders([ServiceProvider::class])
            ->withExceptions()
            ->create();
    }

    public function test_package_config_is_cached_and_raises_no_deprecation(): void
    {
        $temporal = $this->cacheConfig()['temporal'];

        $deprecations = [];
        \set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);
        try {
            $config = new TemporalConfig($temporal);
        } finally {
            \restore_error_handler();
        }

        Assert::same($deprecations, []);
        Assert::same($config->getAddress(), '127.0.0.1:7233');
        Assert::same($config->getTemporalNamespace(), 'default');
    }

    public function test_temporal_clients_of_the_project_are_cached(): void
    {
        $this->project->configure(['temporal' => ['clients' => ['default' => [
            'address' => 'temporal:7233',
            'tls' => ['certChain' => '/client.crt'],
            'authToken' => 'secret',
        ]]]]);

        $connection = (new TemporalConfig($this->cacheConfig()['temporal']))->getClientConfig('default')->connection;

        Assert::same($connection->address, 'temporal:7233');
        Assert::same($connection->tls?->certChain, '/client.crt');
        Assert::same($connection->authToken, 'secret');
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->state = FrameworkState::capture();
        $this->project = new ProjectDirectory();

        // Laravel reads the environment through getenv(), $_ENV and $_SERVER.
        foreach (self::ISOLATED_ENV as $name) {
            $this->environment[$name] = [\getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            \putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }

    #[AfterTest]
    public function tearDown(): void
    {
        // Every isolated variable is unset now, so only the ones that had a value are put back.
        foreach ($this->environment as $name => [$env, $envArray, $server]) {
            $env === false or \putenv("$name=$env");
            $envArray === null or $_ENV[$name] = $envArray;
            $server === null or $_SERVER[$name] = $server;
        }
        $this->environment = [];

        $this->state->restore();
        $this->project->remove();
    }

    /**
     * @return array<string, mixed> The `roadrunner` section of the cached config.
     */
    private function cacheConfig(): array
    {
        $path = $this->project->path;
        \mkdir("$path/bootstrap/cache", recursive: true);
        // The command boots a second application from this file.
        \file_put_contents("$path/bootstrap/app.php", \sprintf('<?php return %s::createApplication(%s);', self::class, \var_export($path, true)));

        $app = self::createApplication($path);
        $app->make(Kernel::class)->call('config:cache');

        return (require $app->getCachedConfigPath())['roadrunner'];
    }
}
