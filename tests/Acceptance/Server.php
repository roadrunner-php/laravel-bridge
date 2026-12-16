<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Filesystem\Filesystem;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Process\Process;
use Testo\Core\Exception\SkipTest;

/**
 * A RoadRunner process serving a private copy of the fixture application.
 */
final class Server
{
    public const BINARY_MISSING = 'The RoadRunner binary is missing, run `composer get:rr` to download it.';
    private const ROOT = __DIR__ . '/../..';
    private const START_TIMEOUT = 60.0;

    /** Variables the binary, PHP and the temporary directory lookup need; everything else is dropped. */
    private const INHERITED_ENV = ['PATH', 'SYSTEMROOT', 'SYSTEMDRIVE', 'TEMP', 'TMP', 'TMPDIR', 'HOME', 'PHPRC', 'PHP_INI_SCAN_DIR'];

    private readonly Client $http;

    private function __construct(
        private readonly Process $process,
        private readonly string $appPath,
        private readonly string $statusAddress,
        public readonly string $grpcAddress,
        string $httpAddress,
    ) {
        $this->http = new Client(['base_uri' => "http://$httpAddress", 'http_errors' => false, 'timeout' => 10, 'proxy' => '']);
    }

    /**
     * Path of the RoadRunner binary in the project root, null when it is not downloaded.
     */
    public static function binary(): ?string
    {
        return \realpath(self::ROOT . '/rr' . (\PHP_OS_FAMILY === 'Windows' ? '.exe' : '')) ?: null;
    }

    /**
     * Starts the server and waits until every plugin is ready.
     *
     * @throws SkipTest Without the binary, unless it runs in CI.
     */
    public static function start(): self
    {
        $binary = self::binary() ?? throw (
            \filter_var(\getenv('CI'), \FILTER_VALIDATE_BOOLEAN)
                ? new \RuntimeException(self::BINARY_MISSING)
                : new SkipTest(self::BINARY_MISSING)
        );
        $files = new Filesystem();

        $appPath = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'laravel-bridge-acceptance-' . \bin2hex(\random_bytes(6));
        $files->copyDirectory(__DIR__ . '/Fixture/app', $appPath);
        $files->ensureDirectoryExists("$appPath/bootstrap/cache");
        $files->ensureDirectoryExists("$appPath/storage/logs");

        [$http, $rpc, $grpc, $status] = self::freeAddresses(4);

        $env = \array_fill_keys(\array_keys(\getenv() + $_ENV + $_SERVER), false);
        foreach (\getenv() as $name => $value) {
            \in_array(\strtoupper((string) $name), self::INHERITED_ENV, true) and $env[$name] = $value;
        }

        $process = new Process(
            [$binary, 'serve', '-c', '.rr.yaml'],
            $appPath,
            [
                'ACCEPTANCE_PHP' => \PHP_BINARY,
                'ACCEPTANCE_WORKER' => \realpath(self::ROOT . '/bin/rr-worker'),
                'ACCEPTANCE_APP' => $appPath,
                'ACCEPTANCE_HTTP' => $http,
                'ACCEPTANCE_RPC' => $rpc,
                'ACCEPTANCE_GRPC' => $grpc,
                'ACCEPTANCE_STATUS' => $status,
                'XDEBUG_MODE' => 'off',
            ] + $env,
            timeout: null,
        );

        $server = new self($process, $appPath, $status, $grpc, $http);

        try {
            $process->start();
            $server->waitFor($server->isReady(...), 'RoadRunner to become ready', self::START_TIMEOUT);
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
        $this->process->stop(10);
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
            "$method $uri answered {$response->getStatusCode()}: $body\n{$this->output()}",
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
        $deadline = \microtime(true) + $timeout;

        while (!$condition()) {
            $this->process->isRunning() or throw new \RuntimeException("RoadRunner exited while waiting for $what.\n{$this->output()}");
            \microtime(true) < $deadline or throw new \RuntimeException("Timed out waiting for $what.\n{$this->output()}");
            \usleep(50_000);
        }
    }

    /**
     * @return list<string>
     */
    private static function freeAddresses(int $count): array
    {
        $sockets = $addresses = [];
        // All sockets stay open until the last address is known, otherwise the system may return one port twice.
        for ($i = 0; $i < $count; ++$i) {
            $sockets[$i] = \stream_socket_server('tcp://127.0.0.1:0') ?: throw new \RuntimeException('No free port.');
            $addresses[] = (string) \stream_socket_get_name($sockets[$i], false);
        }
        \array_map(\fclose(...), $sockets);

        return $addresses;
    }

    private function isReady(): bool
    {
        try {
            return $this->http
                ->get("http://$this->statusAddress/ready?plugin=http&plugin=jobs&plugin=grpc")
                ->getStatusCode() === 200;
        } catch (GuzzleException) {
            return false;
        }
    }

    /**
     * The end of the server log: what matters for a failed check is at the bottom.
     */
    private function output(): string
    {
        return \substr($this->process->getOutput() . $this->process->getErrorOutput(), -8_000);
    }
}
