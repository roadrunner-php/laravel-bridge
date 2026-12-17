<?php

declare(strict_types=1);

use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\EchoInterface;
use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\EchoService;
use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\GreetingActivity;
use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\GreetingWorkflow;

return [
    'grpc' => [
        'services' => [
            EchoInterface::class => EchoService::class,
        ],
    ],
    'temporal' => [
        'clients' => [
            'default' => [
                'address' => \env('ACCEPTANCE_TEMPORAL', '127.0.0.1:7233'),
                'namespace' => \env('ACCEPTANCE_TEMPORAL_NAMESPACE', 'default'),
            ],
        ],
        'declarations' => [GreetingWorkflow::class, GreetingActivity::class],
    ],
];
