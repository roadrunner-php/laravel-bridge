<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Symfony\Component\Process\Process;
use Testo\Core\Exception\SkipTest;

/**
 * A server a test runs in the background, started from a binary in the project root.
 */
final class Daemon
{
    private const ROOT = __DIR__ . '/../..';

    /** Variables the binaries, PHP and the temporary directory lookup need; everything else is dropped. */
    private const INHERITED_ENV = ['PATH', 'SYSTEMROOT', 'SYSTEMDRIVE', 'TEMP', 'TMP', 'TMPDIR', 'HOME', 'PHPRC', 'PHP_INI_SCAN_DIR'];

    private function __construct(
        private readonly Process $process,
        private readonly string $name,
    ) {}

    /**
     * Path of a binary in the project root, null when it is not downloaded.
     */
    public static function binary(string $name): ?string
    {
        return \realpath(self::ROOT . "/$name" . (\PHP_OS_FAMILY === 'Windows' ? '.exe' : '')) ?: null;
    }

    public static function missingBinary(string $name): string
    {
        return "The `$name` binary is missing, run `composer get:$name` to download it.";
    }

    /**
     * Skips the test that needs something this machine lacks. In CI it is a failure: there the suite must run in full.
     */
    public static function unavailable(string $reason): \Throwable
    {
        return \filter_var(\getenv('CI'), \FILTER_VALIDATE_BOOLEAN) ? new \RuntimeException($reason) : new SkipTest($reason);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $env
     *
     * @throws SkipTest Without the binary, unless it runs in CI.
     */
    public static function start(string $name, array $arguments, string $directory, array $env = []): self
    {
        $binary = self::binary($name) ?? throw self::unavailable(self::missingBinary($name));

        $process = new Process([$binary, ...$arguments], $directory, $env + self::environment(), timeout: null);
        $process->start();

        return new self($process, $name);
    }

    /**
     * Environment of a child process: only the variables it needs, so the settings of the developer stay out.
     *
     * @return array<string, string|false> A variable set to false is removed.
     */
    public static function environment(): array
    {
        $inherited = \array_fill_keys(\array_map('strval', \array_keys(\getenv() + $_ENV + $_SERVER)), false);
        foreach (\getenv() as $variable => $value) {
            \in_array(\strtoupper((string) $variable), self::INHERITED_ENV, true) and $inherited[$variable] = $value;
        }

        return $inherited;
    }

    /**
     * @return list<string>
     */
    public static function freeAddresses(int $count): array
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

    /**
     * Polls the condition until it holds.
     *
     * @param \Closure(): bool $condition
     */
    public function waitFor(\Closure $condition, string $what, float $timeout): void
    {
        $deadline = \microtime(true) + $timeout;

        while (!$condition()) {
            $this->process->isRunning() or throw new \RuntimeException("`$this->name` exited while waiting for $what.\n{$this->output()}");
            \microtime(true) < $deadline or throw new \RuntimeException("Timed out waiting for $what.\n{$this->output()}");
            \usleep(50_000);
        }
    }

    /**
     * Stops this process tree.
     */
    public function stop(): void
    {
        $this->process->stop(10);
    }

    /**
     * The end of the log: what matters for a failed check is at the bottom.
     */
    public function output(): string
    {
        return \substr($this->process->getOutput() . $this->process->getErrorOutput(), -8_000);
    }
}
