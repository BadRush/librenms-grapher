<?php

declare(strict_types=1);

namespace BadRush\Grapher\Render;

use BadRush\Grapher\Services\AssetStorageService;
use BadRush\Grapher\Support\GraphPalette;
use DateTimeImmutable;
use DateTimeZone;
use GdImage;
use RuntimeException;

/**
 * Server-side GD PNG renderer for NOC TV dashboards and individual panel cards.
 * Mirrors the visual design of `GraphCard.vue` and `pngExport.ts` in both Dark and Light themes.
 */
final class GdPngRenderer
{
    /** @var array<string, int> */
    private const array TICK_INTERVAL_SEC = [
        '15m' => 300,
        '1h' => 600,
        '3h' => 1800,
        '6h' => 3600,
        '12h' => 7200,
        '24h' => 14400,
        '48h' => 28800,
        '3d' => 28800,
        '7d' => 86400,
        '30d' => 432000,
    ];

    public function __construct(
        private readonly AssetStorageService $assets,
    ) {}

    /**
     * @param  array<string, mixed>  $telemetry
     */
    public function renderDashboard(
        array $telemetry,
        int $layoutCols,
        string $theme,
        string $timezone,
        string $colorPalette = GraphPalette::DEFAULT_PALETTE,
        ?string $customInColor = null,
        ?string $customOutColor = null,
        string $graphStyle = GraphPalette::DEFAULT_STYLE,
        string $curveMode = GraphPalette::DEFAULT_CURVE,
        string $lineWidth = GraphPalette::DEFAULT_LINE_WIDTH,
    ): string {
        $cols = max(1, min(4, $layoutCols));
        /** @var list<array<string, mixed>> $panels */
        $panels = is_array($telemetry['panels'] ?? null) ? $telemetry['panels'] : [];
        $title = is_string($telemetry['title'] ?? null) ? $telemetry['title'] : 'LibreNMS Grapher';
        $rangeLabel = is_string($telemetry['range'] ?? null) ? $telemetry['range'] : '3h';
        $generatedAt = is_numeric($telemetry['generatedAt'] ?? null) ? (int) $telemetry['generatedAt'] : time();

        $pad = 14;
        $gap = 12;
        $topbarH = 44;
        $cardW = $cols >= 3 ? 520 : 600;
        $cardH = 290;
        $totalW = ($pad * 2) + ($cols * $cardW) + (($cols - 1) * $gap);

        // Compute grid placements respecting colSpan
        /** @var list<array{panel: array<string, mixed>, x: int, y: int, w: int, h: int}> $placed */
        $placed = [];
        $curCol = 0;
        $curRow = 0;
        foreach ($panels as $panel) {
            $span = max(1, min($cols, (int) ($panel['colSpan'] ?? 1)));
            if ($curCol + $span > $cols) {
                $curCol = 0;
                $curRow++;
            }
            $px = $pad + ($curCol * ($cardW + $gap));
            $py = $topbarH + $pad + ($curRow * ($cardH + $gap));
            $pw = ($span * $cardW) + (($span - 1) * $gap);
            $placed[] = ['panel' => $panel, 'x' => $px, 'y' => $py, 'w' => $pw, 'h' => $cardH];
            $curCol += $span;
            if ($curCol >= $cols) {
                $curCol = 0;
                $curRow++;
            }
        }
        $totalRows = $placed === [] ? 1 : ($curCol === 0 ? $curRow : $curRow + 1);
        $totalH = $topbarH + ($pad * 2) + ($totalRows * $cardH) + (max(0, $totalRows - 1) * $gap);

        $img = $this->createCanvas($totalW, $totalH);
        $pal = $this->palette($img, $theme, $colorPalette, $customInColor, $customOutColor);

        imagefilledrectangle($img, 0, 0, $totalW - 1, $totalH - 1, $pal['bg']);
        imagefilledrectangle($img, 0, 0, $totalW - 1, $topbarH - 1, $pal['card']);
        imageline($img, 0, $topbarH - 1, $totalW - 1, $topbarH - 1, $pal['border']);

        $this->drawText($img, 11.0, $pad, 27, $pal['fg'], $title.' · '.$rangeLabel, bold: true);
        $clockStr = $this->formatClock($generatedAt, $timezone);
        $this->drawTextRight($img, 9.5, $totalW - $pad, 27, $pal['muted'], $clockStr, bold: false);

        $normStyle = GraphPalette::normalizeStyle($graphStyle);
        $normCurve = GraphPalette::normalizeCurve($curveMode);
        $normLine = GraphPalette::normalizeLineWidth($lineWidth);

        foreach ($placed as $item) {
            $this->drawCard(
                $img,
                $pal,
                $item['panel'],
                $rangeLabel,
                $theme,
                $timezone,
                $item['x'],
                $item['y'],
                $item['w'],
                $item['h'],
                $normStyle,
                $normCurve,
                $normLine,
            );
        }

        return $this->exportPng($img);
    }

    /**
     * @param  array<string, mixed>  $panel
     */
    public function renderPanel(
        array $panel,
        string $rangeLabel,
        string $theme,
        string $timezone,
        int $width = 640,
        int $height = 310,
        string $colorPalette = GraphPalette::DEFAULT_PALETTE,
        ?string $customInColor = null,
        ?string $customOutColor = null,
        string $graphStyle = GraphPalette::DEFAULT_STYLE,
        string $curveMode = GraphPalette::DEFAULT_CURVE,
        string $lineWidth = GraphPalette::DEFAULT_LINE_WIDTH,
    ): string {
        $w = max(320, min(1600, $width));
        $h = max(200, min(900, $height));
        $img = $this->createCanvas($w, $h);
        $pal = $this->palette($img, $theme, $colorPalette, $customInColor, $customOutColor);

        imagefilledrectangle($img, 0, 0, $w - 1, $h - 1, $pal['bg']);
        $this->drawCard(
            $img,
            $pal,
            $panel,
            $rangeLabel,
            $theme,
            $timezone,
            0,
            0,
            $w,
            $h,
            GraphPalette::normalizeStyle($graphStyle),
            GraphPalette::normalizeCurve($curveMode),
            GraphPalette::normalizeLineWidth($lineWidth),
        );

        return $this->exportPng($img);
    }

    /**
     * @param  array{
     *     bg: int,
     *     card: int,
     *     border: int,
     *     fg: int,
     *     muted: int,
     *     grid: int,
     *     inLine: int,
     *     outLine: int,
     *     p95Line: int,
     *     inRgb: array{0: int, 1: int, 2: int},
     *     outRgb: array{0: int, 1: int, 2: int},
     *     red: int,
     *     amber: int,
     *     gapFill: int
     * }  $pal
     * @param  array<string, mixed>  $panel
     */
    private function drawCard(
        GdImage $img,
        array $pal,
        array $panel,
        string $rangeLabel,
        string $theme,
        string $timezone,
        int $ox,
        int $oy,
        int $w,
        int $h,
        string $graphStyle,
        string $curveMode,
        string $lineWidth,
    ): void {
        $status = is_string($panel['status'] ?? null) ? $panel['status'] : 'up';
        $scaleHex = is_string($panel['scaleColor'] ?? null) ? $panel['scaleColor'] : '#22c55e';
        $scaleColor = $this->allocHex($img, $scaleHex, $pal['inLine']);
        $frameColor = match ($status) {
            'down' => $pal['red'],
            'stale', 'offline' => $pal['amber'],
            default => $pal['border'],
        };

        imagefilledrectangle($img, $ox, $oy, $ox + $w - 1, $oy + $h - 1, $pal['card']);
        imagerectangle($img, $ox, $oy, $ox + $w - 1, $oy + $h - 1, $frameColor);
        imagefilledrectangle($img, $ox, $oy, $ox + $w - 1, $oy + 2, $scaleColor);

        // Header: optional aspect-preserving vendor icon pill + title | capacity & status
        $titleX = $ox + 14;
        $iconAssetId = is_numeric($panel['iconAssetId'] ?? null) ? (int) $panel['iconAssetId'] : 0;
        if ($iconAssetId > 0) {
            $iconPath = $this->assets->resolveLocalPathById($iconAssetId);
            if ($iconPath !== null) {
                $pillW = $this->compositeVendorIcon($img, $iconPath, $titleX, $oy + 12, 44, 16);
                if ($pillW > 0) {
                    $titleX += $pillW + 8;
                }
            }
        }

        $title = is_string($panel['title'] ?? null) ? $panel['title'] : 'Untitled';
        $this->drawText($img, 10.0, $titleX, $oy + 27, $pal['fg'], $this->truncate($title, 34), bold: true);

        $capBps = is_numeric($panel['capacityBps'] ?? null) ? (float) $panel['capacityBps'] : 1_000_000_000.0;
        $capLabel = $this->formatCapacity($capBps);
        $pct = is_numeric($panel['utilizationPct'] ?? null) ? (float) $panel['utilizationPct'] : 0.0;
        $staleMin = is_numeric($panel['staleMinutes'] ?? null) ? (int) $panel['staleMinutes'] : 1;

        $headerRight = match ($status) {
            'down' => "DEVICE DOWN · 0% · {$rangeLabel}",
            'offline' => "{$capLabel} · OFFLINE · {$rangeLabel}",
            'stale' => "{$capLabel} · STALE {$staleMin}m · {$rangeLabel}",
            default => sprintf('%s · %.1f%% · %s', $capLabel, $pct, $rangeLabel),
        };
        $this->drawTextRight($img, 9.5, $ox + $w - 14, $oy + 27, $scaleColor, $headerRight, bold: true);

        $headerH = 42;
        $footerH = 50;
        imageline($img, $ox, $oy + $headerH, $ox + $w - 1, $oy + $headerH, $pal['border']);

        // Plot Area
        $padL = $ox + 56;
        $padR = $ox + $w - 14;
        $padT = $oy + $headerH + 10;
        $padB = $oy + $h - $footerH - 22;
        $plotW = max(60, $padR - $padL);
        $plotH = max(50, $padB - $padT);

        /** @var list<int> $ts */
        $ts = is_array($panel['timestamps'] ?? null) ? array_values($panel['timestamps']) : [];
        /** @var list<array<string, mixed>>|null $overlaySeries */
        $overlaySeries = is_array($panel['overlaySeries'] ?? null) ? $panel['overlaySeries'] : null;
        /** @var list<float|null> $inArr */
        $inArr = is_array($panel['inBps'] ?? null) ? $panel['inBps'] : [];
        /** @var list<float|null> $outArr */
        $outArr = is_array($panel['outBps'] ?? null) ? $panel['outBps'] : [];

        if (count($ts) >= 2) {
            $mirrored = $overlaySeries === null && $graphStyle === 'mirrored';
            $rawMax = 1_000_000.0;
            $rawMaxIn = 1_000_000.0;
            $rawMaxOut = 1_000_000.0;

            if ($overlaySeries !== null) {
                foreach ($overlaySeries as $s) {
                    $vals = is_array($s['values'] ?? null) ? $s['values'] : [];
                    foreach ($vals as $v) {
                        if (is_numeric($v) && (float) $v > $rawMax) {
                            $rawMax = (float) $v;
                        }
                    }
                }
            } else {
                foreach ($inArr as $v) {
                    if (is_numeric($v) && (float) $v > $rawMaxIn) {
                        $rawMaxIn = (float) $v;
                    }
                }
                foreach ($outArr as $v) {
                    if (is_numeric($v) && (float) $v > $rawMaxOut) {
                        $rawMaxOut = (float) $v;
                    }
                }
                $rawMax = max($rawMaxIn, $rawMaxOut);
            }

            $yAxisMode = is_string($panel['yAxisMode'] ?? null) ? $panel['yAxisMode'] : 'auto';
            if ($mirrored) {
                $yMax = ($yAxisMode === 'capacity' && $capBps > 0.0)
                    ? $capBps
                    : max(1_000_000.0, $rawMaxIn * 1.15);
                $yMin = ($yAxisMode === 'capacity' && $capBps > 0.0)
                    ? -$capBps
                    : -max($yMax * 0.25, $rawMaxOut * 1.15);
            } else {
                $yMax = ($yAxisMode === 'capacity' && $capBps > 0.0)
                    ? $capBps
                    : max(1_000_000.0, $rawMax * 1.15);
                $yMin = 0.0;
            }
            $ySpan = max(1.0, $yMax - $yMin);

            $count = count($ts);
            $xFor = static fn (int $i): int => (int) round($padL + ($i / ($count - 1)) * $plotW);
            $yFor = static fn (float $bps): int => (int) round($padT + $plotH - ((min($yMax, max($yMin, $bps)) - $yMin) / $ySpan) * $plotH);

            // Y grid & labels (always positive absolute labels even in mirrored mode)
            $yTicks = $mirrored
                ? [$yMin, $yMin / 2.0, 0.0, $yMax / 2.0, $yMax]
                : [0.0, $yMax * 0.25, $yMax * 0.5, $yMax * 0.75, $yMax];
            foreach ($yTicks as $val) {
                $gy = $yFor($val);
                imageline($img, $padL, $gy, $padR, $gy, $pal['grid']);
                $this->drawTextRight($img, 8.0, $padL - 6, $gy + 4, $pal['muted'], $this->formatBps(abs($val)), bold: false);
            }

            // X grid & round timezone-aligned labels
            $minTs = $ts[0];
            $maxTs = $ts[$count - 1];
            $spanTs = max(1, $maxTs - $minTs);
            $splits = $this->computeTimeSplits($minTs, $maxTs, $rangeLabel, $timezone);
            foreach ($splits as $splitTs) {
                $gx = (int) round($padL + (($splitTs - $minTs) / $spanTs) * $plotW);
                if ($gx < $padL || $gx > $padR) {
                    continue;
                }
                imageline($img, $gx, $padT, $gx, $padB, $pal['grid']);
                $labelX = max($padL + 16, min($padR - 18, $gx));
                $this->drawTextCenter($img, 8.0, $labelX, $padB + 14, $pal['muted'], $this->formatAxisTick($splitTs, $rangeLabel, $timezone));
            }

            // NaN gap bands
            $gapSample = $overlaySeries !== null
                ? (is_array($overlaySeries[0]['values'] ?? null) ? array_values($overlaySeries[0]['values']) : [])
                : $inArr;
            $gaps = $this->computeNanGaps($count, $gapSample);
            foreach ($gaps as [$gs, $ge]) {
                $gx1 = $xFor(max(0, $gs - 1));
                $gx2 = max($gx1 + 3, $xFor(min($count - 1, $ge)));
                imagefilledrectangle($img, $gx1, $padT, $gx2, $padB, $pal['gapFill']);
            }

            // Series curves
            if ($overlaySeries !== null) {
                foreach ($overlaySeries as $s) {
                    $vals = is_array($s['values'] ?? null) ? array_values($s['values']) : [];
                    $colHex = is_string($s['color'] ?? null) ? $s['color'] : '#22c55e';
                    $col = $this->allocHex($img, $colHex, $pal['inLine']);
                    $dashed = (bool) ($s['dashed'] ?? false);
                    $this->drawPolyline($img, $vals, $xFor, $yFor, $col, $dashed);
                }
            } else {
                $this->drawInOutSeries(
                    $img,
                    $pal,
                    $count,
                    $inArr,
                    $outArr,
                    $xFor,
                    $yFor,
                    $padL,
                    $padR,
                    $padT,
                    $padB,
                    $theme === 'light',
                    $graphStyle,
                    $curveMode,
                    $lineWidth,
                );

                $show95th = (bool) ($panel['show95th'] ?? false);
                if ($show95th && is_array($panel['stats']['in'] ?? null)) {
                    $p95 = is_numeric($panel['stats']['in']['p95'] ?? null) ? (float) $panel['stats']['in']['p95'] : 0.0;
                    $y95 = $yFor($p95);
                    if ($y95 >= $padT && $y95 <= $padB) {
                        $this->drawDashedHLine($img, $padL, $padR, $y95, $pal['p95Line']);
                    }
                }
            }
        }

        // Footer
        $footY = $oy + $h - $footerH;
        imageline($img, $ox, $footY, $ox + $w - 1, $footY, $pal['border']);

        if ($overlaySeries !== null) {
            foreach (array_slice($overlaySeries, 0, 4) as $idx => $s) {
                $colIdx = $idx % 2;
                $rowIdx = (int) floor($idx / 2);
                $fx = $ox + ($colIdx === 0 ? 14 : (int) round($w * 0.52));
                $fy = $footY + ($rowIdx === 0 ? 18 : 38);
                $colHex = is_string($s['color'] ?? null) ? $s['color'] : '#22c55e';
                $col = $this->allocHex($img, $colHex, $pal['inLine']);
                imagefilledrectangle($img, $fx, $fy - 8, $fx + 8, $fy, $col);
                $lbl = is_string($s['label'] ?? null) ? $this->truncate($s['label'], 16) : 'Port';
                $curVal = is_numeric($s['stats']['cur'] ?? null) ? $this->formatBps((float) $s['stats']['cur']) : '--';
                $this->drawText($img, 8.5, $fx + 13, $fy, $pal['fg'], $lbl.'  '.$curVal, bold: false);
            }
        } elseif (is_array($panel['stats'] ?? null)) {
            $inStats = is_array($panel['stats']['in'] ?? null) ? $panel['stats']['in'] : [];
            $outStats = is_array($panel['stats']['out'] ?? null) ? $panel['stats']['out'] : [];
            $show95th = (bool) ($panel['show95th'] ?? false);

            $this->drawText($img, 8.5, $ox + 14, $footY + 19, $pal['inLine'], 'IN', bold: true);
            $this->drawText($img, 8.5, $ox + 14, $footY + 39, $pal['outLine'], 'OUT', bold: true);

            $cols = $show95th
                ? [
                    ['Cur', $inStats['cur'] ?? null, $outStats['cur'] ?? null, 0.12],
                    ['Avg', $inStats['avg'] ?? null, $outStats['avg'] ?? null, 0.34],
                    ['Max', $inStats['max'] ?? null, $outStats['max'] ?? null, 0.56],
                    ['95th', $inStats['p95'] ?? null, $outStats['p95'] ?? null, 0.78],
                ]
                : [
                    ['Cur', $inStats['cur'] ?? null, $outStats['cur'] ?? null, 0.14],
                    ['Avg', $inStats['avg'] ?? null, $outStats['avg'] ?? null, 0.42],
                    ['Max', $inStats['max'] ?? null, $outStats['max'] ?? null, 0.70],
                ];

            foreach ($cols as [$lbl, $inV, $outV, $ratio]) {
                $cx = $ox + (int) round($w * $ratio);
                $inStr = is_numeric($inV) ? $this->formatBps((float) $inV) : '--';
                $outStr = is_numeric($outV) ? $this->formatBps((float) $outV) : '--';
                $this->drawText($img, 8.5, $cx, $footY + 19, $pal['muted'], $lbl, bold: false);
                $this->drawText($img, 8.5, $cx + 34, $footY + 19, $pal['fg'], $inStr, bold: true);
                $this->drawText($img, 8.5, $cx, $footY + 39, $pal['muted'], $lbl, bold: false);
                $this->drawText($img, 8.5, $cx + 34, $footY + 39, $pal['fg'], $outStr, bold: true);
            }
        }
    }

    /**
     * Draw smooth monotone-clamped IN & OUT curves with soft vertical gradient fades
     * so overlapping/crossing regions blend naturally without vertical color seams.
     *
     * @param  array<string, mixed>  $pal
     * @param  list<float|null>  $inArr
     * @param  list<float|null>  $outArr
     * @param  callable(int): int  $xFor
     * @param  callable(float): int  $yFor
     */
    private function drawInOutSeries(
        GdImage $img,
        array $pal,
        int $count,
        array $inArr,
        array $outArr,
        callable $xFor,
        callable $yFor,
        int $padL,
        int $padR,
        int $padT,
        int $padB,
        bool $isLight,
        string $graphStyle,
        string $curveMode,
        string $lineWidth,
    ): void {
        $yZero = $yFor(0.0);
        $smooth = $curveMode !== 'linear';
        $mirrored = $graphStyle === 'mirrored';
        $fillIn = in_array($graphStyle, ['gradient', 'in-fill-out-line', 'mirrored'], true);
        $fillOut = in_array($graphStyle, ['gradient', 'mirrored'], true);
        $thickness = GraphPalette::gdLineThickness($lineWidth);

        /**
         * @param  list<array{0: float, 1: float}>  $pts
         * @return list<array{0: int, 1: int}>
         */
        $sampleCurve = static function (array $pts) use ($smooth): array {
            $n = count($pts);
            if ($n < 2) {
                return [];
            }
            if (! $smooth || $n < 3) {
                $linear = [];
                foreach ($pts as [$px, $py]) {
                    $linear[] = [(int) round($px), (int) round($py)];
                }

                return $linear;
            }
            $out = [[(int) round($pts[0][0]), (int) round($pts[0][1])]];
            $steps = 4;
            for ($i = 0; $i < $n - 1; $i++) {
                $p0 = $pts[max(0, $i - 1)];
                $p1 = $pts[$i];
                $p2 = $pts[$i + 1];
                $p3 = $pts[min($n - 1, $i + 2)];

                $tension = 0.22;
                $cp1x = $p1[0] + (($p2[0] - $p0[0]) * $tension);
                $cp1y = $p1[1] + (($p2[1] - $p0[1]) * $tension);
                $cp2x = $p2[0] - (($p3[0] - $p1[0]) * $tension);
                $cp2y = $p2[1] - (($p3[1] - $p1[1]) * $tension);

                $minY = min($p1[1], $p2[1]);
                $maxY = max($p1[1], $p2[1]);
                $cp1y = max($minY, min($maxY, $cp1y));
                $cp2y = max($minY, min($maxY, $cp2y));

                for ($s = 1; $s <= $steps; $s++) {
                    $t = $s / $steps;
                    $mt = 1.0 - $t;
                    $bx = ($mt * $mt * $mt * $p1[0])
                        + (3.0 * $mt * $mt * $t * $cp1x)
                        + (3.0 * $mt * $t * $t * $cp2x)
                        + ($t * $t * $t * $p2[0]);
                    $by = ($mt * $mt * $mt * $p1[1])
                        + (3.0 * $mt * $mt * $t * $cp1y)
                        + (3.0 * $mt * $t * $t * $cp2y)
                        + ($t * $t * $t * $p2[1]);
                    $out[] = [(int) round($bx), (int) round($by)];
                }
            }

            return $out;
        };

        /**
         * @param  list<float|null>  $arr
         * @param  array{0: int, 1: int, 2: int}  $rgb
         */
        $renderSeries = function (
            array $arr,
            array $rgb,
            int $lineColor,
            bool $withFill,
            bool $downward,
            float $topOpacity,
            float $botOpacity,
            int $strokeThickness,
        ) use (
            $img,
            $count,
            $xFor,
            $yFor,
            $yZero,
            $padL,
            $padR,
            $padT,
            $padB,
            $sampleCurve,
        ): void {
            /** @var list<list<array{0: float, 1: float}>> $segments */
            $segments = [];
            /** @var list<array{0: float, 1: float}> $cur */
            $cur = [];
            for ($i = 0; $i < $count; $i++) {
                $raw = $arr[$i] ?? null;
                if (is_numeric($raw)) {
                    $val = max(0.0, (float) $raw);
                    $cur[] = [(float) $xFor($i), (float) $yFor($downward ? -$val : $val)];
                } elseif ($cur !== []) {
                    if (count($cur) >= 2) {
                        $segments[] = $cur;
                    }
                    $cur = [];
                }
            }
            if (count($cur) >= 2) {
                $segments[] = $cur;
            }

            if ($segments === []) {
                return;
            }

            $strips = 20;
            $imgW = imagesx($img);
            $imgH = imagesy($img);

            if ($withFill) {
                foreach ($segments as $rawSeg) {
                    $pts = $sampleCurve($rawSeg);
                    $sn = count($pts);
                    if ($sn < 2) {
                        continue;
                    }

                    $extremeY = $yZero;
                    $poly = [$pts[0][0], $yZero];
                    foreach ($pts as [$sx, $sy]) {
                        if ($downward ? ($sy > $extremeY) : ($sy < $extremeY)) {
                            $extremeY = $sy;
                        }
                        $poly[] = $sx;
                        $poly[] = $sy;
                    }
                    $poly[] = $pts[$sn - 1][0];
                    $poly[] = $yZero;

                    $startY = $downward ? $yZero : max($padT, $extremeY);
                    $endY = $downward ? min($padB, $extremeY) : $yZero;
                    $spanY = max(1, $endY - $startY);
                    for ($k = 0; $k < $strips; $k++) {
                        $sy1 = $startY + (int) floor(($spanY * $k) / $strips);
                        $sy2 = $k === $strips - 1
                            ? $endY
                            : $startY + (int) floor(($spanY * ($k + 1)) / $strips) - 1;
                        if ($sy2 < $sy1) {
                            continue;
                        }
                        $ratio = $k / max(1, $strips - 1);
                        // Upward: top is strong, bottom (yZero) is soft; Downward: yZero is soft, bottom extreme is strong
                        $op = $downward
                            ? ($botOpacity + (($topOpacity - $botOpacity) * $ratio))
                            : ($topOpacity + (($botOpacity - $topOpacity) * $ratio));
                        $alpha = (int) round(127.0 * (1.0 - max(0.0, min(1.0, $op))));
                        $fillCol = $this->allocRgba($img, $rgb[0], $rgb[1], $rgb[2], $alpha);
                        imagesetclip($img, $padL, $sy1, $padR, $sy2);
                        imagefilledpolygon($img, $poly, $fillCol);
                    }
                    imagesetclip($img, 0, 0, $imgW - 1, $imgH - 1);
                }
            }

            // Crisp non-neon stroke on top
            imagesetclip($img, $padL, $padT, $padR, $padB);
            imagesetthickness($img, $strokeThickness);
            foreach ($segments as $rawSeg) {
                $pts = $sampleCurve($rawSeg);
                $sn = count($pts);
                for ($i = 0; $i < $sn - 1; $i++) {
                    imageline($img, $pts[$i][0], $pts[$i][1], $pts[$i + 1][0], $pts[$i + 1][1], $lineColor);
                }
            }
            imagesetthickness($img, 1);
            imagesetclip($img, 0, 0, $imgW - 1, $imgH - 1);
        };

        /** @var array{0: int, 1: int, 2: int} $inRgb */
        $inRgb = $pal['inRgb'];
        /** @var array{0: int, 1: int, 2: int} $outRgb */
        $outRgb = $pal['outRgb'];
        /** @var int $inLine */
        $inLine = $pal['inLine'];
        /** @var int $outLine */
        $outLine = $pal['outLine'];

        $renderSeries($inArr, $inRgb, $inLine, $fillIn, false, $isLight ? 0.30 : 0.38, $isLight ? 0.04 : 0.05, $thickness);
        $renderSeries($outArr, $outRgb, $outLine, $fillOut, $mirrored, $isLight ? 0.35 : 0.44, $isLight ? 0.06 : 0.08, $thickness);

        if ($mirrored) {
            $baseCol = $this->allocRgba($img, $isLight ? 15 : 148, $isLight ? 23 : 163, $isLight ? 42 : 184, $isLight ? 92 : 82);
            imageline($img, $padL, $yZero, $padR, $yZero, $baseCol);
        }
    }

    /**
     * @param  list<mixed>  $vals
     * @param  callable(int): int  $xFor
     * @param  callable(float): int  $yFor
     */
    private function drawPolyline(
        GdImage $img,
        array $vals,
        callable $xFor,
        callable $yFor,
        int $color,
        bool $dashed,
    ): void {
        imagesetthickness($img, 2);
        if ($dashed) {
            imagesetstyle($img, [$color, $color, $color, IMG_COLOR_TRANSPARENT, IMG_COLOR_TRANSPARENT]);
        }
        $drawColor = $dashed ? IMG_COLOR_STYLED : $color;

        $count = count($vals);
        for ($i = 0; $i < $count - 1; $i++) {
            if (! is_numeric($vals[$i] ?? null) || ! is_numeric($vals[$i + 1] ?? null)) {
                continue;
            }
            imageline(
                $img,
                $xFor($i),
                $yFor((float) $vals[$i]),
                $xFor($i + 1),
                $yFor((float) $vals[$i + 1]),
                $drawColor,
            );
        }
        imagesetthickness($img, 1);
    }

    private function drawDashedHLine(GdImage $img, int $x1, int $x2, int $y, int $color): void
    {
        imagesetstyle($img, [$color, $color, $color, IMG_COLOR_TRANSPARENT, IMG_COLOR_TRANSPARENT]);
        imageline($img, $x1, $y, $x2, $y, IMG_COLOR_STYLED);
    }

    private function compositeVendorIcon(GdImage $dst, string $path, int $x, int $y, int $maxW, int $maxH): int
    {
        $bytes = @file_get_contents($path);
        if (! is_string($bytes) || $bytes === '') {
            return 0;
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return 0;
        }

        $srcW = max(1, imagesx($src));
        $srcH = max(1, imagesy($src));
        $scale = min($maxW / $srcW, $maxH / $srcH);
        $drawW = max(8, (int) round($srcW * $scale));
        $drawH = max(8, (int) round($srcH * $scale));
        $pillW = $drawW + 8;
        $pillH = 20;

        $pillFill = $this->allocRgba($dst, 248, 250, 252, 0);
        $pillBorder = $this->allocRgba($dst, 203, 213, 225, 0);
        imagefilledrectangle($dst, $x, $y, $x + $pillW - 1, $y + $pillH - 1, $pillFill);
        imagerectangle($dst, $x, $y, $x + $pillW - 1, $y + $pillH - 1, $pillBorder);

        imagealphablending($dst, true);
        $drawY = $y + (int) round(($pillH - $drawH) / 2);
        imagecopyresampled($dst, $src, $x + 4, $drawY, 0, 0, $drawW, $drawH, $srcW, $srcH);
        imagedestroy($src);

        return $pillW;
    }

    private function createCanvas(int $w, int $h): GdImage
    {
        $img = imagecreatetruecolor(max(1, $w), max(1, $h));
        if ($img === false) {
            throw new RuntimeException('Failed to create GD image.');
        }
        imagealphablending($img, true);
        imagesavealpha($img, true);

        return $img;
    }

    /**
     * @return array{
     *     bg: int,
     *     card: int,
     *     border: int,
     *     fg: int,
     *     muted: int,
     *     grid: int,
     *     inLine: int,
     *     outLine: int,
     *     p95Line: int,
     *     inRgb: array{0: int, 1: int, 2: int},
     *     outRgb: array{0: int, 1: int, 2: int},
     *     red: int,
     *     amber: int,
     *     gapFill: int
     * }
     */
    private function palette(
        GdImage $img,
        string $theme,
        string $colorPalette = GraphPalette::DEFAULT_PALETTE,
        ?string $customInColor = null,
        ?string $customOutColor = null,
    ): array {
        $isLight = $theme === 'light';
        $hex = GraphPalette::resolveHex($colorPalette, $theme, $customInColor, $customOutColor);
        $inRgb = GraphPalette::hexToRgb($hex['in']);
        $outRgb = GraphPalette::hexToRgb($hex['out']);
        $p95Rgb = GraphPalette::hexToRgb($hex['p95']);

        return [
            'bg' => $this->allocRgba($img, $isLight ? 248 : 15, $isLight ? 250 : 22, $isLight ? 252 : 35, 0),
            'card' => $this->allocRgba($img, $isLight ? 255 : 19, $isLight ? 255 : 27, $isLight ? 255 : 43, 0),
            'border' => $this->allocRgba($img, $isLight ? 203 : 30, $isLight ? 213 : 41, $isLight ? 225 : 59, 0),
            'fg' => $this->allocRgba($img, $isLight ? 15 : 234, $isLight ? 23 : 240, $isLight ? 42 : 248, 0),
            'muted' => $this->allocRgba($img, $isLight ? 71 : 139, $isLight ? 85 : 155, $isLight ? 105 : 180, 0),
            'grid' => $this->allocRgba($img, $isLight ? 15 : 148, $isLight ? 23 : 163, $isLight ? 42 : 184, $isLight ? 116 : 112),
            'inLine' => $this->allocRgba($img, $inRgb[0], $inRgb[1], $inRgb[2], 0),
            'outLine' => $this->allocRgba($img, $outRgb[0], $outRgb[1], $outRgb[2], 0),
            'p95Line' => $this->allocRgba($img, $p95Rgb[0], $p95Rgb[1], $p95Rgb[2], 32),
            'inRgb' => $inRgb,
            'outRgb' => $outRgb,
            'red' => $this->allocRgba($img, 204, 112, 112, 0),
            'amber' => $this->allocRgba($img, 212, 155, 84, 0),
            'gapFill' => $this->allocRgba($img, 212, 155, 84, 110),
        ];
    }

    private function allocRgba(GdImage $img, int $r, int $g, int $b, int $alpha): int
    {
        $col = imagecolorallocatealpha($img, max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)), max(0, min(127, $alpha)));

        return $col === false ? 0 : $col;
    }

    private function allocHex(GdImage $img, string $hex, int $fallback): int
    {
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) !== 6 || ! ctype_xdigit($clean)) {
            return $fallback;
        }

        return $this->allocRgba(
            $img,
            (int) hexdec(substr($clean, 0, 2)),
            (int) hexdec(substr($clean, 2, 2)),
            (int) hexdec(substr($clean, 4, 2)),
            0,
        );
    }

    private function fontPath(bool $bold): ?string
    {
        $file = dirname(__DIR__, 2).'/resources/fonts/'.($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf');

        return is_file($file) ? $file : null;
    }

    private function drawText(GdImage $img, float $size, int $x, int $y, int $color, string $text, bool $bold): void
    {
        $font = $this->fontPath($bold);
        if ($font !== null) {
            imagettftext($img, $size, 0.0, $x, $y, $color, $font, $text);

            return;
        }
        imagestring($img, $bold ? 4 : 3, $x, max(0, $y - 12), $text, $color);
    }

    private function drawTextRight(GdImage $img, float $size, int $rightX, int $y, int $color, string $text, bool $bold): void
    {
        $font = $this->fontPath($bold);
        if ($font !== null) {
            $box = imagettfbbox($size, 0.0, $font, $text);
            $textW = is_array($box) ? abs($box[4] - $box[0]) : (strlen($text) * 7);
            imagettftext($img, $size, 0.0, (int) round($rightX - $textW), $y, $color, $font, $text);

            return;
        }
        $w = strlen($text) * 7;
        imagestring($img, $bold ? 4 : 3, max(0, $rightX - $w), max(0, $y - 12), $text, $color);
    }

    private function drawTextCenter(GdImage $img, float $size, int $centerX, int $y, int $color, string $text): void
    {
        $font = $this->fontPath(false);
        if ($font !== null) {
            $box = imagettfbbox($size, 0.0, $font, $text);
            $textW = is_array($box) ? abs($box[4] - $box[0]) : (strlen($text) * 6);
            imagettftext($img, $size, 0.0, (int) round($centerX - ($textW / 2.0)), $y, $color, $font, $text);

            return;
        }
        $w = strlen($text) * 6;
        imagestring($img, 2, max(0, (int) round($centerX - ($w / 2.0))), max(0, $y - 10), $text, $color);
    }

    private function exportPng(GdImage $img): string
    {
        ob_start();
        imagepng($img, null, 6);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return is_string($bytes) ? $bytes : '';
    }

    /**
     * @return list<int>
     */
    private function computeTimeSplits(int $min, int $max, string $range, string $timezone): array
    {
        if ($max <= $min) {
            return [];
        }
        $interval = self::TICK_INTERVAL_SEC[$range] ?? null;
        if ($interval === null) {
            $span = $max - $min;
            foreach ([300, 600, 1800, 3600, 7200, 14400, 28800, 43200, 86400, 172800, 604800] as $step) {
                if (($span / $step) <= 8) {
                    $interval = $step;
                    break;
                }
            }
            $interval ??= 604800;
        }

        $tz = new DateTimeZone($timezone);
        $offset = $tz->getOffset(new DateTimeImmutable('@'.$min));
        $first = (int) ceil(($min + $offset) / $interval) * $interval - $offset;

        $out = [];
        for ($t = $first; $t <= $max; $t += $interval) {
            $out[] = $t;
        }

        return $out;
    }

    private function formatAxisTick(int $ts, string $range, string $timezone): string
    {
        $dt = (new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone($timezone));
        if ($range === '30d') {
            return $dt->format('d/m');
        }
        if (in_array($range, ['48h', '3d', '7d', 'custom'], true)) {
            return $dt->format('d/m H:i');
        }

        return $dt->format('H:i');
    }

    private function formatClock(int $ts, string $timezone): string
    {
        return (new DateTimeImmutable('@'.$ts))
            ->setTimezone(new DateTimeZone($timezone))
            ->format('d M Y · H:i:s');
    }

    /**
     * @param  list<mixed>  $values
     * @return list<array{0: int, 1: int}>
     */
    private function computeNanGaps(int $count, array $values): array
    {
        $gaps = [];
        $gapStart = null;
        for ($i = 0; $i < $count; $i++) {
            $isNull = ! is_numeric($values[$i] ?? null);
            if ($isNull && $gapStart === null) {
                $gapStart = $i;
            } elseif (! $isNull && $gapStart !== null) {
                $gaps[] = [$gapStart, $i - 1];
                $gapStart = null;
            }
        }
        if ($gapStart !== null) {
            $gaps[] = [$gapStart, $count - 1];
        }

        return $gaps;
    }

    private function formatBps(float $bps): string
    {
        if ($bps <= 0.0) {
            return '0';
        }
        if ($bps >= 1_000_000_000.0) {
            return sprintf('%.2fG', $bps / 1_000_000_000.0);
        }
        if ($bps >= 1_000_000.0) {
            return (string) round($bps / 1_000_000.0).'M';
        }
        if ($bps >= 1_000.0) {
            return (string) round($bps / 1_000.0).'K';
        }

        return (string) round($bps);
    }

    private function formatCapacity(float $bps): string
    {
        if ($bps >= 1_000_000_000.0) {
            $g = round($bps / 1_000_000_000.0, 2);

            return (string) $g.'G';
        }
        if ($bps >= 1_000_000.0) {
            return (string) round($bps / 1_000_000.0).'M';
        }

        return (string) round($bps / 1_000.0).'K';
    }

    private function truncate(string $text, int $maxChars): string
    {
        return mb_strlen($text) > $maxChars ? mb_substr($text, 0, $maxChars - 1).'…' : $text;
    }
}
