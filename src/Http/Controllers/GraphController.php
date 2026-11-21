<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Controllers;

use Closure;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Http\Payload\GraphPayloadFactory;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use Symfony\Component\HttpFoundation\Response;

final class GraphController
{
    public function __construct(
        private readonly GraphPayloadFactory $payloads,
        private readonly GraphCache $cache,
        private readonly NetworkExplorerConfig $config,
        private readonly ClientIdCodec $codec,
    ) {}

    public function overview(Request $request): Response
    {
        $this->authorizeRequest();

        $payload = $this->resolve('overview', fn (): GraphPayload => $this->payloads->overview($this->redact()));

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function network(Request $request, string $network): Response
    {
        $this->authorizeRequest();

        $payload = $this->resolve(
            'network:'.$network,
            fn (): ?GraphPayload => $this->payloads->network($network, $this->redact()),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function entityAttributes(Request $request, string $entity): Response
    {
        $this->authorizeRequest();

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
            'entity-attributes:'.$entityId,
            fn (): ?GraphPayload => $this->payloads->entityAttributes($entityId, $redact),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    public function search(Request $request): Response
    {
        $this->authorizeRequest();

        $query = $request->string('q')->trim()->toString();
        $redact = $this->redact();

        $payload = $this->resolve(
            'search:'.md5($query),
            fn (): GraphPayload => $this->payloads->search($query, $redact),
        );

        if (! $payload instanceof GraphPayload) {
            abort(404);
        }

        return $this->respond($request, $payload);
    }

    /**
     * @param  Closure(): ?GraphPayload  $build
     */
    private function resolve(string $key, Closure $build): ?GraphPayload
    {
        $plugin = $this->plugin();
        $cacheKey = ($plugin->isClientView() ? 'client' : 'admin').':'.$key.':'.$this->payloads->revision();

        $cached = $this->cache->get($cacheKey);

        if ($cached instanceof GraphPayload) {
            return $cached;
        }

        $payload = $build();

        if (! $payload instanceof GraphPayload) {
            return null;
        }

        $this->cache->put($cacheKey, $payload, $plugin->getCacheTtl());

        return $payload;
    }

    private function respond(Request $request, GraphPayload $payload): Response
    {
        $quotedEtag = '"'.$payload->etag.'"';
        $headers = [
            'Cache-Control' => 'private, max-age='.$this->plugin()->getCacheTtl(),
        ];

        if ($request->header('If-None-Match') === $quotedEtag) {
            return response()
                ->noContent(304)
                ->withHeaders(['ETag' => $quotedEtag, ...$headers]);
        }

        return response()
            ->json($payload->data)
            ->setEtag($payload->etag)
            ->withHeaders($headers);
    }

    private function authorizeRequest(): void
    {
        $this->plugin();

        $ability = $this->config->authorizationAbility();

        if ($ability !== null && Gate::denies($ability)) {
            abort(403);
        }
    }

    private function redact(): bool
    {
        return $this->plugin()->shouldRedactIdentifiers();
    }

    private function plugin(): NetworkExplorerPlugin
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel instanceof Panel || ! $panel->hasPlugin(NetworkExplorerPlugin::ID)) {
            abort(404);
        }

        $plugin = $panel->getPlugin(NetworkExplorerPlugin::ID);

        if (! $plugin instanceof NetworkExplorerPlugin) {
            abort(404);
        }

        return $plugin;
    }
}
