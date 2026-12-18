<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Symfony\Component\Process\Process;
use Testo\Core\Exception\SkipTest;

/**
 * The development server of the Temporal CLI. It keeps everything in memory.
 */
final class TemporalServer
{
    /** Not `default`, so a client that ignores the configured namespace does not find the workflow worker. */
    public const NAMESPACE = 'acceptance';

    private function __construct(
        private readonly Daemon $daemon,
        public readonly string $address,
    ) {}

    /**
     * @throws SkipTest Without the binary, unless it runs in CI.
     */
    public static function start(): self
    {
        [$address] = Daemon::freeAddresses(1);
        [$ip, $port] = \explode(':', $address);

        $server = new self(Daemon::start('temporal', [
            'server', 'start-dev',
            '--headless',
            '--ip', $ip,
            '--port', $port,
            '--namespace', self::NAMESPACE,
            '--log-level', 'error',
        ], \sys_get_temp_dir()), $address);

        try {
            $server->daemon->waitFor($server->hasNamespace(...), 'the Temporal server to become ready', 60.0);
        } catch (\Throwable $e) {
            $server->stop();

            throw $e;
        }

        return $server;
    }

    public function stop(): void
    {
        $this->daemon->stop();
    }

    private function hasNamespace(): bool
    {
        $describe = new Process([
            (string) Daemon::binary('temporal'), 'operator', 'namespace', 'describe',
            '--namespace', self::NAMESPACE,
            '--address', $this->address,
            // A profile of the developer could turn TLS on, which the dev server does not speak.
            '--disable-config-file',
            '--disable-config-env',
        ], env: Daemon::environment());

        return $describe->run() === 0;
    }
}
