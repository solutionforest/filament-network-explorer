#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Benchmarks;

use Illuminate\Support\Facades\Artisan;

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/schema.php';

/**
 * Generates the benchmark dataset through the public artisan command.
 *
 * Keeping generation in its own process means a multi-hour 10M run can be
 * resumed (`--resume`) without losing the rebuild and measurement phases, and
 * the workflow can time it separately.
 *
 *   php benchmarks/generate.php --users=1000000 --chunk=100000
 */

/**
 * @return array<string, mixed>
 */
function generate_options(): array
{
    $parsed = getopt('', [
        'users:', 'follows-per-user:', 'match-players:', 'players-per-match:',
        'chunk:', 'batch:', 'seed:', 'resume', 'no-truncate', 'graph:',
    ]);

    if ($parsed === false) {
        fwrite(STDERR, "Unable to parse options.\n");
        exit(1);
    }

    return $parsed;
}

function option(array $options, string $name, int|string|null $default = null): int|string|null
{
    return array_key_exists($name, $options) ? $options[$name] : $default;
}

$options = generate_options();
$users = (int) option($options, 'users', 1_000_000);
$followsPerUser = (int) option($options, 'follows-per-user', 50);
$playersPerMatch = (int) option($options, 'players-per-match', 10);
$matchPlayers = (int) option($options, 'match-players', $users * 10);
$chunk = (int) option($options, 'chunk', 100_000);
$batch = (int) option($options, 'batch', 2000);
$seed = (int) option($options, 'seed', 1);
$resume = array_key_exists('resume', $options);
$truncate = ! array_key_exists('no-truncate', $options) && ! $resume;

$app = benchmark_app(benchmark_database());
benchmark_create_schema();

Artisan::call('migrate', [
    '--path' => __DIR__.'/../database/migrations',
    '--realpath' => true,
]);

$parameters = [
    '--users' => $users,
    '--follows-per-user' => $followsPerUser,
    '--match-players' => $matchPlayers,
    '--players-per-match' => $playersPerMatch,
    '--chunk' => $chunk,
    '--batch' => $batch,
    '--seed' => $seed,
];

if ($truncate) {
    $parameters['--truncate'] = true;
}

if ($resume) {
    $parameters['--resume'] = true;
}

if (is_string(option($options, 'graph'))) {
    $parameters['--graph'] = [option($options, 'graph')];
}

$started = microtime(true);
$exit = Artisan::call('network-graph:generate', $parameters);
$seconds = microtime(true) - $started;

echo Artisan::output();

if ($exit !== 0) {
    fwrite(STDERR, "network-graph:generate exited with {$exit}.\n");
    exit($exit);
}

if (! is_dir(__DIR__.'/storage')) {
    mkdir(__DIR__.'/storage', 0777, true);
}

file_put_contents(__DIR__.'/storage/generation-seconds.txt', (string) round($seconds, 2));

printf("Generated in %.1fs.\n", $seconds);
