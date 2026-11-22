<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use SolutionForest\FilamentNetworkExplorer\Actions\Concerns\InteractsWithGraphNode;
use SolutionForest\FilamentNetworkExplorer\Http\QuickLookUrls;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Text;

/**
 * A dialog with one node's nearest relationships, key numbers and yearly
 * activity, plus a link to the full explorer view.
 *
 * ```php
 * // Table row action: the record key is the node id.
 * QuickLookAction::make()->graph('referrals')
 *
 * // Any other id source.
 * QuickLookAction::make()->graph('follows')->node(fn (User $record) => $record->uuid)
 * ```
 */
class QuickLookAction extends Action
{
    use InteractsWithGraphNode;

    protected int|Closure $relationLimit = QuickLookService::DEFAULT_LIMIT;

    private ?string $lookKey = null;

    private ?QuickLook $look = null;

    public static function getDefaultName(): ?string
    {
        return 'quickLook';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(fn (): string => Text::get('quick_look.label'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->modalHeading(fn (): string => Text::get('quick_look.heading', ['id' => $this->displayId($this->getNodeId() ?? '')]))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(fn (): string => Text::get('close'))
            ->modalAutofocus(false)
            ->modalContent(fn (): View => $this->renderQuickLook())
            ->extraModalFooterActions(fn (): array => $this->footerActions());
    }

    public function relationLimit(int|Closure $limit): static
    {
        $this->relationLimit = $limit;

        return $this;
    }

    public function getGraphName(): string
    {
        $graph = $this->evaluate($this->graphName);

        return is_string($graph) && $graph !== '' ? $graph : app(NetworkExplorerConfig::class)->referralGraph();
    }

    public function getQuickLook(): ?QuickLook
    {
        if (! app(Authorization::class)->allows()) {
            return null;
        }

        $node = $this->getNodeId();
        $limit = $this->evaluate($this->relationLimit);

        if ($node === null) {
            return null;
        }

        $limit = is_int($limit) ? $limit : QuickLookService::DEFAULT_LIMIT;
        $key = $this->getGraphName().'|'.$node.'|'.$limit;

        // The body and the footer both need it; one action serves every row.
        if ($this->lookKey !== $key) {
            $this->look = app(QuickLookService::class)->look($this->getGraphName(), $node, $limit);
            $this->lookKey = $key;
        }

        return $this->look;
    }

    protected function renderQuickLook(): View
    {
        return view('network-explorer::quick-look', [
            'look' => $this->getQuickLook(),
            'display' => fn (string $id): string => $this->displayId($id),
        ]);
    }

    /**
     * @return list<Action>
     */
    protected function footerActions(): array
    {
        $look = $this->getQuickLook();
        $plugin = NetworkExplorerPlugin::current();

        if (! $look instanceof QuickLook || ! $plugin instanceof NetworkExplorerPlugin) {
            return [];
        }

        $url = app(QuickLookUrls::class)->fullView($look, $plugin);

        return $url === null ? [] : [
            Action::make('openFullView')
                ->label(Text::get('open_full_view'))
                ->icon(Heroicon::OutlinedArrowsPointingOut)
                ->url($url),
        ];
    }
}
