<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture;

use Google\Protobuf\StringValue;
use Spiral\RoadRunner\GRPC\ContextInterface;
use Spiral\RoadRunner\GRPC\ServiceInterface;

/**
 * `StringValue` has the wire format of the `Text` message in `echo.proto`, so no generated classes are needed.
 */
interface EchoInterface extends ServiceInterface
{
    public const NAME = 'acceptance.Echo';

    public function Say(ContextInterface $ctx, StringValue $in): StringValue;
}
