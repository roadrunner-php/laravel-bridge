<?php

declare(strict_types=1);

use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\EchoInterface;
use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\EchoService;

return [
    'grpc' => [
        'services' => [
            EchoInterface::class => EchoService::class,
        ],
    ],
];
