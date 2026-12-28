import type { GraphCurveMode, GraphLineWidth, GraphPaletteId, GraphStyle } from '@/shared/types';

export function formatBps(bps: number | null | undefined): string {
    if (bps === null || bps === undefined || Number.isNaN(bps)) {
        return '--';
    }
    if (bps <= 0) {
        return '0';
    }
    if (bps >= 1_000_000_000) {
        return `${(bps / 1_000_000_000).toFixed(2)}G`;
    }
    if (bps >= 1_000_000) {
        return `${Math.round(bps / 1_000_000)}M`;
    }
    if (bps >= 1_000) {
        return `${Math.round(bps / 1_000)}K`;
    }

    return `${Math.round(bps)}`;
}

export function formatCapacity(bps: number): string {
    if (bps >= 1_000_000_000) {
        const g = bps / 1_000_000_000;
        return `${Number(g.toFixed(2))}G`;
    }
    if (bps >= 1_000_000) {
        return `${Math.round(bps / 1_000_000)}M`;
    }

    return `${Math.round(bps / 1_000)}K`;
}

export const TV_TIMEFRAMES = ['15m', '1h', '3h', '6h', '12h', '24h', '3d', '7d', '30d'] as const;

export function formatAxisTick(unixSec: number, range: string, timezone: string): string {
    const date = new Date(unixSec * 1000);
    if (range === '30d') {
        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            day: '2-digit',
            month: '2-digit',
            hour12: false,
        }).formatToParts(date);
        const get = (type: string): string => parts.find((p) => p.type === type)?.value ?? '';
        return `${get('day')}/${get('month')}`;
    }
    if (range === '48h' || range === '3d' || range === '7d' || range === 'custom') {
        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        }).formatToParts(date);
        const get = (type: string): string => parts.find((p) => p.type === type)?.value ?? '';
        return `${get('day')}/${get('month')} ${get('hour')}:${get('minute')}`;
    }

    return new Intl.DateTimeFormat('en-GB', {
        timeZone: timezone,
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(date);
}

export function formatLiveClock(date: Date, timezone: string): string {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: timezone,
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    }).formatToParts(date);

    const get = (type: string): string => parts.find((p) => p.type === type)?.value ?? '';

    return `${get('day')} ${get('month')} ${get('year')} · ${get('hour')}:${get('minute')}:${get('second')}`;
}

export function formatDateTimeLocal(date: Date, timezone: string): string {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(date);

    const get = (type: string): string => parts.find((p) => p.type === type)?.value ?? '';

    return `${get('year')}-${get('month')}-${get('day')}T${get('hour')}:${get('minute')}`;
}

export function computeNanGaps(
    timestamps: number[],
    values: Array<number | null>,
): Array<[number, number]> {
    const gaps: Array<[number, number]> = [];
    let gapStart: number | null = null;

    for (let i = 0; i < timestamps.length; i++) {
        const isNull = values[i] === null || values[i] === undefined;
        if (isNull && gapStart === null) {
            gapStart = i;
        } else if (!isNull && gapStart !== null) {
            gaps.push([gapStart, i - 1]);
            gapStart = null;
        }
    }

    if (gapStart !== null && timestamps.length > 0) {
        gaps.push([gapStart, timestamps.length - 1]);
    }

    return gaps;
}

const TICK_INTERVAL_SEC: Record<string, number> = {
    '15m': 300,
    '1h': 600,
    '3h': 1800,
    '6h': 3600,
    '12h': 7200,
    '24h': 14400,
    '48h': 28800,
    '3d': 28800,
    '7d': 86400,
    '30d': 432000,
};

export function tickIntervalFor(range: string, spanSec: number): number {
    const preset = TICK_INTERVAL_SEC[range];
    if (preset !== undefined) {
        return preset;
    }

    const steps = [300, 600, 1800, 3600, 7200, 14400, 28800, 43200, 86400, 172800, 604800];
    return steps.find((s) => spanSec / s <= 8) ?? 604800;
}

function tzOffsetSeconds(unixSec: number, timezone: string): number {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(unixSec * 1000));

    const get = (type: string): number => Number(parts.find((p) => p.type === type)?.value ?? 0);
    const localAsUtcSec = Math.floor(
        Date.UTC(get('year'), get('month') - 1, get('day'), get('hour') % 24, get('minute'), get('second')) / 1000,
    );

    return localAsUtcSec - Math.floor(unixSec);
}

/**
 * Compute round, timezone-aligned X-axis split timestamps (e.g. 08:00, 09:00 WIB).
 */
export function computeTimeSplits(
    min: number,
    max: number,
    range: string,
    timezone: string,
): number[] {
    if (!Number.isFinite(min) || !Number.isFinite(max) || max <= min) {
        return [];
    }

    const interval = tickIntervalFor(range, max - min);
    const offset = tzOffsetSeconds(min, timezone);
    const first = Math.ceil((min + offset) / interval) * interval - offset;
    const out: number[] = [];

    for (let t = first; t <= max; t += interval) {
        out.push(t);
    }

    return out;
}

export interface GraphPalettePreset {
    id: Exclude<GraphPaletteId, 'custom'>;
    label: string;
    dark: { inStroke: string; outStroke: string; p95Stroke: string };
    light: { inStroke: string; outStroke: string; p95Stroke: string };
}

export const DEFAULT_GRAPH_PALETTE: GraphPaletteId = 'sage-slate';
export const DEFAULT_GRAPH_STYLE: GraphStyle = 'gradient';
export const DEFAULT_CURVE_MODE: GraphCurveMode = 'smooth';
export const DEFAULT_LINE_WIDTH: GraphLineWidth = 'normal';

export const GRAPH_STYLES: ReadonlyArray<{ id: GraphStyle; label: string }> = [
    { id: 'gradient', label: 'Smooth Gradient' },
    { id: 'in-fill-out-line', label: 'Classic (OUT Line)' },
    { id: 'mirrored', label: 'Mirrored (Up/Down)' },
    { id: 'lines', label: 'Lines Only' },
];

export const GRAPH_LINE_WIDTHS: ReadonlyArray<{ id: GraphLineWidth; label: string; px: number }> = [
    { id: 'thin', label: 'Thin', px: 1.2 },
    { id: 'normal', label: 'Normal', px: 1.6 },
    { id: 'bold', label: 'Bold', px: 2.2 },
];

const VALID_GRAPH_STYLES = new Set<string>(GRAPH_STYLES.map((s) => s.id));
const VALID_LINE_WIDTHS = new Set<string>(GRAPH_LINE_WIDTHS.map((w) => w.id));

export function normalizeGraphStyle(raw: string | null | undefined): GraphStyle {
    const clean = (raw ?? '').trim().toLowerCase();
    return VALID_GRAPH_STYLES.has(clean) ? (clean as GraphStyle) : DEFAULT_GRAPH_STYLE;
}

export function normalizeCurveMode(raw: string | null | undefined): GraphCurveMode {
    const clean = (raw ?? '').trim().toLowerCase();
    return clean === 'linear' ? 'linear' : DEFAULT_CURVE_MODE;
}

export function normalizeLineWidth(raw: string | null | undefined): GraphLineWidth {
    const clean = (raw ?? '').trim().toLowerCase();
    return VALID_LINE_WIDTHS.has(clean) ? (clean as GraphLineWidth) : DEFAULT_LINE_WIDTH;
}

export function lineWidthToPx(raw: GraphLineWidth | string | null | undefined): number {
    const norm = normalizeLineWidth(raw);
    return GRAPH_LINE_WIDTHS.find((w) => w.id === norm)?.px ?? 1.6;
}

export const GRAPH_PALETTES: readonly GraphPalettePreset[] = [
    {
        id: 'sage-slate',
        label: 'Sage & Slate',
        dark: { inStroke: '#4ea878', outStroke: '#5b9bd5', p95Stroke: '#cc7070' },
        light: { inStroke: '#2f855a', outStroke: '#316ea8', p95Stroke: '#c55353' },
    },
    {
        id: 'nord-matte',
        label: 'Nord Matte',
        dark: { inStroke: '#7eb589', outStroke: '#7aa2cc', p95Stroke: '#bf616a' },
        light: { inStroke: '#4d875c', outStroke: '#466f9e', p95Stroke: '#b84a54' },
    },
    {
        id: 'ocean-indigo',
        label: 'Seafoam & Indigo',
        dark: { inStroke: '#4ca6a8', outStroke: '#7d88d6', p95Stroke: '#cf7a7a' },
        light: { inStroke: '#2c7a7b', outStroke: '#4c56a8', p95Stroke: '#c55353' },
    },
    {
        id: 'eucalyptus-sand',
        label: 'Eucalyptus & Sand',
        dark: { inStroke: '#52a380', outStroke: '#d19a57', p95Stroke: '#c96f6f' },
        light: { inStroke: '#2f7f5f', outStroke: '#b37429', p95Stroke: '#bf4f4f' },
    },
    {
        id: 'steel-terracotta',
        label: 'Steel & Terracotta',
        dark: { inStroke: '#5d98cc', outStroke: '#d17b6b', p95Stroke: '#cfa15a' },
        light: { inStroke: '#336ea1', outStroke: '#b55444', p95Stroke: '#b37e2e' },
    },
    {
        id: 'olive-lavender',
        label: 'Olive & Lavender',
        dark: { inStroke: '#7da874', outStroke: '#9a84cc', p95Stroke: '#cc7474' },
        light: { inStroke: '#4f7d46', outStroke: '#6d54a3', p95Stroke: '#bf4f4f' },
    },
    {
        id: 'classic',
        label: 'Classic Vivid',
        dark: { inStroke: '#22c55e', outStroke: '#38bdf8', p95Stroke: '#e06c75' },
        light: { inStroke: '#15803d', outStroke: '#2563eb', p95Stroke: '#dc2626' },
    },
] as const;

export const VALID_GRAPH_PALETTES = new Set<string>([
    ...GRAPH_PALETTES.map((p) => p.id),
    'custom',
]);

export function normalizeGraphPalette(raw: string | null | undefined): GraphPaletteId {
    const clean = (raw ?? '').trim().toLowerCase();
    return VALID_GRAPH_PALETTES.has(clean) ? (clean as GraphPaletteId) : DEFAULT_GRAPH_PALETTE;
}

export function sanitizeHexColor(raw: string | null | undefined): string | null {
    if (!raw) return null;
    const clean = raw.trim();
    return /^#[0-9a-fA-F]{6}$/.test(clean) ? clean.toLowerCase() : null;
}

export function hexToRgba(hex: string, alpha: number): string {
    const clean = hex.replace('#', '');
    if (clean.length !== 6) return `rgba(78, 168, 120, ${alpha})`;
    const r = Number.parseInt(clean.slice(0, 2), 16);
    const g = Number.parseInt(clean.slice(2, 4), 16);
    const b = Number.parseInt(clean.slice(4, 6), 16);
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

export interface DualSolidPalette {
    id: GraphPaletteId;
    inFill: string;
    outFill: string;
    inStroke: string;
    outStroke: string;
    p95Stroke: string;
    inTopAlpha: number;
    inBotAlpha: number;
    outTopAlpha: number;
    outBotAlpha: number;
}

export function resolveGraphPalette(
    paletteId: GraphPaletteId | string | undefined,
    isLight: boolean,
    customInColor?: string | null,
    customOutColor?: string | null,
): DualSolidPalette {
    const id = normalizeGraphPalette(paletteId);
    const basePreset = GRAPH_PALETTES[0]!;
    const fallback = isLight ? basePreset.light : basePreset.dark;

    let inStroke = fallback.inStroke;
    let outStroke = fallback.outStroke;
    let p95Stroke = fallback.p95Stroke;

    if (id === 'custom') {
        inStroke = sanitizeHexColor(customInColor) ?? fallback.inStroke;
        outStroke = sanitizeHexColor(customOutColor) ?? fallback.outStroke;
    } else {
        const preset = GRAPH_PALETTES.find((p) => p.id === id) ?? basePreset;
        const chosen = isLight ? preset.light : preset.dark;
        inStroke = chosen.inStroke;
        outStroke = chosen.outStroke;
        p95Stroke = chosen.p95Stroke;
    }

    const inTopAlpha = isLight ? 0.30 : 0.38;
    const inBotAlpha = isLight ? 0.04 : 0.05;
    const outTopAlpha = isLight ? 0.35 : 0.44;
    const outBotAlpha = isLight ? 0.06 : 0.08;

    return {
        id,
        inFill: hexToRgba(inStroke, inTopAlpha),
        outFill: hexToRgba(outStroke, outTopAlpha),
        inStroke,
        outStroke,
        p95Stroke,
        inTopAlpha,
        inBotAlpha,
        outTopAlpha,
        outBotAlpha,
    };
}

export function dualSolidPalette(isLight: boolean): DualSolidPalette {
    return resolveGraphPalette(DEFAULT_GRAPH_PALETTE, isLight);
}

interface PlotPt {
    x: number;
    y: number;
}

function traceSmoothCurve(ctx: CanvasRenderingContext2D, pts: PlotPt[], smooth: boolean): void {
    if (pts.length === 0) return;
    ctx.moveTo(pts[0]!.x, pts[0]!.y);
    if (!smooth || pts.length < 3) {
        for (let i = 1; i < pts.length; i++) {
            ctx.lineTo(pts[i]!.x, pts[i]!.y);
        }
        return;
    }

    // Monotone-clamped cubic smoothing preserves peaks/spikes without overshoot
    const tension = 0.22;
    for (let i = 0; i < pts.length - 1; i++) {
        const p0 = pts[Math.max(0, i - 1)]!;
        const p1 = pts[i]!;
        const p2 = pts[i + 1]!;
        const p3 = pts[Math.min(pts.length - 1, i + 2)]!;

        const cp1x = p1.x + (p2.x - p0.x) * tension;
        let cp1y = p1.y + (p2.y - p0.y) * tension;
        const cp2x = p2.x - (p3.x - p1.x) * tension;
        let cp2y = p2.y - (p3.y - p1.y) * tension;

        const minY = Math.min(p1.y, p2.y);
        const maxY = Math.max(p1.y, p2.y);
        cp1y = Math.max(minY, Math.min(maxY, cp1y));
        cp2y = Math.max(minY, Math.min(maxY, cp2y));

        ctx.bezierCurveTo(cp1x, cp1y, cp2x, cp2y, p2.x, p2.y);
    }
}

/**
 * Draw smooth overlapping IN & OUT curves with soft vertical gradient fades so crossing
 * series blend naturally without vertical color walls, plus crisp non-neon strokes on top.
 * Shared identically by uPlot Canvas (`TimeSeriesChart.vue`) and client PNG export (`pngExport.ts`).
 */
export function drawSmoothInOutGraph(
    ctx: CanvasRenderingContext2D,
    count: number,
    inArr: Array<number | null | undefined>,
    outArr: Array<number | null | undefined>,
    xFor: (idx: number) => number,
    yFor: (bps: number) => number,
    palette: DualSolidPalette,
    options: {
        startIdx?: number;
        endIdx?: number;
        graphStyle?: GraphStyle;
        curveMode?: GraphCurveMode;
        lineWidth?: GraphLineWidth;
        strokeWidth?: number;
        pxRatio?: number;
        plotLeft?: number;
        plotRight?: number;
        zeroLineColor?: string;
    } = {},
): void {
    const from = Math.max(0, options.startIdx ?? 0);
    const to = Math.min(count - 1, options.endIdx ?? count - 1);
    if (to <= from) return;

    const style = normalizeGraphStyle(options.graphStyle);
    const smooth = normalizeCurveMode(options.curveMode) === 'smooth';
    const mirrored = style === 'mirrored';
    const fillIn = style === 'gradient' || style === 'in-fill-out-line' || style === 'mirrored';
    const fillOut = style === 'gradient' || style === 'mirrored';
    const pxRatio = options.pxRatio ?? 1;
    const baseStrokeW = options.strokeWidth ?? lineWidthToPx(options.lineWidth) * pxRatio;
    const outStrokeW = style === 'in-fill-out-line' ? baseStrokeW + 0.25 * pxRatio : baseStrokeW;
    const yZero = yFor(0);

    const extractSegments = (arr: Array<number | null | undefined>, downward: boolean): PlotPt[][] => {
        const segs: PlotPt[][] = [];
        let cur: PlotPt[] = [];
        for (let i = from; i <= to; i++) {
            const v = arr[i];
            if (typeof v === 'number' && Number.isFinite(v)) {
                const pos = Math.max(0, v);
                cur.push({ x: xFor(i), y: yFor(downward ? -pos : pos) });
            } else if (cur.length > 0) {
                if (cur.length >= 2) segs.push(cur);
                cur = [];
            }
        }
        if (cur.length >= 2) segs.push(cur);
        return segs;
    };

    const fillGradientSegments = (
        segs: PlotPt[][],
        hex: string,
        topAlpha: number,
        botAlpha: number,
        downward: boolean,
    ): void => {
        for (const pts of segs) {
            let extremeY = yZero;
            for (const p of pts) {
                if (downward ? p.y > extremeY : p.y < extremeY) {
                    extremeY = p.y;
                }
            }
            const grad = downward
                ? ctx.createLinearGradient(0, yZero, 0, extremeY)
                : ctx.createLinearGradient(0, extremeY, 0, yZero);
            if (downward) {
                grad.addColorStop(0, hexToRgba(hex, botAlpha));
                grad.addColorStop(1, hexToRgba(hex, topAlpha));
            } else {
                grad.addColorStop(0, hexToRgba(hex, topAlpha));
                grad.addColorStop(1, hexToRgba(hex, botAlpha));
            }

            ctx.fillStyle = grad;
            ctx.beginPath();
            traceSmoothCurve(ctx, pts, smooth);
            ctx.lineTo(pts[pts.length - 1]!.x, yZero);
            ctx.lineTo(pts[0]!.x, yZero);
            ctx.closePath();
            ctx.fill();
        }
    };

    const strokeSegments = (segs: PlotPt[][], hex: string, width: number): void => {
        ctx.strokeStyle = hex;
        ctx.lineWidth = width;
        ctx.lineJoin = 'round';
        ctx.lineCap = 'round';
        for (const pts of segs) {
            ctx.beginPath();
            traceSmoothCurve(ctx, pts, smooth);
            ctx.stroke();
        }
    };

    const inSegs = extractSegments(inArr, false);
    const outSegs = extractSegments(outArr, mirrored);

    if (fillIn) {
        fillGradientSegments(inSegs, palette.inStroke, palette.inTopAlpha, palette.inBotAlpha, false);
    }
    if (fillOut) {
        fillGradientSegments(outSegs, palette.outStroke, palette.outTopAlpha, palette.outBotAlpha, mirrored);
    }
    strokeSegments(inSegs, palette.inStroke, baseStrokeW);
    strokeSegments(outSegs, palette.outStroke, outStrokeW);

    if (mirrored && options.plotLeft !== undefined && options.plotRight !== undefined) {
        const zY = Math.round(yZero) + 0.5;
        ctx.strokeStyle = options.zeroLineColor ?? 'rgba(148, 163, 184, 0.35)';
        ctx.lineWidth = Math.max(1, pxRatio);
        ctx.beginPath();
        ctx.moveTo(options.plotLeft, zY);
        ctx.lineTo(options.plotRight, zY);
        ctx.stroke();
    }
}

/**
 * Legacy helper alias retained for backward compatibility with unit tests.
 */
export function drawDualSolidBands(
    ctx: CanvasRenderingContext2D,
    count: number,
    inArr: Array<number | null | undefined>,
    outArr: Array<number | null | undefined>,
    xFor: (idx: number) => number,
    yFor: (bps: number) => number,
    palette: DualSolidPalette,
    startIdx = 0,
    endIdx = count - 1,
): void {
    drawSmoothInOutGraph(ctx, count, inArr, outArr, xFor, yFor, palette, {
        startIdx,
        endIdx,
        curveMode: 'smooth',
    });
}
