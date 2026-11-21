<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Concerns;

use Livewire\Attributes\Url;

/**
 * `?focus=<id>` deep link: the explorer opens that network, person or group
 * after the overview loads. In client mode the id is a client handle.
 */
trait AcceptsFocus
{
    #[Url]
    public ?string $focus = null;
}
