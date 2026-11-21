<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use SolutionForest\FilamentNetworkExplorer\Actions\RelatedGraphAction;

/**
 * A minimal Livewire host that exposes the related graph action, so tests can
 * mount it without a full Filament resource page.
 */
final class RelatedGraphHost extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public string $graph = 'follows';

    public string $node = '1';

    public string $presentation = 'drawer';

    public function relatedGraphAction(): RelatedGraphAction
    {
        $action = RelatedGraphAction::make()
            ->graph($this->graph)
            ->node($this->node);

        return $this->presentation === 'page' ? $action->page() : $action;
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/views/related-graph-host.blade.php');
    }
}
