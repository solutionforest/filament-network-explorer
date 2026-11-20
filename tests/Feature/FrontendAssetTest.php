<?php

declare(strict_types=1);

function networkExplorerAssetPath(string $relative): string
{
    return dirname(__DIR__, 2).'/'.ltrim($relative, '/');
}

it('ships the built three.js renderer module', function (): void {
    $path = networkExplorerAssetPath('resources/dist/network-explorer.js');

    expect(file_exists($path))->toBeTrue();

    $contents = (string) file_get_contents($path);

    expect(strlen($contents))->toBeGreaterThan(100_000);
    expect($contents)
        ->toContain('InstancedMesh')
        ->toContain('LineSegments')
        ->toContain('ResizeObserver')
        ->toContain('prefers-reduced-motion')
        ->toContain('as default');
    expect($contents)->not->toContain('milestone 3 placeholder');
});

it('keeps the pure layout helpers free of DOM and three.js', function (): void {
    $contents = (string) file_get_contents(networkExplorerAssetPath('resources/js/lib/layout.js'));

    expect($contents)->not->toContain("from 'three'")
        ->and($contents)->not->toContain('document.')
        ->and($contents)->not->toContain('window.');
});

it('keeps the scene builders renderer-agnostic', function (): void {
    $contents = (string) file_get_contents(networkExplorerAssetPath('resources/js/lib/graph-data.js'));

    expect($contents)->not->toContain("from 'three'")
        ->and($contents)->not->toContain('document.')
        ->and($contents)->not->toContain('new THREE');
});
