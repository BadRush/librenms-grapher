<?php

declare(strict_types=1);

namespace BadRush\Grapher\Render;

use BadRush\Grapher\Services\AssetStorageService;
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
        $pal = $this->palette($img, $theme);

        imagefilledrectangle($img, 0, 0, $totalW - 1, $totalH - 1, $pal['bg']);
        imagefilledrectangle($img, 0, 0, $totalW - 1, $topbarH - 1, $pal['card']);
        imageline($img, 0, $topbarH - 1, $totalW - 1, $topbarH - 1, $pal['border']);

        $this->drawText($img, 11.0, $pad, 27, $pal['fg'], $title.' · '.$rangeLabel, bold: true);
        $clockStr = $this->formatClock($generatedAt, $timezone);
        $this->drawTextRight($img, 9.5, $totalW - $pad, 27, $pal['muted'], $clockStr, bold: false);

        foreach ($placed as $item) {
            $this->drawCard($img, $pal, $item['panel'], $rangeLabel, $theme, $timezone, $item['x'], $item['y'], $item['w'], $item['h']);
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
    ): string {
        $w = max(320, min(1600, $width));
        $h = max(200, min(900, $height));
        $img = $this->createCanvas($w, $h);
        $pal = $this->palette($img, $theme);

        imagefilledrectangle($img, 0, 0, $w - 1, $h - 1, $pal['bg']);
        $this->drawCard($img, $pal, $panel, $rangeLabel, $theme, $timezone, 0, 0, $w, $h);

        return $this->exportPng($img);
    }

    /**
     * @param  array<string, int>  $pal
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
            $rawMax = 1_000_000.0;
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
                    if (is_numeric($v) && (float) $v > $rawMax) {
                        $rawMax = (float) $v;
                    }
                }
                foreach ($outArr as $v) {
                    if (is_numeric($v) && (float) $v > $rawMax) {
                        $rawMax = (float) $v;
                    }
                }
            }

            $yAxisMode = is_string($panel['yAxisMode'] ?? null) ? $panel['yAxisMode'] : 'auto';
            $yMax = ($yAxisMode === 'capacity' && $capBps > 0.0)
                ? $capBps
                : max(1_000_000.0, $rawMax * 1.15);

            $count = count($ts);
            $xFor = static fn (int $i): int => (int) round($padL + ($i / ($count - 1)) * $plotW);
            $yFor = static fn (float $bps): int => (int) round($padT + $plotH - (min($yMax, max(0.0, $bps)) / $yMax) * $plotH);

            // Y grid & labels
            for ($i = 0; $i <= 4; $i++) {
                $val = ($yMax / 4.0) * $i;
                $gy = $yFor($val);
                imageline($img, $padL, $gy, $padR, $gy, $pal['grid']);
                $this->drawTextRight($img, 8.0, $padL - 6, $gy + 4, $pal['muted'], $this->formatBps($val), bold: false);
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
                $this->drawInOutSeries($img, $pal, $count, $inArr, $outArr, $xFor, $yFor);

                $show95th = (bool) ($panel['show95th'] ?? false);
                if ($show95th && is_array($panel['stats']['in'] ?? null)) {
                    $p95 = is_numeric($panel['stats']['in']['p95'] ?? null) ? (float) $panel['stats']['in']['p95'] : 0.0;
                    $y95 = $yFor($p95);
                    if ($y95 >= $padT && $y95 <= $padB) {
                        $this->drawDashedHLine($img, $padL, $padR, $y95, $pal['red']);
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
     * @param  array<string, int>  $pal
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
    ): void {
        $yZero = $yFor(0.0);

        /**
         * Flush one contiguous run (zero vertical seam lines between points) into two
         * non-overlapping polygons: lower [0..min] and upper [min..max].
         *
         * @param  list<array{x: int, in: float, out: float}>  $pts
         */
        $flushRun = static function (array $pts, bool $inOnTop) use ($img, $pal, $yFor, $yZero): void {
            $n = count($pts);
            if ($n < 2) {
                return;
            }

            $lowerPoly = [$pts[0]['x'], $yZero];
            $hasLower = false;
            foreach ($pts as $pt) {
                $lv = $inOnTop ? $pt['out'] : $pt['in'];
                if ($lv > 0.0) {
                    $hasLower = true;
                }
                $lowerPoly[] = $pt['x'];
                $lowerPoly[] = $yFor($lv);
            }
            $lowerPoly[] = $pts[$n - 1]['x'];
            $lowerPoly[] = $yZero;
            if ($hasLower) {
                imagefilledpolygon($img, $lowerPoly, $inOnTop ? $pal['outFill'] : $pal['inFill']);
            }

            $upperPoly = [];
            foreach ($pts as $pt) {
                $upperPoly[] = $pt['x'];
                $upperPoly[] = $yFor($inOnTop ? $pt['in'] : $pt['out']);
            }
            for ($k = $n - 1; $k >= 0; $k--) {
                $upperPoly[] = $pts[$k]['x'];
                $upperPoly[] = $yFor($inOnTop ? $pts[$k]['out'] : $pts[$k]['in']);
            }
            imagefilledpolygon($img, $upperPoly, $inOnTop ? $pal['inFill'] : $pal['outFill']);
        };

        // Pass 1: Dual-Solid Split-Band contiguous polygons (seamless alpha, smaller series in front)
        /** @var list<array{x: int, in: float, out: float}> $runPts */
        $runPts = [];
        /** @var bool|null $runInOnTop */
        $runInOnTop = null;

        for ($i = 0; $i < $count - 1; $i++) {
            $in1Raw = $inArr[$i] ?? null;
            $in2Raw = $inArr[$i + 1] ?? null;
            $out1Raw = $outArr[$i] ?? null;
            $out2Raw = $outArr[$i + 1] ?? null;

            $hasIn = is_numeric($in1Raw) && is_numeric($in2Raw);
            $hasOut = is_numeric($out1Raw) && is_numeric($out2Raw);
            if (! $hasIn && ! $hasOut) {
                if ($runInOnTop !== null) {
                    $flushRun($runPts, $runInOnTop);
                    $runPts = [];
                    $runInOnTop = null;
                }

                continue;
            }

            $x1 = $xFor($i);
            $x2 = $xFor($i + 1);
            $in1 = $hasIn ? max(0.0, (float) $in1Raw) : 0.0;
            $in2 = $hasIn ? max(0.0, (float) $in2Raw) : 0.0;
            $out1 = $hasOut ? max(0.0, (float) $out1Raw) : 0.0;
            $out2 = $hasOut ? max(0.0, (float) $out2Raw) : 0.0;

            $appendSeg = static function (int $xa, int $xb, float $ia, float $ib, float $oa, float $ob) use (&$runPts, &$runInOnTop, $flushRun): void {
                $segInOnTop = ($ia + $ib) >= ($oa + $ob);
                if ($runInOnTop !== null && $runInOnTop !== $segInOnTop) {
                    $flushRun($runPts, $runInOnTop);
                    $runPts = [];
                }
                $runInOnTop = $segInOnTop;
                if ($runPts === []) {
                    $runPts[] = ['x' => $xa, 'in' => $ia, 'out' => $oa];
                }
                $runPts[] = ['x' => $xb, 'in' => $ib, 'out' => $ob];
            };

            $d1 = $in1 - $out1;
            $d2 = $in2 - $out2;
            if ($hasIn && $hasOut && (($d1 > 0.0 && $d2 < 0.0) || ($d1 < 0.0 && $d2 > 0.0))) {
                $t = $d1 / ($d1 - $d2);
                $xm = (int) round($x1 + (($x2 - $x1) * $t));
                $vm = $in1 + (($in2 - $in1) * $t);
                $appendSeg($x1, $xm, $in1, $vm, $out1, $vm);
                $appendSeg($xm, $x2, $vm, $in2, $vm, $out2);
            } else {
                $appendSeg($x1, $x2, $in1, $in2, $out1, $out2);
            }
        }
        if ($runInOnTop !== null) {
            $flushRun($runPts, $runInOnTop);
        }

        // Pass 2: Crisp 2px strokes on top
        imagesetthickness($img, 2);
        for ($i = 0; $i < $count - 1; $i++) {
            $in1Raw = $inArr[$i] ?? null;
            $in2Raw = $inArr[$i + 1] ?? null;
            if (is_numeric($in1Raw) && is_numeric($in2Raw)) {
                imageline($img, $xFor($i), $yFor((float) $in1Raw), $xFor($i + 1), $yFor((float) $in2Raw), $pal['inLine']);
            }

            $out1Raw = $outArr[$i] ?? null;
            $out2Raw = $outArr[$i + 1] ?? null;
            if (is_numeric($out1Raw) && is_numeric($out2Raw)) {
                imageline($img, $xFor($i), $yFor((float) $out1Raw), $xFor($i + 1), $yFor((float) $out2Raw), $pal['outLine']);
            }
        }
        imagesetthickness($img, 1);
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
     * @return array<string, int>
     */
    private function palette(GdImage $img, string $theme): array
    {
        $isLight = $theme === 'light';

        return [
            'bg' => $this->allocRgba($img, $isLight ? 248 : 15, $isLight ? 250 : 22, $isLight ? 252 : 35, 0),
            'card' => $this->allocRgba($img, $isLight ? 255 : 19, $isLight ? 255 : 27, $isLight ? 255 : 43, 0),
            'border' => $this->allocRgba($img, $isLight ? 203 : 30, $isLight ? 213 : 41, $isLight ? 225 : 59, 0),
            'fg' => $this->allocRgba($img, $isLight ? 15 : 248, $isLight ? 23 : 250, $isLight ? 42 : 252, 0),
            'muted' => $this->allocRgba($img, $isLight ? 71 : 148, $isLight ? 85 : 163, $isLight ? 105 : 184, 0),
            'grid' => $this->allocRgba($img, $isLight ? 15 : 148, $isLight ? 23 : 163, $isLight ? 42 : 184, $isLight ? 114 : 109),
            'inFill' => $this->allocRgba($img, $isLight ? 22 : 34, $isLight ? 163 : 197, $isLight ? 74 : 94, $isLight ? 74 : 66),
            'outFill' => $this->allocRgba($img, $isLight ? 37 : 56, $isLight ? 99 : 189, $isLight ? 235 : 248, $isLight ? 74 : 66),
            'inLine' => $this->allocRgba($img, $isLight ? 21 : 34, $isLight ? 128 : 197, $isLight ? 61 : 94, 0),
            'outLine' => $this->allocRgba($img, $isLight ? 37 : 56, $isLight ? 99 : 189, $isLight ? 235 : 248, 0),
            'red' => $this->allocRgba($img, 239, 68, 68, 0),
            'amber' => $this->allocRgba($img, 245, 158, 11, 0),
            'gapFill' => $this->allocRgba($img, 245, 158, 11, 110),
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
