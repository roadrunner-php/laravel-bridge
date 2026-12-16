<?php

declare(strict_types=1);

return [
    'default' => 'roadrunner',
    'connections' => [
        'roadrunner' => [
            'driver' => 'roadrunner',
            'queue' => 'default',
        ],
    ],
];
