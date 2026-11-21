<?php

declare(strict_types=1);

use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;

it('redacts ids with a keyed, deterministic display token', function (): void {
    $codec = app(ClientIdCodec::class);

    $first = $codec->redact('demo-entity-a');
    $second = $codec->redact('demo-entity-a');
    $other = $codec->redact('demo-entity-b');

    expect($first)->toStartWith('redacted-')
        ->and($first)->toBe($second)
        ->and($first)->not->toBe($other)
        ->and($first)->not->toContain('demo-entity-a')
        ->and($first)->not->toBe('redacted-'.substr(hash('sha256', 'demo-entity-a'), 0, 12));
});

it('encodes and resolves opaque entity handles', function (): void {
    $codec = app(ClientIdCodec::class);

    $handle = $codec->handle('demo-entity-a');

    expect($handle)->toStartWith('handle-')
        ->and($handle)->not->toContain('demo-entity-a')
        ->and($codec->resolve($handle))->toBe('demo-entity-a')
        ->and($codec->resolve('demo-entity-a'))->toBeNull()
        ->and($codec->resolve('handle-not-a-ciphertext'))->toBeNull();
});
