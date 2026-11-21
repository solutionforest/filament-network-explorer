<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Activity;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;

/**
 * Fluent registration of an activity stream.
 *
 * ```php
 * NetworkGraph::activity('reward-redemptions')
 *     ->model(RewardRedemption::class)
 *     ->actor('user_id')
 *     ->item('reward_id')
 *     ->occurredAt('redeemed_at')
 *     ->labels('rewards', 'id', 'name')
 *     ->showOn('referrals');
 * ```
 *
 * @see GraphManager::activity()
 */
final class ActivityBuilder
{
    public function __construct(
        private readonly GraphManager $manager,
        private ActivityDefinition $definition,
    ) {
        $this->manager->registerActivity($this->definition);
    }

    /**
     * @param  class-string<Model>  $model
     */
    public function model(string $model): self
    {
        if (! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Activity model [{$model}] must be an Eloquent model.");
        }

        return $this->table((new $model)->getTable());
    }

    public function table(string $table): self
    {
        return $this->apply($this->definition->with(table: $this->required('table', $table)));
    }

    public function label(string $label): self
    {
        return $this->apply($this->definition->with(label: $label));
    }

    public function actor(string $column): self
    {
        return $this->apply($this->definition->with(actorKey: $this->required('actor column', $column)));
    }

    public function item(string $column): self
    {
        return $this->apply($this->definition->with(itemKey: $this->required('item column', $column)));
    }

    public function occurredAt(string $column): self
    {
        return $this->apply($this->definition->with(occurredKey: $this->required('occurred column', $column)));
    }

    /**
     * Sum this column instead of counting rows (e.g. units redeemed).
     */
    public function quantity(string $column): self
    {
        return $this->apply($this->definition->with(quantityKey: $this->required('quantity column', $column)));
    }

    /**
     * Read item names from another table (`rewards.name` by `rewards.id`).
     */
    public function labels(string $table, string $key = 'id', string $column = 'name'): self
    {
        return $this->apply($this->definition->with(
            labelTable: $this->required('label table', $table),
            labelKey: $this->required('label key', $key),
            labelColumn: $this->required('label column', $column),
        ));
    }

    /**
     * Show the actor's activity in the quick look of these graphs' nodes.
     */
    public function showOn(string ...$graphs): self
    {
        return $this->apply($this->definition->with(graphs: array_values($graphs)));
    }

    public function definition(): ActivityDefinition
    {
        return $this->definition;
    }

    private function apply(ActivityDefinition $definition): self
    {
        $this->definition = $definition;
        $this->manager->registerActivity($definition);

        return $this;
    }

    private function required(string $label, string $value): string
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException("Activity {$label} must not be empty.");
        }

        return $value;
    }
}
