<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Fixture;

use Spiral\RoadRunnerLaravel\WorkerInterface;
use Spiral\RoadRunnerLaravel\WorkerOptionsInterface;

/**
 * Records the options it is started with. The worker factory creates the instance, hence the static log.
 */
final class RecordingWorker implements WorkerInterface
{
    /** @var list<WorkerOptionsInterface> */
    public static array $started = [];

    /** @var array<mixed> */
    public readonly array $arguments;

    public function __construct(mixed ...$arguments)
    {
        $this->arguments = $arguments;
    }

    #[\Override]
    public function start(WorkerOptionsInterface $options): void
    {
        self::$started[] = $options;
    }
}
