<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Filesystem\Filesystem;
use Psr\Http\Message\ResponseInterface;
use Testo\Core\Exception\SkipTest;

/**
 * A RoadRunner process serving a private copy of the fixture application.
 */
final class Server
{
    private const START_TIMEOUT = 60.0;

    private readonly Client $http;

    private function __construct(
        private readonly Daemon $daemon,
        private readonly string $appPath,
        private readonly string $statusAddress,
        public readonly string $grpcAddress,
        string $httpAddress,
    ) {
        $this->http = new Client(['base_uri' => "http://$httpAddress", 'http_errors' => false, 'timeout' => 10, 'proxy' => '']);
    }

    /**
     * Starts the server and waits until every plugin is ready.
     *
     * @param string $config RoadRunner config in the fixture application.
     * @param list<string> $plugins Plugins of that config with workers.
     * @param array<string, string> $env
     *
     * @throws SkipTest Without the binary, unless it runs in CI.
     */
    public static function start(
        string $config = '.rr.yaml',
        array $plugins = ['http', 'jobs', 'grpc'],
        array $env = [],
    ): self {
        $files = new Filesystem();

        $appPath = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'laravel-bridge-acceptance-' . \bin2hex(\random_bytes(6));
        $files->copyDirectory(__DIR__ . '/Fixture/app', $appPath);
        $files->ensureDirectoryExists("$appPath/bootstrap/cache");
        $files->ensureDirectoryExists("$appPath/storage/logs");

        [$http, $rpc, $grpc, $status] = Daemon::freeAddresses(4);

        try {
            $daemon = Daemon::start('rr', ['serve', '-c', $config], $appPath, $env + [
                'ACCEPTANCE_PHP' => \PHP_BINARY,
                'ACCEPTANCE_WORKER' => \realpath(__DIR__ . '/../../bin/rr-worker'),
                'ACCEPTANCE_APP' => $appPath,
                'ACCEPTANCE_HTTP' => $http,
                'ACCEPTANCE_RPC' => $rpc,
                'ACCEPTANCE_GRPC' => $grpc,
                'ACCEPTANCE_STATUS' => $status,
                'XDEBUG_MODE' => 'off',
            ]);
        } catch (\Throwable $e) {
            $files->deleteDirectory($appPath);

            throw $e;
        }

        $server = new self($daemon, $appPath, $status, $grpc, $http);

        try {
            $server->waitFor(static fn(): bool => $server->isReady($plugins), 'RoadRunner to become ready', self::START_TIMEOUT);
        } catch (\Throwable $e) {
            $server->stop();

            throw $e;
        }

        return $server;
    }

    /**
     * Stops this process tree and removes the application copy.
     */
    public function stop(): void
    {
        $this->daemon->stop();
        (new Filesystem())->deleteDirectory($this->appPath);
    }

    /**
     * @param array<string, mixed> $json
     */
    public function request(string $method, string $uri, array $json = []): ResponseInterface
    {
        return $this->http->request($method, $uri, $json === [] ? [] : ['json' => $json]);
    }

    /**
     * @param array<string, mixed> $json
     *
     * @return array<string, mixed>
     */
    public function json(string $method, string $uri, array $json = []): array
    {
        $response = $this->request($method, $uri, $json);
        $body = (string) $response->getBody();
        $response->getStatusCode() === 200 or throw new \RuntimeException(
            "$method $uri answered {$response->getStatusCode()}: $body\n{$this->file('storage/logs/laravel.log')}\n{$this->daemon->output()}",
        );

        return \json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * Content of a file the application writes, an empty string while it does not exist.
     */
    public function file(string $path): string
    {
        $path = "$this->appPath/$path";

        return \is_file($path) ? (string) \file_get_contents($path) : '';
    }

    /**
     * Polls the condition until it holds.
     *
     * @param \Closure(): bool $condition
     */
    public function waitFor(\Closure $condition, string $what, float $timeout = 20.0): void
    {
        $this->daemon->waitFor($condition, $what, $timeout);
    }

    /**
     * @param list<string> $plugins
     */
    private function isReady(array $plugins): bool
    {
        try {
            return $this->http
                ->get("http://$this->statusAddress/ready?plugin=" . \implode('&plugin=', $plugins))
                ->getStatusCode() === 200;
        } catch (GuzzleException) {
            return false;
        }
    }
}
