<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Grpc\Fixture;

use RoadRunner\Jobs\DTO\V1\Stat;
use Spiral\RoadRunner\GRPC\ContextInterface;

/**
 * An echo service whose behaviour is given by the test.
 */
final class ScriptedEchoService implements EchoServiceInterface
{
    /**
     * @param \Closure(ContextInterface, Stat): Stat $onEcho
     */
    public function __construct(
        private readonly \Closure $onEcho,
    ) {}

    public function Echo(ContextInterface $ctx, Stat $in): Stat
    {
        return ($this->onEcho)($ctx, $in);
    }

    public function Plain(ContextInterface $ctx, Stat $in): Stat
    {
        return $in;
    }
}
