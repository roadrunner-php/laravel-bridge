<?php

declare(strict_types=1);

return [
    'name' => 'Acceptance',
    'env' => 'production',
    'debug' => false,
    // Octane warms the encrypter on boot, which needs a key.
    'key' => 'base64:' . \base64_encode(\str_repeat('k', 32)),
    'fixture_state' => 'initial',
];
