<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use BadRush\Grapher\Data\SeriesAggregator;
use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Render\GdPngRenderer;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

/**
 * Serves server-side GD PNG snapshots of NOC dashboards and individual panels
 * for LibreNMS "External Images" dashboard widgets and legacy displays.
 */
final class ImageController extends Controller
{
    public function __construct(
        private readonly SeriesAggregator $aggregator,
        private readonly GdPngRenderer $renderer,
    ) {}

    public function dashboardPng(Request $request, GrapherDashboard $dashboard): Response
    {
        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);
        $doc = $dashboard->toDocument();

        $range = $request->string('range', $doc->defaultTimeframe)->toString();
        $fromRaw = $request->query('from');
        $toRaw = $request->query('to');
        $from = is_numeric($fromRaw) ? (int) $fromRaw : null;
        $to = is_numeric($toRaw) ? (int) $toRaw : null;
        $theme = $this->resolveTheme($request, $doc->theme);

        $ttl = max(0, (int) config('grapher.cache_ttl_seconds', 30));
        $staleTtl = max($ttl + 1, (int) config('grapher.cache_stale_seconds', 120));

        if ($ttl === 0 || ($from !== null && $to !== null)) {
            $telemetry = $this->aggregator->buildDashboardTelemetry($doc, $range, $from, $to, time());
            $bytes = $this->renderer->renderDashboard($telemetry, $doc->layoutCols, $theme, LibreNmsBridge::timezone());

            return $this->pngResponse($request, $bytes);
        }

        $updatedTs = $dashboard->updated_at !== null ? $dashboard->updated_at->timestamp : 0;
        $cacheKey = sprintf('grapher:png:%d:%d:%s:%s', $dashboard->id, $updatedTs, $range, $theme);

        /** @var string $bytes */
        $bytes = Cache::flexible($cacheKey, [$ttl, $staleTtl], function () use ($doc, $range, $theme): string {
            $telemetry = $this->aggregator->buildDashboardTelemetry($doc, $range, null, null, time());

            return $this->renderer->renderDashboard($telemetry, $doc->layoutCols, $theme, LibreNmsBridge::timezone());
        });

        return $this->pngResponse($request, $bytes);
    }

    public function panelPng(Request $request, GrapherDashboard $dashboard, int $panel): Response
    {
        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);
        $doc = $dashboard->toDocument();

        $targetPanel = null;
        foreach ($doc->panels as $p) {
            if ($p->id === $panel) {
                $targetPanel = $p;
                break;
            }
        }
        if ($targetPanel === null) {
            abort(404);
        }

        $range = $request->string('range', $doc->defaultTimeframe)->toString();
        $fromRaw = $request->query('from');
        $toRaw = $request->query('to');
        $from = is_numeric($fromRaw) ? (int) $fromRaw : null;
        $to = is_numeric($toRaw) ? (int) $toRaw : null;
        $theme = $this->resolveTheme($request, $doc->theme);
        $width = is_numeric($request->query('w')) ? (int) $request->query('w') : 640;
        $height = is_numeric($request->query('h')) ? (int) $request->query('h') : 310;

        $ttl = max(0, (int) config('grapher.cache_ttl_seconds', 30));
        $staleTtl = max($ttl + 1, (int) config('grapher.cache_stale_seconds', 120));

        if ($ttl === 0 || ($from !== null && $to !== null)) {
            $window = $this->aggregator->resolveRange($range, $from, $to, time());
            $panelData = $this->aggregator->buildPanelTelemetry($targetPanel, $doc, $window['start'], $window['end'], time());
            $bytes = $this->renderer->renderPanel($panelData, $window['range'], $theme, LibreNmsBridge::timezone(), $width, $height);

            return $this->pngResponse($request, $bytes);
        }

        $updatedTs = $dashboard->updated_at !== null ? $dashboard->updated_at->timestamp : 0;
        $cacheKey = sprintf('grapher:png-panel:%d:%d:%d:%s:%s:%dx%d', $dashboard->id, $panel, $updatedTs, $range, $theme, $width, $height);

        /** @var string $bytes */
        $bytes = Cache::flexible($cacheKey, [$ttl, $staleTtl], function () use ($doc, $targetPanel, $range, $theme, $width, $height): string {
            $now = time();
            $window = $this->aggregator->resolveRange($range, null, null, $now);
            $panelData = $this->aggregator->buildPanelTelemetry($targetPanel, $doc, $window['start'], $window['end'], $now);

            return $this->renderer->renderPanel($panelData, $window['range'], $theme, LibreNmsBridge::timezone(), $width, $height);
        });

        return $this->pngResponse($request, $bytes);
    }

    private function resolveTheme(Request $request, string $defaultTheme): string
    {
        $raw = $request->query('theme');
        if (is_string($raw) && in_array($raw, ['dark', 'light'], true)) {
            return $raw;
        }

        return $defaultTheme === 'light' ? 'light' : 'dark';
    }

    private function pngResponse(Request $request, string $bytes): Response
    {
        $etag = '"'.sha1($bytes).'"';
        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=30',
            ]);
        }

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=30',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
