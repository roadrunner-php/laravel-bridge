<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

$root = \dirname(__DIR__, 2);

$builder = \Spiral\CodeStyle\Builder::create()
    ->include($root . '/src')
    ->include($root . '/bin')
    ->include($root . '/config')
    ->include($root . '/tests')
    ->include(__FILE__)
    ->cache($root . '/runtime/php-cs-fixer.cache')
    ->allowRisky(false);

// Builder::include() throws on a missing path.
\is_file($root . '/rector.php') and $builder->include($root . '/rector.php');

return $builder->build();
