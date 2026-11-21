<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets\Concerns;

trait ReceivesFocus
{
    public ?string $focus = null;

    protected function focusConfiguration(): ?string
    {
        $focus = is_string($this->focus) ? mb_substr(trim($this->focus), 0, 512) : '';

        return $focus === '' ? null : $focus;
    }
}
