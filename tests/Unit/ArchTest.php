<?php

declare(strict_types=1);

arch('package source uses strict types')
    ->expect('SolutionForest\FilamentNetworkExplorer')
    ->toUseStrictTypes();

arch('package source does not use debug helpers')
    ->expect('SolutionForest\FilamentNetworkExplorer')
    ->not->toUse(['dd', 'dump', 'var_dump', 'ray']);

arch('graph definitions never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Graph')
    ->not->toUse('Filament');

arch('graph contracts never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Contracts')
    ->not->toUse('Filament');

arch('graph data objects never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Data')
    ->not->toUse('Filament');

arch('graph sources never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Sources')
    ->not->toUse('Filament');

arch('graph support never depends on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Support')
    ->not->toUse('Filament');

arch('graph events never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Events')
    ->not->toUse('Filament');

arch('graph jobs never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Jobs')
    ->not->toUse('Filament');

arch('graph commands never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Commands')
    ->not->toUse('Filament');

arch('graph concerns never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Concerns')
    ->not->toUse('Filament');

arch('graph facades never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Facades')
    ->not->toUse('Filament');

arch('node names never depend on filament')
    ->expect('SolutionForest\\FilamentNetworkExplorer\\Nodes')
    ->not->toUse('Filament');

arch('http payloads never depend on filament')
    ->expect('SolutionForest\FilamentNetworkExplorer\Http\Payload')
    ->not->toUse('Filament');

arch('data transfer objects are final readonly classes')
    ->expect('SolutionForest\FilamentNetworkExplorer\Data')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

it('does not declare mutable static properties in core code', function (): void {
    $root = dirname(__DIR__, 2).'/src';

    $directories = [
        'Graph',
        'Contracts',
        'Data',
        'Sources',
        'Support',
        'Events',
        'Jobs',
        'Commands',
        'Concerns',
        'Facades',
        'Http/Payload',
        'Nodes',
    ];

    foreach ($directories as $directory) {
        $files = glob($root.'/'.$directory.'/*.php') ?: [];

        foreach ($files as $file) {
            $contents = file_get_contents($file);

            expect($contents)->toBeString()
                ->and($contents)->not->toMatch(
                    '/\bstatic\s+(?:readonly\s+)?(?:[A-Za-z_\\\\][A-Za-z0-9_\\\\|?]*\s+)?\$/',
                    $file,
                );
        }
    }
});
