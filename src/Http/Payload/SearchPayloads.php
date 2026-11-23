<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\SearchResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * JSON for search, limited to what the panel shows.
 */
final readonly class SearchPayloads extends Payloads
{
    private const SEARCH_LIMIT = 25;

    public function __construct(
        GraphManager $graphs,
        NetworkExplorerConfig $config,
        ClientIdCodec $codec,
        private GraphSearch $search,
        private QuickLookService $lookups,
    ) {
        parent::__construct($graphs, $config, $codec);
    }

    /**
     * People on one graph, matched by id or the columns registered with `nodes()`.
     *
     * The result id is the id that explorer opens (the person, or their network
     * or group). `context` is the person when those differ.
     */
    public function nodeSearch(string $graph, string $query, bool $redact): GraphPayload
    {
        $items = [];

        if (! $redact && $query !== '') {
            foreach ($this->graphs->nodeCatalog()->search($query, self::SEARCH_LIMIT) as $match) {
                $focus = $this->lookups->focusId($graph, $match['id']);

                if ($focus === null) {
                    continue;
                }

                $item = [
                    'type' => 'user',
                    'id' => $focus,
                    'label' => $match['label'],
                ];

                if ($match['id'] !== $focus) {
                    $item['context'] = $match['id'];
                }

                $items[] = $item;

                if (count($items) >= self::SEARCH_LIMIT) {
                    break;
                }
            }
        }

        return $this->payload([
            'query' => $query,
            'results' => $items,
        ], $redact, $this->graphs->nodeCatalog()->revision());
    }

    public function search(string $query, bool $redact, bool $includeEntities = true, bool $includeReferrals = true): GraphPayload
    {
        $restricted = ! $includeEntities || ! $includeReferrals;
        // Over-fetch when a type is filtered out, so it cannot crowd out the rest.
        $results = $this->search->search($query, $restricted ? 100 : self::SEARCH_LIMIT, ! $redact);
        $items = [];

        foreach ($results as $result) {
            $visible = match ($result->type) {
                'entity' => $includeEntities,
                'network', 'user' => $includeReferrals,
                default => true,
            };

            if ($visible && count($items) < self::SEARCH_LIMIT) {
                $items[] = $this->searchResult($result, $redact);
            }
        }

        $data = [
            'query' => $query,
            'results' => $items,
        ];

        return $this->payload($data, $redact, $this->search->revision());
    }

    /**
     * The revision used by the search payload (and its cache key).
     */
    public function searchRevision(): string
    {
        return $this->search->revision();
    }

    /**
     * @return array<string, mixed>
     */
    private function searchResult(SearchResult $result, bool $redact): array
    {
        $id = match (true) {
            ! $redact => $result->id,
            // Entity results must be fetchable by the client detail endpoint.
            $result->type === 'entity' => $this->codec->handle($result->id),
            // Network ids are movable through the same opaque handle as a
            // network summary, so a client can still open a search hit.
            $result->type === 'network' => $this->codec->handle($result->id),
            default => $this->displayId($result->id, true),
        };

        $data = [
            'type' => $result->type,
            'id' => $id,
            'label' => $redact ? ucfirst($result->type) : $result->label,
        ];

        if ($result->contextId !== null && $result->contextId !== '') {
            $data['context'] = $this->displayId($result->contextId, $redact);
        }

        return $data;
    }
}
