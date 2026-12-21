<?php

declare(strict_types=1);

// Tally has a Composer project of its own in vendor-bin/tally: its autoloader knows only Tally.
require_once __DIR__ . '/vendor/autoload.php';

return \Tally\Configuration::create()
    ->withPaths([__DIR__ . '/tests/Bench'])
    // OPcache as in production, JIT off: compiled traces would make the counts depend on what ran before.
    ->withIniEntries(['memory_limit=-1', 'opcache.enable_cli=1', 'opcache.jit=disable']);
