<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture;

use Google\Protobuf\StringValue;
use Spiral\RoadRunner\GRPC\ContextInterface;

final class EchoService implements EchoInterface
{
    #[\Override]
    public function Say(ContextInterface $ctx, StringValue $in): StringValue
    {
        return new StringValue(['value' => "Hello, {$in->getValue()}"]);
    }
}
