<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use BadRush\Grapher\Data\SeriesAggregator;
use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Models\GrapherTvToken;
use BadRush\Grapher\Support\AssetManifest;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

final class TvController extends Controller
{
    public function __construct(
        private readonly SeriesAggregator $aggregator,
    ) {}

    public function show(Request $request, GrapherDashboard $dashboard): View
    {
        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);
        $doc = $dashboard->toDocument();
        $token = $request->query('token');
        $tokenParam = is_string($token) && $token !== '' ? $token : null;

        $authMode = (string) $request->attributes->get('grapher.tv_auth_mode', 'user');
        $playlistToken = $request->attributes->get('grapher.tv_token');

        $carouselSlides = [];
        if ($doc->carouselEnabled) {
            if ($authMode === 'playlist' && $playlistToken instanceof GrapherTvToken) {
                $allowedIds = $playlistToken->allowedDashboardIds();
                if ($allowedIds !== []) {
                    /** @var Collection<int, GrapherDashboard> $allSlides */
                    $allSlides = GrapherDashboard::query()
                        ->whereIn('id', $allowedIds)
                        ->orderBy('title')
                        ->get(['slug', 'title']);
                    $carouselSlides = $allSlides
                        ->map(static fn (GrapherDashboard $d): array => [
                            'slug' => $d->slug,
                            'title' => $d->title,
                        ])
                        ->values()
                        ->all();
                }
            } elseif ($authMode === 'user') {
                /** @var Collection<int, GrapherDashboard> $allSlides */
                $allSlides = GrapherDashboard::query()->orderBy('title')->get(['slug', 'title']);
                $carouselSlides = $allSlides
                    ->map(static fn (GrapherDashboard $d): array => [
                        'slug' => $d->slug,
                        'title' => $d->title,
                    ])
                    ->values()
                    ->all();
            }
            // Per-dashboard token intentionally keeps carouselSlides empty to avoid 403 redirects.
        }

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
                'carouselEnabled' => $doc->carouselEnabled && count($carouselSlides) > 1,
                'carouselIntervalSeconds' => $doc->carouselIntervalSeconds,
                'carouselSlides' => $carouselSlides,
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
        $from = is_numeric($fromRaw) ? (int) $fromRaw : null;
        $to = is_numeric($toRaw) ? (int) $toRaw : null;

        $ttl = max(0, (int) config('grapher.cache_ttl_seconds', 30));
        $staleTtl = max($ttl + 1, (int) config('grapher.cache_stale_seconds', 120));
        $now = time();

        if ($ttl === 0 || ($from !== null && $to !== null)) {
            $payload = $this->aggregator->buildDashboardTelemetry($doc, $range, $from, $to, $now);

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
}
