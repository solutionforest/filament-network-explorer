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

        $scope = $this->scope();
        $plugin = $this->plugin();
        $entities = $plugin->hasEntityMap();
        $referrals = $plugin->hasReferralExplorer();

        $payload = $this->resolve(
            $this->cacheKey($this->config->referralGraph(), 'overview'.$this->viewsSuffix($entities, $referrals), $this->overviewRevision()),
            fn (): GraphPayload => $this->payloads->overview($scope, $this->redact(), $entities, $referrals),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function cluster(Request $request, string $cluster): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasEntityMap());

        $redact = $this->redact();
        $scope = $this->scope();
        $clusterId = $cluster;

        if ($redact) {
            $resolved = $this->codec->resolve($cluster);

            if ($resolved === null) {
                abort(404);
            }

            $clusterId = $resolved;
        }

        $payload = $this->resolve(
            $this->cacheKey('shared-attributes', 'cluster:'.$clusterId, $this->graphs->revision('shared-attributes')),
            fn (): ?GraphPayload => $this->payloads->cluster($clusterId, $scope, $redact),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function network(Request $request, string $network): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasReferralExplorer());

        $redact = $this->redact();
        $scope = $this->scope();
        $networkId = $network;

        if ($redact) {
            $resolved = $this->codec->resolve($network);

            if ($resolved === null) {
                abort(404);
            }

            $networkId = $resolved;
        }

        $payload = $this->resolve(
            $this->cacheKey($this->config->referralGraph(), 'network:'.$networkId, $this->graphs->revision($this->config->referralGraph())),
            fn (): ?GraphPayload => $this->payloads->network($networkId, $scope, $redact),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function entityAttributes(Request $request, string $entity): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasEntityMap());

        $redact = $this->redact();
        $entityId = $entity;

        if ($redact) {
            $resolved = $this->codec->resolve($entity);

            if ($resolved === null) {
                abort(404);
            }

            $entityId = $resolved;
        }

        $payload = $this->resolve(
            $this->cacheKey('shared-attributes', 'entity-attributes:'.$entityId, $this->graphs->revision('shared-attributes')),
            fn (): ?GraphPayload => $this->payloads->entityAttributes($entityId, $redact),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function search(Request $request): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasEntityMap() || $p->hasReferralExplorer());

        $raw = $request->query('q', '');

        if (! is_string($raw)) {
            abort(422);
        }

        $query = mb_substr(trim($raw), 0, 64);
        $redact = $this->redact();

        $entities = $this->plugin()->hasEntityMap();
        $referrals = $this->plugin()->hasReferralExplorer();

        $payload = $this->resolve(
            $this->cacheKey('search', 'search:'.md5($query).$this->viewsSuffix($entities, $referrals), $this->payloads->searchRevision()),
            fn (): GraphPayload => $this->payloads->search($query, $redact, $entities, $referrals),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function followOverview(Request $request): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasFollowExplorer());

        $graph = $this->config->followGraph();

        if (! $this->graphs->has($graph)) {
            abort(404);
        }

        $payload = $this->resolve(
            $this->cacheKey($graph, 'follow-overview', $this->graphs->revision($graph)),
            fn (): GraphPayload => $this->payloads->followOverview($this->scope(), $this->redact()),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function followEgo(Request $request, string $person): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasFollowExplorer());

        $graph = $this->config->followGraph();

        if (! $this->graphs->has($graph)) {
            abort(404);
        }

        $redact = $this->redact();
        $personId = $person;

        if ($redact) {
            $resolved = $this->codec->resolve($person);

            if ($resolved === null) {
                abort(404);
            }

            $personId = $resolved;
        }

        $hops = $request->integer('hops');
        $hops = $hops >= 1 ? min($hops, self::MAX_EGO_HOPS) : $this->config->followEgoHops();

        $payload = $this->resolve(
            $this->cacheKey($graph, 'follow-ego:'.$personId.':'.$hops, $this->graphs->revision($graph)),
            fn (): ?GraphPayload => $this->payloads->followEgo($personId, $hops, $this->scope(), $redact),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function sharedOverview(Request $request): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasSharedExplorer());

        $graph = $this->config->sharedGraph();

        if (! $this->graphs->has($graph)) {
            abort(404);
        }

        $payload = $this->resolve(
            $this->cacheKey($graph, 'shared-overview', $this->graphs->revision($graph)),
            fn (): GraphPayload => $this->payloads->sharedOverview($this->scope(), $this->redact()),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function sharedGroup(Request $request, string $group): Response
    {
        $this->authorizeRequest(fn (NetworkExplorerPlugin $p): bool => $p->hasSharedExplorer());

        $graph = $this->config->sharedGraph();

        if (! $this->graphs->has($graph)) {
            abort(404);
        }

        $redact = $this->redact();
        $groupId = $group;

        if ($redact) {
            $resolved = $this->codec->resolve($group);

            if ($resolved === null) {
                abort(404);
            }

            $groupId = $resolved;
        }

        $payload = $this->resolve(
            $this->cacheKey($graph, 'shared-group:'.$groupId, $this->graphs->revision($graph)),
            fn (): ?GraphPayload => $this->payloads->sharedGroup($groupId, $this->scope(), $redact),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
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

        foreach ([$this->config->referralGraph(), 'shared-attributes'] as $name) {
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
        $plugin = $this->panel()->getPlugin(NetworkExplorerPlugin::ID);

        if (! $plugin instanceof NetworkExplorerPlugin) {
            abort(404);
        }

        return $plugin;
    }
}
