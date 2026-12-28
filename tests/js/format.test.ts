import { describe, expect, it, vi } from 'vitest';
import {
    TV_TIMEFRAMES,
    computeNanGaps,
    computeTimeSplits,
    drawDualSolidBands,
    drawSmoothInOutGraph,
    dualSolidPalette,
    formatAxisTick,
    formatBps,
    formatCapacity,
    formatDateTimeLocal,
    formatLiveClock,
    lineWidthToPx,
    normalizeCurveMode,
    normalizeGraphStyle,
    normalizeLineWidth,
} from '@/shared/format';

describe('format utilities', () => {
    it('formats bps cleanly with null/zero handling', () => {
        expect(formatBps(null)).toBe('--');
        expect(formatBps(0)).toBe('0');
        expect(formatBps(6_840_000_000)).toBe('6.84G');
        expect(formatBps(540_000_000)).toBe('540M');
        expect(formatBps(120_000)).toBe('120K');
    });

    it('formats link capacity cleanly', () => {
        expect(formatCapacity(10_000_000_000)).toBe('10G');
        expect(formatCapacity(40_000_000_000)).toBe('40G');
        expect(formatCapacity(500_000_000)).toBe('500M');
    });

    it('detects NaN gap spans without turning nulls into zeros', () => {
        const ts = [100, 160, 220, 280, 340, 400];
        const vals = [1e9, null, null, 2e9, 3e9, null];
        expect(computeNanGaps(ts, vals)).toEqual([
            [1, 2],
            [5, 5],
        ]);
    });

    it('formats axis ticks and live clock in target IANA timezone', () => {
        // 2026-12-12T08:00:00Z === 15:00 in Asia/Jakarta (UTC+7)
        const sec = Math.floor(Date.UTC(2026, 11, 12, 8, 5, 9) / 1000);
        expect(formatAxisTick(sec, '3h', 'Asia/Jakarta')).toBe('15:05');
        expect(formatLiveClock(new Date(sec * 1000), 'Asia/Jakarta')).toBe('12 Dec 2026 · 15:05:09');
        expect(formatDateTimeLocal(new Date(sec * 1000), 'Asia/Jakarta')).toBe('2026-12-12T15:05');
    });

    it('computes round timezone-aligned X-axis splits per range', () => {
        // 2026-12-13 07:03:00..13:03:00 WIB (UTC+7)
        const min = Math.floor(Date.UTC(2026, 11, 13, 0, 3, 0) / 1000);
        const max6h = min + 6 * 3600;
        const splits6h = computeTimeSplits(min, max6h, '6h', 'Asia/Jakarta');
        expect(splits6h.map((s) => formatAxisTick(s, '6h', 'Asia/Jakarta'))).toEqual([
            '08:00',
            '09:00',
            '10:00',
            '11:00',
            '12:00',
            '13:00',
        ]);

        const max3h = min + 3 * 3600;
        const splits3h = computeTimeSplits(min, max3h, '3h', 'Asia/Jakarta');
        expect(splits3h.map((s) => formatAxisTick(s, '3h', 'Asia/Jakarta'))).toEqual([
            '07:30',
            '08:00',
            '08:30',
            '09:00',
            '09:30',
            '10:00',
        ]);

        const max15m = min + 15 * 60;
        const splits15m = computeTimeSplits(min, max15m, '15m', 'Asia/Jakarta');
        expect(splits15m.map((s) => formatAxisTick(s, '15m', 'Asia/Jakarta'))).toEqual([
            '07:05',
            '07:10',
            '07:15',
        ]);

        const max7d = min + 7 * 86400;
        const splits7d = computeTimeSplits(min, max7d, '7d', 'Asia/Jakarta');
        expect(splits7d.length).toBe(7);
        expect(formatAxisTick(splits7d[0]!, '7d', 'Asia/Jakarta')).toBe('14/12 00:00');

        const customSplits = computeTimeSplits(min, min + 10 * 3600, 'custom', 'Asia/Jakarta');
        expect(customSplits.length).toBeLessThanOrEqual(8);
        expect(customSplits.length).toBeGreaterThanOrEqual(3);

        expect(TV_TIMEFRAMES).toHaveLength(9);
        expect(formatAxisTick(min, '30d', 'Asia/Jakarta')).toBe('13/12');
        expect(formatAxisTick(min, '3d', 'Asia/Jakarta')).toBe('13/12 07:03');
    });

    it('draws smooth gradient IN/OUT overlays and resolves curated/custom palettes cleanly', () => {
        const fill = vi.fn();
        const stroke = vi.fn();
        const addColorStop = vi.fn();
        const mockCtx = {
            fillStyle: '',
            strokeStyle: '',
            lineWidth: 1,
            lineJoin: 'round',
            lineCap: 'round',
            createLinearGradient: vi.fn(() => ({ addColorStop })),
            beginPath: vi.fn(),
            moveTo: vi.fn(),
            lineTo: vi.fn(),
            bezierCurveTo: vi.fn(),
            closePath: vi.fn(),
            fill,
            stroke,
        } as unknown as CanvasRenderingContext2D;

        const pal = dualSolidPalette(false);
        expect(pal.id).toBe('sage-slate');
        expect(pal.inStroke).toBe('#4ea878');
        expect(pal.outStroke).toBe('#5b9bd5');

        drawDualSolidBands(
            mockCtx,
            3,
            [200, 50, 180],
            [50, 200, 90],
            (i) => i * 100,
            (v) => 300 - v,
            pal,
        );
        // 1 smooth gradient fill for IN + 1 for OUT, 1 smooth stroke for IN + 1 for OUT
        expect(fill).toHaveBeenCalledTimes(2);
        expect(stroke).toHaveBeenCalledTimes(2);

        // Classic (OUT Line): IN fills once, OUT is line-only (2 strokes)
        fill.mockClear();
        stroke.mockClear();
        drawSmoothInOutGraph(mockCtx, 3, [200, 50, 180], [50, 200, 90], (i) => i * 100, (v) => 300 - v, pal, {
            graphStyle: 'in-fill-out-line',
            lineWidth: 'bold',
        });
        expect(fill).toHaveBeenCalledTimes(1);
        expect(stroke).toHaveBeenCalledTimes(2);

        // Lines Only: zero fills, 2 strokes
        fill.mockClear();
        stroke.mockClear();
        drawSmoothInOutGraph(mockCtx, 3, [200, 50, 180], [50, 200, 90], (i) => i * 100, (v) => 300 - v, pal, {
            graphStyle: 'lines',
            curveMode: 'linear',
        });
        expect(fill).toHaveBeenCalledTimes(0);
        expect(stroke).toHaveBeenCalledTimes(2);

        // Mirrored (Up/Down): 2 fills (IN up + OUT down), 3 strokes (IN + OUT + 0 baseline)
        fill.mockClear();
        stroke.mockClear();
        const yVals: number[] = [];
        drawSmoothInOutGraph(
            mockCtx,
            3,
            [200, 50, 180],
            [50, 200, 90],
            (i) => i * 100,
            (v) => {
                yVals.push(v);
                return 150 - v * 0.5;
            },
            pal,
            { graphStyle: 'mirrored', plotLeft: 0, plotRight: 200 },
        );
        expect(fill).toHaveBeenCalledTimes(2);
        expect(stroke).toHaveBeenCalledTimes(3);
        expect(yVals.some((v) => v < 0)).toBe(true);

        expect(normalizeGraphStyle('in-fill-out-line')).toBe('in-fill-out-line');
        expect(normalizeGraphStyle('invalid')).toBe('gradient');
        expect(normalizeCurveMode('linear')).toBe('linear');
        expect(normalizeCurveMode('unknown')).toBe('smooth');
        expect(normalizeLineWidth('bold')).toBe('bold');
        expect(normalizeLineWidth('huge')).toBe('normal');
        expect(lineWidthToPx('thin')).toBe(1.2);
        expect(lineWidthToPx('normal')).toBe(1.6);
        expect(lineWidthToPx('bold')).toBe(2.2);
    });
});
