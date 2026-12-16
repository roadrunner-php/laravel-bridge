<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Fixture;

use Spiral\Goridge\Frame;
use Spiral\Goridge\RPC\AbstractRPC;
use Symfony\Component\VarDumper\Dumper\AbstractDumper;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Symfony\Component\VarDumper\Dumper\HtmlDumper;

/**
 * The RoadRunner side of a relay, played from a file: frames are written before the code under test runs, and
 * everything it sends back is read afterwards.
 *
 * The addresses of both the worker relay and RPC point here.
 */
final class RecordedRelay
{
    /**
     * Goridge splits the address by colons, which rules out Windows absolute paths. The files are addressed
     * relative to the working directory instead.
     */
    public const DSN = 'pipes://filter/resource=in.bin:filter/resource=out.bin';

    private const VARIABLES = ['RR_RELAY', 'RR_RPC'];

    /** @var array<int, string> Directories of the closed relays that are still to be removed. */
    private static array $directories = [];

    private readonly string $directory;
    private readonly string $workingDirectory;
    private readonly int $outputLevel;

    /** @var array<string, mixed> */
    private readonly array $environment;

    /** @var array<class-string, mixed> */
    private readonly array $dumpers;

    private int $replies = 0;

    public function __construct()
    {
        $this->directory = \sys_get_temp_dir() . '/roadrunner-laravel-bridge-relay-' . \bin2hex(\random_bytes(8));
        $this->workingDirectory = (string) \getcwd();
        $this->outputLevel = \ob_get_level();
        $this->environment = \array_intersect_key($_SERVER, \array_flip(self::VARIABLES));
        $this->dumpers = [
            AbstractDumper::class => AbstractDumper::$defaultOutput,
            CliDumper::class => CliDumper::$defaultOutput,
            HtmlDumper::class => HtmlDumper::$defaultOutput,
        ];

        \mkdir($this->directory);
        \chdir($this->directory);
        \file_put_contents('in.bin', '');
        \file_put_contents('out.bin', '');

        foreach (self::VARIABLES as $variable) {
            $_SERVER[$variable] = self::DSN;
        }
    }

    /**
     * Queues a worker payload.
     */
    public function push(string $header, string $body = ''): self
    {
        return $this->write(new Frame($header . $body, [\strlen($header)]));
    }

    /**
     * Queues the command that ends a worker loop.
     */
    public function stop(): self
    {
        return $this->write(new Frame('{"stop":true}', [], Frame::CONTROL));
    }

    /**
     * Queues a response to the next RPC call.
     */
    public function reply(string $body): self
    {
        $sequence = (new \ReflectionProperty(AbstractRPC::class, 'seq'))->getValue();
        \assert(\is_int($sequence));

        return $this->write(new Frame($body, [$sequence + $this->replies++, 0]));
    }

    /**
     * @return list<Frame>
     */
    public function sent(): array
    {
        $bytes = (string) \file_get_contents($this->directory . '/out.bin');
        $frames = [];

        while ($bytes !== '') {
            $header = Frame::readHeader($bytes);
            $length = $header[1] * 4 + $header[2];
            $frames[] = Frame::initFrame($header, \substr($bytes, 12, $length));
            $bytes = \substr($bytes, 12 + $length);
        }

        return $frames;
    }

    /**
     * The RPC calls sent so far.
     *
     * @return list<array{string, string}> Method names and encoded payloads.
     */
    public function calls(): array
    {
        return \array_map(
            static fn(Frame $frame): array => [
                \substr((string) $frame->payload, 0, $frame->options[1]),
                \substr((string) $frame->payload, $frame->options[1]),
            ],
            $this->sent(),
        );
    }

    /**
     * Also reverts what creating a RoadRunner worker does to the process: it buffers the output and redirects the
     * Symfony dumpers.
     */
    public function close(): void
    {
        while (\ob_get_level() > $this->outputLevel) {
            \ob_end_clean();
        }

        foreach ($this->dumpers as $dumper => $output) {
            $dumper::$defaultOutput = $output;
        }

        foreach (self::VARIABLES as $variable) {
            unset($_SERVER[$variable]);
        }
        $_SERVER += $this->environment;

        \chdir($this->workingDirectory);

        \gc_collect_cycles();
        \unlink($this->directory . '/in.bin');
        \unlink($this->directory . '/out.bin');

        // Windows keeps a deleted file in its directory until the last handle is closed, and the trace of
        // an exception can hold the streams for longer than the test runs. The next relay tries again then.
        self::$directories[] = $this->directory;
        self::$directories = \array_filter(
            self::$directories,
            static fn(string $directory): bool => !@\rmdir($directory),
        );
    }

    private function write(Frame $frame): self
    {
        \file_put_contents('in.bin', Frame::packFrame($frame), \FILE_APPEND);

        return $this;
    }
}
