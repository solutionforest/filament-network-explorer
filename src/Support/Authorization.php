<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Support\Facades\Gate;

/**
 * The single check behind `authorization.ability`, shared by every page,
 * widget, action and endpoint so none of them can forget it.
 */
final readonly class Authorization
{
    public function __construct(private NetworkExplorerConfig $config) {}

    public function allows(): bool
    {
        $ability = $this->config->authorizationAbility();

        return $ability === null || Gate::allows($ability);
    }
}
