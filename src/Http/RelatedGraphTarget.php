<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http;

use Filament\Pages\Page;
use Filament\Widgets\Widget;

/**
 * A resolved "open this node's graph" destination: the explorer page to link
 * to and the widget to mount in a slide-over.
 *
 * `focus` is the raw id the read model expects; `displayFocus` is the handle
 * safe to send to a client panel.
 */
final readonly class RelatedGraphTarget
{
    /**
     * @param  class-string<Page>  $page
     * @param  class-string<Widget>  $widget
     */
    public function __construct(
        public string $graph,
        public string $kind,
        public string $focus,
        public string $displayFocus,
        public string $page,
        public string $widget,
        public string $url,
    ) {}
}
