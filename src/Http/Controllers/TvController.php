<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use BadRush\Grapher\Data\SeriesAggregator;
use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Models\GrapherTvToken;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use BadRush\Grapher\Support\AssetManifest;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

final class TvController extends Controller
{
    public function __construct(
        private readonly SeriesAggregator $aggregator,
        private readonly GrapherDashboardPolicy $policy,
    ) {}

    public function show(Request $request, GrapherDashboard $dashboard): View
    {
        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);
        $doc = $dashboard->toDocument();
        $token = $request->query('token');
        $tokenParam = is_string($token) && $token !== '' ? $token : null;

        $authMode = (string) $request->attributes->get('grapher.tv_auth_mode', 'user');
        $playlistToken = $request->attributes->get('grapher.tv_token');

        $accessibleDashboards = $this->resolveAccessibleDashboards($dashboard, $authMode, $playlistToken);
        $carouselSlides = $doc->carouselEnabled ? $accessibleDashboards : [];

        return view('grapher::tv', [
            'title' => $doc->title,
            'assets' => AssetManifest::entry('tv'),
            'bootstrap' => [
                'slug' => $doc->slug,
                'title' => $doc->title,
                'layoutCols' => $doc->layoutCols,
                'defaultTimeframe' => $doc->defaultTimeframe,
                'refreshSeconds' => $doc->refreshSeconds,
                'theme' => $doc->theme,
                'colorPalette' => $doc->colorPalette,
                'customInColor' => $doc->customInColor,
                'customOutColor' => $doc->customOutColor,
                'graphStyle' => $doc->graphStyle,
                'curveMode' => $doc->curveMode,
                'lineWidth' => $doc->lineWidth,
                'carouselEnabled' => $doc->carouselEnabled,
                'carouselIntervalSeconds' => $doc->carouselIntervalSeconds,
                'carouselSlides' => $carouselSlides,
                'dashboards' => $accessibleDashboards,
                'timezone' => LibreNmsBridge::timezone(),
                'token' => $tokenParam,
                'dataUrl' => route('grapher.api.tv.data', $dashboard),
            ],
        ]);
    }

    public function data(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);
        $doc = $dashboard->toDocument();

        $range = $request->string('range', $doc->defaultTimeframe)->toString();
        $fromRaw = $request->query('from');
        $toRaw = $request->query('to');
        $panelRaw = $request->query('panel');
        $from = is_numeric($fromRaw) ? (int) $fromRaw : null;
        $to = is_numeric($toRaw) ? (int) $toRaw : null;
        $onlyPanelId = is_numeric($panelRaw) && (int) $panelRaw > 0 ? (int) $panelRaw : null;

        $ttl = max(0, (int) config('grapher.cache_ttl_seconds', 30));
        $staleTtl = max($ttl + 1, (int) config('grapher.cache_stale_seconds', 120));
        $now = time();

        if ($ttl === 0 || ($from !== null && $to !== null) || $onlyPanelId !== null) {
            $payload = $this->aggregator->buildDashboardTelemetry($doc, $range, $from, $to, $now, $onlyPanelId);

            return response()->json($payload);
        }

        $updatedTs = $dashboard->updated_at !== null ? $dashboard->updated_at->timestamp : 0;
        $cacheKey = sprintf('grapher:tv:%d:%d:%s', $dashboard->id, $updatedTs, $range);

        /** @var array<string, mixed> $payload */
        $payload = Cache::flexible($cacheKey, [$ttl, $staleTtl], fn (): array => $this->aggregator->buildDashboardTelemetry(
            doc: $doc,
            range: $range,
            from: null,
            to: null,
            now: time(),
        ));

        return response()->json($payload);
    }

    /**
     * @return list<array{slug: string, title: string, panelCount: int}>
     */
    private function resolveAccessibleDashboards(
        GrapherDashboard $current,
        string $authMode,
        mixed $playlistToken,
    ): array {
        if ($authMode === 'playlist' && $playlistToken instanceof GrapherTvToken) {
            $allowedIds = $playlistToken->allowedDashboardIds();
            if ($allowedIds !== []) {
                /** @var Collection<int, GrapherDashboard> $slides */
                $slides = GrapherDashboard::query()
                    ->withCount('panels')
                    ->whereIn('id', $allowedIds)
                    ->orderBy('title')
                    ->get();

                return array_values($slides
                    ->map(static fn (GrapherDashboard $d): array => [
                        'slug' => $d->slug,
                        'title' => $d->title,
                        'panelCount' => (int) ($d->getAttribute('panels_count') ?? 0),
                    ])
                    ->all());
            }
        } elseif ($authMode === 'user') {
            $user = Auth::user();
            if ($user !== null) {
                /** @var Collection<int, GrapherDashboard> $all */
                $all = GrapherDashboard::query()
                    ->withCount('panels')
                    ->orderBy('title')
                    ->get();

                return array_values($all
                    ->filter(fn (GrapherDashboard $d): bool => $this->policy->view($user, $d))
                    ->map(static fn (GrapherDashboard $d): array => [
                        'slug' => $d->slug,
                        'title' => $d->title,
                        'panelCount' => (int) ($d->getAttribute('panels_count') ?? 0),
                    ])
                    ->all());
            }
        }

        // Per-dashboard pinned token stays strictly scoped to this dashboard
        return [[
            'slug' => $current->slug,
            'title' => $current->title,
            'panelCount' => $current->panels->count(),
        ]];
    }
}
