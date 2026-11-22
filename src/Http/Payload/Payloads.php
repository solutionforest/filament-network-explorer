<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * What every explorer's payload builder shares: the envelope and the two ways
 * to mask an id.
 */
abstract readonly class Payloads
{
    public function __construct(
        protected GraphManager $graphs,
        protected NetworkExplorerConfig $config,
        protected ClientIdCodec $codec,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    protected function payload(array $data, bool $redact, string $revision): GraphPayload
    {
        $data = ['mode' => $redact ? 'client' : 'admin', 'redact_identifiers' => $redact, ...$data];

        return new GraphPayload(
            revision: $revision,
            etag: md5(json_encode($data, JSON_THROW_ON_ERROR)),
            data: $data,
        );
    }

    /**
     * An id the browser sends back: an encrypted handle in client mode.
     */
    protected function routableId(string $id, bool $redact): string
    {
        return $redact ? $this->codec->handle($id) : $id;
    }

    /**
     * An id that is only displayed: a keyed, non-reversible token in client mode.
     */
    protected function displayId(string $id, bool $redact): string
    {
        return $redact ? $this->codec->redact($id) : $id;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    protected function displayIds(array $ids, bool $redact): array
    {
        return array_map(fn (string $id): string => $this->displayId($id, $redact), $ids);
    }

    /**
     * The revision of a named graph, or a stable placeholder when the host has
     * not registered it (the null sources then serve an empty payload).
     */
    protected function registeredRevision(string $graph): string
    {
        return $this->graphs->has($graph)
            ? $this->graphs->revision($graph)
            : md5('unregistered|'.$graph);
    }
}
