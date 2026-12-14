<?php

declare(strict_types=1);

namespace BadRush\Grapher\Data;

use BadRush\Grapher\Document\CapacityDef;
use BadRush\Grapher\Document\DashboardDocument;
use BadRush\Grapher\Document\PanelDef;
use BadRush\Grapher\Document\ScaleDef;

final class SeriesAggregator
{
    /** @var array<string, int> */
    private const array RANGE_SECONDS = [
        '15m' => 900,
        '1h' => 3600,
        '3h' => 10800,
        '6h' => 21600,
        '12h' => 43200,
        '24h' => 86400,
        '48h' => 172800,
        '3d' => 259200,
        '7d' => 604800,
        '30d' => 2592000,
    ];

    /** @var list<string> */
    private const array OVERLAY_COLORS = [
        '#22c55e',
        '#38bdf8',
        '#f59e0b',
        '#a855f7',
        '#ec4899',
        '#14b8a6',
    ];

    public function __construct(
        private readonly PortRepositoryInterface $ports,
        private readonly RrdSeriesFetcher $rrdFetcher,
        private readonly int $stalenessSeconds = 0,
        private readonly int $maxCustomDays = 31,
        private readonly int $rrdConcurrency = 4,
    ) {}

    /**
     * @return array{start: int, end: int, range: string}
     */
    public function resolveRange(string $range, ?int $from, ?int $to, int $now): array
    {
        if ($from !== null && $to !== null && $to > $from) {
            $maxSpan = max(1, $this->maxCustomDays) * 86400;
            $clampedFrom = max($to - $maxSpan, $from);

            return ['start' => $clampedFrom, 'end' => $to, 'range' => 'custom'];
        }

        $safeRange = array_key_exists($range, self::RANGE_SECONDS) ? $range : '3h';
        $span = self::RANGE_SECONDS[$safeRange];

        return ['start' => $now - $span, 'end' => $now, 'range' => $safeRange];
    }

    /**
     * Pre-fetches all unique ports (1 batched DB query) and deduplicates `rrdtool fetch`
     * across panels sharing the same ports (e.g. Single + Aggregate + Overlay) to minimize I/O.
     *
     * @return array<string, mixed>
     */
    public function buildDashboardTelemetry(
        DashboardDocument $doc,
        string $range,
        ?int $from,
        ?int $to,
        int $now,
        ?int $onlyPanelId = null,
    ): array {
        $window = $this->resolveRange($range, $from, $to, $now);

        $targetPanels = $onlyPanelId !== null
            ? array_values(array_filter(
                $doc->panels,
                static fn (PanelDef $p): bool => $p->id === $onlyPanelId,
            ))
            : $doc->panels;

        $allPortIds = [];
        foreach ($targetPanels as $panel) {
            foreach ($panel->portIds as $pid) {
                $allPortIds[$pid] = $pid;
            }
        }

        $allSnapshots = $allPortIds !== [] ? $this->ports->findMany(array_values($allPortIds)) : [];
        $pathsByPort = [];
        foreach ($allSnapshots as $portId => $snap) {
            $pathsByPort[$portId] = $snap->rrdRelativePath();
        }

        $rawSeriesByPort = $this->rrdFetcher->fetchMany(
            pathsByKey: $pathsByPort,
            start: $window['start'],
            end: $window['end'],
            concurrency: $this->rrdConcurrency,
        );

        $allSeries = [];
        foreach ($allSnapshots as $portId => $snap) {
            $allSeries[$portId] = $rawSeriesByPort[$portId] ?? RrdSeries::empty('Missing RRD series.');
        }

        $panelsData = [];
        foreach ($targetPanels as $panel) {
            $panelsData[] = $this->buildPanelTelemetry(
                panel: $panel,
                doc: $doc,
                start: $window['start'],
                end: $window['end'],
                now: $now,
                preloadedSnapshots: $allSnapshots,
                preloadedSeries: $allSeries,
            );
        }

        return [
            'slug' => $doc->slug,
            'title' => $doc->title,
            'range' => $window['range'],
            'start' => $window['start'],
            'end' => $window['end'],
            'generatedAt' => $now,
            'panels' => $panelsData,
        ];
    }

    /**
     * @param  array<int, PortSnapshot>|null  $preloadedSnapshots
     * @param  array<int, RrdSeries>|null  $preloadedSeries
     * @return array<string, mixed>
     */
    public function buildPanelTelemetry(
        PanelDef $panel,
        DashboardDocument $doc,
        int $start,
        int $end,
        int $now,
        ?array $preloadedSnapshots = null,
        ?array $preloadedSeries = null,
    ): array {
        $snapshots = [];
        if ($preloadedSnapshots !== null) {
            foreach ($panel->portIds as $portId) {
                if (isset($preloadedSnapshots[$portId])) {
                    $snapshots[$portId] = $preloadedSnapshots[$portId];
                }
            }
        } else {
            $snapshots = $this->ports->findMany($panel->portIds);
        }

        $seriesByPort = [];
        foreach ($panel->portIds as $portId) {
            $snap = $snapshots[$portId] ?? null;
            if ($snap === null) {
                continue;
            }

            if ($preloadedSeries !== null && isset($preloadedSeries[$portId])) {
                $seriesByPort[$portId] = $preloadedSeries[$portId];

                continue;
            }

            $seriesByPort[$portId] = $this->rrdFetcher->fetch($snap->rrdRelativePath(), $start, $end);
        }

        $capacityBps = $this->resolveCapacityBps($panel, $snapshots);
        $scale = $doc->findScale($panel->scaleName);

        if ($panel->type === PanelDef::TYPE_OVERLAY) {
            return $this->buildOverlayPanel($panel, $snapshots, $seriesByPort, $capacityBps, $scale, $now);
        }

        return $this->buildCombinedOrSinglePanel($panel, $snapshots, $seriesByPort, $capacityBps, $scale, $now);
    }

    /**
     * @param  array<int, PortSnapshot>  $snapshots
     * @param  array<int, RrdSeries>  $seriesByPort
     * @return array<string, mixed>
     */
    private function buildCombinedOrSinglePanel(
        PanelDef $panel,
        array $snapshots,
        array $seriesByPort,
        float $capacityBps,
        ScaleDef $scale,
        int $now,
    ): array {
        $step = $this->detectStep($seriesByPort);
        $buckets = [];
        $perPortBuckets = [];

        foreach ($seriesByPort as $portId => $series) {
            $snap = $snapshots[$portId] ?? null;
            $isDown = $snap !== null && $snap->isDown();
            $perPortBuckets[$portId] = [];

            foreach ($series->timestamps as $idx => $ts) {
                $bucket = (int) floor($ts / $step) * $step;
                if (! isset($buckets[$bucket])) {
                    $buckets[$bucket] = ['in' => null, 'out' => null];
                }

                $inVal = $series->inBps[$idx] ?? null;
                $outVal = $series->outBps[$idx] ?? null;
                $perPortBuckets[$portId][$bucket] = ['in' => $inVal, 'out' => $outVal];

                if ($inVal !== null) {
                    $buckets[$bucket]['in'] = ($buckets[$bucket]['in'] ?? 0.0) + $inVal;
                }
                if ($outVal !== null) {
                    $buckets[$bucket]['out'] = ($buckets[$bucket]['out'] ?? 0.0) + $outVal;
                }
                if ($isDown && $inVal === null && $outVal === null && $idx === count($series->timestamps) - 1) {
                    $buckets[$bucket]['in'] = ($buckets[$bucket]['in'] ?? 0.0) + 0.0;
                    $buckets[$bucket]['out'] = ($buckets[$bucket]['out'] ?? 0.0) + 0.0;
                }
            }
        }

        ksort($buckets);

        $allDown = $snapshots !== [] && count(array_filter($snapshots, static fn (PortSnapshot $s): bool => $s->isDown())) === count($snapshots);
        $completeTs = $this->resolveCompleteTs($perPortBuckets, $snapshots);
        $staleSeconds = $completeTs !== null ? max(0, $now - $completeTs) : null;
        $isStale = ! $allDown && ($staleSeconds === null || $staleSeconds > $this->staleThreshold($step));

        if (! $isStale && $completeTs !== null) {
            $buckets = array_filter($buckets, static fn (int $ts): bool => $ts <= $completeTs, ARRAY_FILTER_USE_KEY);
        }

        $timestamps = array_keys($buckets);
        $inSeries = array_values(array_map(static fn (array $b): ?float => $b['in'], $buckets));
        $outSeries = array_values(array_map(static fn (array $b): ?float => $b['out'], $buckets));

        $inStats = self::computeStats($inSeries, $isStale);
        $outStats = self::computeStats($outSeries, $isStale);

        $curMax = max($inStats['cur'] ?? 0.0, $outStats['cur'] ?? 0.0);
        $pct = $capacityBps > 0.0 ? min(100.0, ($curMax / $capacityBps) * 100.0) : 0.0;

        $status = $allDown ? 'down' : ($isStale ? 'stale' : 'up');
        $scaleColor = match ($status) {
            'down' => '#ef4444',
            'stale' => '#f59e0b',
            default => $scale->resolveHex($pct),
        };

        $primarySnap = $snapshots !== [] ? reset($snapshots) : null;

        return [
            'id' => $panel->id,
            'title' => $panel->title,
            'iconAssetId' => $panel->iconAssetId,
            'iconUrl' => $panel->iconAssetId !== null ? '/grapher/vendor-icons/'.$panel->iconAssetId : null,
            'type' => $panel->type,
            'yAxisMode' => $panel->yAxisMode,
            'show95th' => $panel->show95th,
            'colSpan' => $panel->colSpan,
            'capacityBps' => $capacityBps,
            'utilizationPct' => round($pct, 1),
            'scaleColor' => $scaleColor,
            'status' => $status,
            'staleMinutes' => $staleSeconds !== null ? (int) max(1, round($staleSeconds / 60)) : null,
            'primaryDeviceId' => $panel->type === PanelDef::TYPE_SINGLE && $primarySnap instanceof PortSnapshot ? $primarySnap->deviceId : null,
            'primaryPortId' => $panel->type === PanelDef::TYPE_SINGLE && $primarySnap instanceof PortSnapshot ? $primarySnap->portId : null,
            'timestamps' => $timestamps,
            'inBps' => $inSeries,
            'outBps' => $outSeries,
            'stats' => [
                'in' => $inStats,
                'out' => $outStats,
            ],
        ];
    }

    /**
     * @param  array<int, PortSnapshot>  $snapshots
     * @param  array<int, RrdSeries>  $seriesByPort
     * @return array<string, mixed>
     */
    private function buildOverlayPanel(
        PanelDef $panel,
        array $snapshots,
        array $seriesByPort,
        float $capacityBps,
        ScaleDef $scale,
        int $now,
    ): array {
        $step = $this->detectStep($seriesByPort);
        $bucketSet = [];
        $perPortBuckets = [];

        foreach ($seriesByPort as $portId => $series) {
            $perPortBuckets[$portId] = [];
            foreach ($series->timestamps as $idx => $ts) {
                $bucket = (int) floor($ts / $step) * $step;
                $bucketSet[$bucket] = true;
                $perPortBuckets[$portId][$bucket] = [
                    'in' => $series->inBps[$idx] ?? null,
                    'out' => $series->outBps[$idx] ?? null,
                ];
            }
        }

        ksort($bucketSet);
        $timestamps = array_keys($bucketSet);

        $allDown = $snapshots !== [] && count(array_filter($snapshots, static fn (PortSnapshot $s): bool => $s->isDown())) === count($snapshots);
        $completeTs = $this->resolveCompleteTs($perPortBuckets, $snapshots);
        $staleSeconds = $completeTs !== null ? max(0, $now - $completeTs) : null;
        $isStale = ! $allDown && ($staleSeconds === null || $staleSeconds > $this->staleThreshold($step));

        if (! $isStale && $completeTs !== null) {
            $timestamps = array_values(array_filter($timestamps, static fn (int $ts): bool => $ts <= $completeTs));
        }

        $overlaySeries = [];
        $maxCur = 0.0;

        $colorIdx = 0;
        foreach ($panel->portIds as $portId) {
            $snap = $snapshots[$portId] ?? null;
            if ($snap === null) {
                continue;
            }
            $color = self::OVERLAY_COLORS[$colorIdx % count(self::OVERLAY_COLORS)];
            $colorIdx++;
            $portMap = $perPortBuckets[$portId] ?? [];

            $dirs = $panel->overlayMetric === PanelDef::METRIC_BOTH ? ['in', 'out'] : [$panel->overlayMetric];
            foreach ($dirs as $dir) {
                $vals = [];
                foreach ($timestamps as $ts) {
                    $pair = $portMap[$ts] ?? null;
                    if ($pair === null) {
                        $vals[] = null;

                        continue;
                    }
                    $v = match ($dir) {
                        PanelDef::METRIC_OUT => $pair['out'],
                        PanelDef::METRIC_TOTAL => ($pair['in'] !== null || $pair['out'] !== null)
                            ? (($pair['in'] ?? 0.0) + ($pair['out'] ?? 0.0))
                            : null,
                        default => $pair['in'],
                    };
                    $vals[] = $v;
                }

                $tailMissing = $isStale || ($vals !== [] && $vals[count($vals) - 1] === null);
                $stats = self::computeStats($vals, $tailMissing);
                $maxCur = max($maxCur, $stats['cur'] ?? 0.0);

                $baseLabel = $snap->label !== '' ? $snap->label : "Port #{$portId}";
                $label = $panel->overlayMetric === PanelDef::METRIC_BOTH
                    ? $baseLabel.' '.($dir === 'in' ? 'In' : 'Out')
                    : $baseLabel;

                $overlaySeries[] = [
                    'portId' => $portId,
                    'label' => $label,
                    'color' => $color,
                    'dashed' => $panel->overlayMetric === PanelDef::METRIC_BOTH && $dir === 'out',
                    'values' => $vals,
                    'stats' => $stats,
                ];
            }
        }

        $pct = $capacityBps > 0.0 ? min(100.0, ($maxCur / $capacityBps) * 100.0) : 0.0;
        $status = $allDown ? 'down' : ($isStale ? 'stale' : 'up');
        $scaleColor = match ($status) {
            'down' => '#ef4444',
            'stale' => '#f59e0b',
            default => $scale->resolveHex($pct),
        };

        return [
            'id' => $panel->id,
            'title' => $panel->title,
            'iconAssetId' => $panel->iconAssetId,
            'iconUrl' => $panel->iconAssetId !== null ? '/grapher/vendor-icons/'.$panel->iconAssetId : null,
            'type' => $panel->type,
            'overlayMetric' => $panel->overlayMetric,
            'yAxisMode' => $panel->yAxisMode,
            'show95th' => false,
            'colSpan' => $panel->colSpan,
            'capacityBps' => $capacityBps,
            'utilizationPct' => round($pct, 1),
            'scaleColor' => $scaleColor,
            'status' => $status,
            'staleMinutes' => $isStale && $staleSeconds !== null ? (int) max(1, round($staleSeconds / 60)) : null,
            'timestamps' => $timestamps,
            'overlaySeries' => $overlaySeries,
        ];
    }

    /**
     * @param  array<int, PortSnapshot>  $snapshots
     */
    private function resolveCapacityBps(PanelDef $panel, array $snapshots): float
    {
        if ($panel->capacity->source === CapacityDef::SOURCE_MANUAL) {
            return $panel->capacity->bps;
        }

        if ($snapshots === []) {
            return $panel->capacity->bps;
        }

        if ($panel->type === PanelDef::TYPE_OVERLAY) {
            $maxSpeed = 0.0;
            foreach ($snapshots as $snap) {
                $maxSpeed = max($maxSpeed, $snap->speedBps);
            }

            return $maxSpeed > 0.0 ? $maxSpeed : $panel->capacity->bps;
        }

        $sum = 0.0;
        foreach ($snapshots as $snap) {
            $sum += $snap->speedBps;
        }

        return $sum > 0.0 ? $sum : $panel->capacity->bps;
    }

    private function staleThreshold(int $step): int
    {
        return $this->stalenessSeconds > 0 ? $this->stalenessSeconds : (2 * max(60, $step)) + 60;
    }

    /**
     * Find the latest bucket timestamp where every active (non-down) member port has a valid sample.
     *
     * @param  array<int, array<int, array{in: float|null, out: float|null}>>  $perPortBuckets
     * @param  array<int, PortSnapshot>  $snapshots
     */
    private function resolveCompleteTs(array $perPortBuckets, array $snapshots): ?int
    {
        $completeTs = null;

        foreach ($perPortBuckets as $portId => $buckets) {
            $snap = $snapshots[$portId] ?? null;
            if ($snap !== null && $snap->isDown()) {
                continue;
            }

            $lastValid = null;
            foreach (array_reverse($buckets, true) as $ts => $pair) {
                if ($pair['in'] !== null || $pair['out'] !== null) {
                    $lastValid = $ts;
                    break;
                }
            }

            if ($lastValid === null) {
                return null;
            }

            $completeTs = $completeTs === null ? $lastValid : min($completeTs, $lastValid);
        }

        return $completeTs;
    }

    /**
     * @param  array<int, RrdSeries>  $seriesByPort
     */
    private function detectStep(array $seriesByPort): int
    {
        foreach ($seriesByPort as $series) {
            if ($series->stepSeconds > 0) {
                return $series->stepSeconds;
            }
        }

        return 60;
    }

    /**
     * @param  list<float|null>  $values
     * @return array{cur: float|null, last: float, avg: float, max: float, p95: float}
     */
    public static function computeStats(array $values, bool $tailMissing = false): array
    {
        $valid = array_values(array_filter($values, static fn (?float $v): bool => $v !== null));
        if ($valid === []) {
            return [
                'cur' => $tailMissing ? null : 0.0,
                'last' => 0.0,
                'avg' => 0.0,
                'max' => 0.0,
                'p95' => 0.0,
            ];
        }

        $last = $valid[count($valid) - 1];
        $avg = array_sum($valid) / count($valid);
        $max = max($valid);
        $sorted = $valid;
        sort($sorted, SORT_NUMERIC);
        $p95Idx = min(count($sorted) - 1, (int) floor(0.95 * (count($sorted) - 1)));

        return [
            'cur' => $tailMissing ? null : $last,
            'last' => $last,
            'avg' => $avg,
            'max' => $max,
            'p95' => $sorted[$p95Idx],
        ];
    }
}
