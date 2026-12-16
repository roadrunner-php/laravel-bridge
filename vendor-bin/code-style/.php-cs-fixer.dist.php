<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

$root = \dirname(__DIR__, 2);

return \Spiral\CodeStyle\Builder::create()
    ->include($root . '/src')
    // A directory is searched only for *.php files, and the entry point has no extension.
    ->include($root . '/bin/rr-worker')
    ->include($root . '/config')
    ->include($root . '/tests')
    ->include(__FILE__)
    ->cache($root . '/runtime/php-cs-fixer.cache')
    ->allowRisky(false)
    ->build();
