<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Nodes;

use Illuminate\Database\Eloquent\Model;

/**
 * Name the people drawn in a graph, and choose which columns search checks.
 *
 * ```php
 * NetworkGraph::nodes(User::class)
 *     ->label('{id} ({username})')
 *     ->search('username', 'email');
 * ```
 *
 * `{id}` is the model key. The key is always searched. `search()` adds more
 * columns. Names are ignored on a client panel, which keeps its short handles.
 */
final class NodeBuilder
{
    private string $format = '{id}';

    /** @var list<string> */
    private array $search = [];

    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(
        private readonly NodeCatalog $catalog,
        private readonly string $model,
    ) {
        $this->store();
    }

    /**
     * `{id} ({username})` prints `26 (ada)`.
     */
    public function label(string $format): self
    {
        $this->format = $format;
        $this->store();

        return $this;
    }

    /**
     * Columns matched in addition to the id. A value matches anywhere in the column.
     */
    public function search(string ...$columns): self
    {
        $this->search = array_values($columns);
        $this->store();

        return $this;
    }

    private function store(): void
    {
        $this->catalog->register($this->model, $this->format, $this->search);
    }
}
