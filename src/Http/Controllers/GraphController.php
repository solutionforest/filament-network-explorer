<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Controllers;

use Closure;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Data\GraphCacheKey;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Explorers\EntityMapExplorer;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Http\Payload\GraphPayloadFactory;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use Symfony\Component\HttpFoundation\Response;

final class GraphController
{
    private const MAX_EGO_HOPS = 4;

    public function __construct(
        private readonly GraphPayloadFactory $payloads,
        private readonly GraphCache $cache,
        private readonly NetworkExplorerConfig $config,
        private readonly ClientIdCodec $codec,
        private readonly GraphManager $graphs,
        private readonly Authorization $authorization,
    ) {}

    public function overview(Request $request): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasEntityMap() || $p->hasReferralExplorer());

        $entities = $this->plugin()->hasEntityMap();
        $referrals = $this->plugin()->hasReferralExplorer();

        return $this->serve(
            $request,
            $this->cacheKey($this->config->referralGraph(), 'overview'.$this->viewsSuffix($entities, $referrals), $this->overviewRevision()),
            fn (): GraphPayload => $this->payloads->overview($this->scope(), $this->redact(), $entities, $referrals),
        );
    }

    public function cluster(Request $request, string $cluster): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasEntityMap());

        $id = $this->resolveId($cluster);

        return $this->serve(
            $request,
            $this->graphKey(EntityMapExplorer::GRAPH, 'cluster:'.$id),
            fn (): ?GraphPayload => $this->payloads->cluster($id, $this->scope(), $this->redact()),
        );
    }

    public function network(Request $request, string $network): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasReferralExplorer());

        $id = $this->resolveId($network);

        return $this->serve(
            $request,
            $this->graphKey($this->config->referralGraph(), 'network:'.$id),
            fn (): ?GraphPayload => $this->payloads->network($id, $this->scope(), $this->redact()),
        );
    }

    public function entityAttributes(Request $request, string $entity): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasEntityMap());

        $id = $this->resolveId($entity);

        return $this->serve(
            $request,
            $this->graphKey(EntityMapExplorer::GRAPH, 'entity-attributes:'.$id),
            fn (): ?GraphPayload => $this->payloads->entityAttributes($id, $this->redact()),
        );
    }

    public function search(Request $request): Response
    {
        $requested = $request->query('graph');

        if (is_string($requested) && $requested !== '') {
            $graph = $this->registered($requested);
            $this->authorizeRequest(fn (NetworkExplorerPlugin $plugin): bool => $this->explorerShows($plugin, $graph));

            $raw = $request->query('q', '');

            if (! is_string($raw)) {
                abort(422);
            }

            $query = mb_substr(trim($raw), 0, 64);

            return $this->serve(
                $request,
                $this->cacheKey($graph, 'node-search:'.md5($query), $this->graphs->nodeCatalog()->revision()),
                fn (): GraphPayload => $this->payloads->nodeSearch($graph, $query, $this->redact()),
            );
        }

        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasEntityMap() || $p->hasReferralExplorer());

        $raw = $request->query('q', '');

        if (! is_string($raw)) {
            abort(422);
        }

        $query = mb_substr(trim($raw), 0, 64);
        $entities = $this->plugin()->hasEntityMap();
        $referrals = $this->plugin()->hasReferralExplorer();

        return $this->serve(
            $request,
            $this->cacheKey('search', 'search:'.md5($query).$this->viewsSuffix($entities, $referrals), $this->payloads->searchRevision()),
            fn (): GraphPayload => $this->payloads->search($query, $this->redact(), $entities, $referrals),
        );
    }

    public function followOverview(Request $request): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $this->hasDirectedExplorer($p));

        $graph = $this->registered($this->directedGraph($request));

        return $this->serve(
            $request,
            $this->graphKey($graph, 'follow-overview'),
            fn (): GraphPayload => $this->payloads->followOverview($this->scope(), $this->redact(), $graph),
        );
    }

    public function followEgo(Request $request, string $person): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $this->hasDirectedExplorer($p));

        $graph = $this->registered($this->directedGraph($request));
        $id = $this->resolveId($person);
        $hops = $request->integer('hops');
        $hops = $hops >= 1 ? min($hops, self::MAX_EGO_HOPS) : $this->config->followEgoHops();

        return $this->serve(
            $request,
            $this->graphKey($graph, 'follow-ego:'.$id.':'.$hops),
            fn (): ?GraphPayload => $this->payloads->followEgo($id, $hops, $this->scope(), $this->redact(), $graph),
        );
    }

    public function sharedOverview(Request $request): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $this->hasSharedExplorer($p));

        $graph = $this->registered($this->sharedGraph($request));

        return $this->serve(
            $request,
            $this->graphKey($graph, 'shared-overview'),
            fn (): GraphPayload => $this->payloads->sharedOverview($this->scope(), $this->redact(), $graph),
        );
    }

    public function sharedGroup(Request $request, string $group): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $this->hasSharedExplorer($p));

        $graph = $this->registered($this->sharedGraph($request));
        $id = $this->resolveId($group);

        return $this->serve(
            $request,
            $this->graphKey($graph, 'shared-group:'.$id),
            fn (): ?GraphPayload => $this->payloads->sharedGroup($id, $this->scope(), $this->redact(), $graph),
        );
    }

    /**
     * Answer from the cache or build, then respond with an ETag.
     *
     * @param  Closure(): ?GraphPayload  $build
     */
    private function serve(Request $request, GraphCacheKey $key, Closure $build): Response
    {
        $payload = $this->resolve($key, $build);

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    /**
     * A route id: in client view only a handle is accepted.
     */
    private function resolveId(string $value): string
    {
        if (! $this->redact()) {
            return $value;
        }

        $id = $this->codec->resolve($value);

        if ($id === null) {
            abort(404);
        }

        return $id;
    }

    private function directedGraph(Request $request): string
    {
        $requested = $request->query('graph');

        if (is_string($requested)
            && $this->graphs->has($requested)
            && $this->graphs->get($requested)->kindName() === GraphKind::Directed->value) {
            return $requested;
        }

        return $this->config->followGraph();
    }

    private function sharedGraph(Request $request): string
    {
        $requested = $request->query('graph');

        if (is_string($requested)
            && $this->graphs->has($requested)
            && $this->graphs->get($requested)->kindName() === GraphKind::Shared->value) {
            return $requested;
        }

        return $this->config->sharedGraph();
    }

    private function explorerShows(NetworkExplorerPlugin $plugin, string $graph): bool
    {
        if (! $this->graphs->has($graph)) {
            return false;
        }

        $kind = $this->graphs->get($graph)->kindName();

        foreach ($plugin->getEnabledExplorers() as $explorer) {
            if ($explorer->getGraph() === $graph && $explorer->getKind() === $kind) {
                return true;
            }
        }

        return false;
    }

    private function hasDirectedExplorer(NetworkExplorerPlugin $plugin): bool
    {
        foreach ($plugin->getEnabledExplorers() as $explorer) {
            if ($explorer->getKind() === GraphKind::Directed->value) {
                return true;
            }
        }

        return false;
    }

    private function hasSharedExplorer(NetworkExplorerPlugin $plugin): bool
    {
        foreach ($plugin->getEnabledExplorers() as $explorer) {
            if ($explorer->getKind() === GraphKind::Shared->value) {
                return true;
            }
        }

        return false;
    }

    private function registered(string $graph): string
    {
        if (! $this->graphs->has($graph)) {
            abort(404);
        }

        return $graph;
    }

    private function graphKey(string $graph, string $variant): GraphCacheKey
    {
        return $this->cacheKey($graph, $variant, $this->graphs->revision($graph));
    }

    /**
     * @param  Closure(): ?GraphPayload  $build
     */
    private function resolve(GraphCacheKey $key, Closure $build): ?GraphPayload
    {
        $cached = $this->cache->get($key);

        if ($cached instanceof GraphPayload) {
            return $cached;
        }

        $payload = $build();

        if (! $payload instanceof GraphPayload) {
            return null;
        }

        $this->cache->put($key, $payload, $this->plugin()->getCacheTtl());

        return $payload;
    }

    private function respond(Request $request, GraphPayload $payload): Response
    {
        if (! $this->redact()) {
            $data = $this->graphs->nodeCatalog()->apply($payload->data);

            if ($data !== $payload->data) {
                $payload = new GraphPayload(
                    revision: $payload->revision,
                    etag: md5($payload->etag.'|'.json_encode($data['labels'] ?? [], JSON_THROW_ON_ERROR)),
                    data: $data,
                );
            }
        }

        $quotedEtag = '"'.$payload->etag.'"';
        $headers = ['Cache-Control' => 'private, no-cache'];
        $sent = $request->getETags();

        if (in_array($quotedEtag, $sent, true) || in_array('W/'.$quotedEtag, $sent, true) || in_array('*', $sent, true)) {
            return response()
                ->noContent(304)
                ->withHeaders(['ETag' => $quotedEtag, ...$headers]);
        }

        return response()
            ->json($payload->data)
            ->setEtag($payload->etag)
            ->withHeaders($headers);
    }

    /**
     * @param  Closure(NetworkExplorerPlugin): bool  $enabled
     */
    private function authorizeRequest(Closure $enabled): void
    {
        $plugin = $this->plugin();

        if (! $enabled($plugin)) {
            abort(404);
        }

        if ($this->panel()->hasTenancy() && $this->tenantKey() === 'none') {
            abort(404);
        }

        if (! $this->authorization->allows()) {
            abort(403);
        }
    }

    private function overviewRevision(): string
    {
        $graphs = [];

        foreach ([$this->config->referralGraph(), EntityMapExplorer::GRAPH] as $name) {
            if ($this->graphs->has($name)) {
                $graphs[] = $name;
            }
        }

        return $this->graphs->revisionFor(...$graphs);
    }

    private function cacheKey(string $graph, string $variant, string $revision): GraphCacheKey
    {
        return GraphCacheKey::for(
            graph: $graph,
            variant: $variant.($this->redact() ? ':redacted' : ''),
            revision: $revision,
            panel: $this->panel()->getId(),
            tenant: $this->tenantKey(),
        );
    }

    private function viewsSuffix(bool $entities, bool $referrals): string
    {
        return ($entities ? ':entities' : '').($referrals ? ':referrals' : '');
    }

    private function scope(): GraphScope
    {
        return new GraphScope(
            tenantId: $this->tenantKey() === 'none' ? null : $this->tenantKey(),
            limit: $this->plugin()->getMaxNodesPerView(),
        );
    }

    private function tenantKey(): string
    {
        $panel = $this->panel();

        if (! $panel->hasTenancy()) {
            return 'none';
        }

        $tenant = Filament::getTenant();
        $tenantId = $tenant instanceof Model ? $tenant->getKey() : null;

        return is_int($tenantId) || is_string($tenantId) ? (string) $tenantId : 'none';
    }

    private function redact(): bool
    {
        return $this->plugin()->shouldRedactIdentifiers();
    }

    private function panel(): Panel
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel instanceof Panel || ! $panel->hasPlugin(NetworkExplorerPlugin::ID)) {
            abort(404);
        }

        return $panel;
    }

    private function plugin(): NetworkExplorerPlugin
    {
        return NetworkExplorerPlugin::current() ?? abort(404);
    }
}
