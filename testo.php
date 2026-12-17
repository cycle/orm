<?php

declare(strict_types=1);

use Cycle\Testing\Config;
use Cycle\Testing\ORM\OrmPlugin;
use Testo\Application\Config\FinderConfig;
use Testo\Application\Config\SuiteConfig;
use Testo\Bench\BenchmarkPlugin;

$config = Config::forPackage('cycle/orm', root: __DIR__)
    ->unit('tests/Unit')
    ->feature('tests/Feature', plugins: [new OrmPlugin()])
    ->regression('tests/Regression', plugins: [new OrmPlugin()]);

# Benchmarks are slow and need Doctrine from `vendor-bin/doctrine`: they exist only when asked for by name.
$argv = \implode(' ', $_SERVER['argv'] ?? []);
\preg_match('/--suite[= ]Bench\b/', $argv) === 1 and $config = $config->suite(new SuiteConfig(
    name: 'Bench',
    location: new FinderConfig(
        include: [__DIR__ . '/tests/Bench'],
        exclude: [__DIR__ . '/tests/Bench/Env', __DIR__ . '/tests/Bench/Fixture'],
    ),
    plugins: [new BenchmarkPlugin()],
));

return $config->build();
