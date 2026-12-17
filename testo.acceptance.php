<?php

declare(strict_types=1);

use Spiral\RoadRunnerLaravel\Tests\Acceptance\Daemon;
use Testo\Application\Config\ApplicationConfig;
use Testo\Application\Config\SuiteConfig;

\ini_set('error_reporting', '-1');
\ini_set('memory_limit', '-1');

// The terminal report of Testo leaves out the reason of a skipped test.
foreach (['rr', 'temporal'] as $binary) {
    Daemon::binary($binary) === null and \fwrite(\STDERR, Daemon::missingBinary($binary) . \PHP_EOL);
}

// Not a suite of testo.php: CI and Infection run that file without a suite filter,
// and this suite needs the RoadRunner and Temporal binaries.
return new ApplicationConfig(
    suites: [
        new SuiteConfig(
            name: 'Acceptance',
            location: ['tests/Acceptance'],
        ),
    ],
);
