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

export interface DualSolidPalette {
    inFill: string;
    outFill: string;
    inStroke: string;
    outStroke: string;
}

export function dualSolidPalette(isLight: boolean): DualSolidPalette {
    return isLight
        ? {
              inFill: 'rgba(22, 163, 74, 0.42)',
              outFill: 'rgba(37, 99, 235, 0.42)',
              inStroke: '#15803d',
              outStroke: '#2563eb',
          }
        : {
              inFill: 'rgba(34, 197, 94, 0.48)',
              outFill: 'rgba(56, 189, 248, 0.48)',
              inStroke: '#22c55e',
              outStroke: '#38bdf8',
          };
}

/**
 * Draw Dual-Solid split-band fills for IN and OUT series on the same positive axis:
 * the smaller series is always drawn cleanly in front (lower band [0..min]) and the
 * larger series occupies the upper band [min..max], split at exact segment crossings.
 * Used identically by uPlot Canvas (`TimeSeriesChart.vue`) and PNG export (`pngExport.ts`).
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
    const from = Math.max(0, startIdx);
    const to = Math.min(count - 1, endIdx);
    if (to <= from) return;

    const yZero = yFor(0);

    interface RunPt {
        x: number;
        inV: number;
        outV: number;
    }

    const flushRun = (pts: RunPt[], inOnTop: boolean): void => {
        if (pts.length < 2) return;
        const first = pts[0]!;
        const last = pts[pts.length - 1]!;

        // Lower band [0..min] as 1 contiguous polygon (zero vertical alpha seams)
        const hasLower = pts.some((p) => (inOnTop ? p.outV : p.inV) > 0);
        if (hasLower) {
            ctx.fillStyle = inOnTop ? palette.outFill : palette.inFill;
            ctx.beginPath();
            ctx.moveTo(first.x, yZero);
            for (const p of pts) {
                ctx.lineTo(p.x, yFor(inOnTop ? p.outV : p.inV));
            }
            ctx.lineTo(last.x, yZero);
            ctx.closePath();
            ctx.fill();
        }

        // Upper band [min..max] as 1 contiguous polygon
        ctx.fillStyle = inOnTop ? palette.inFill : palette.outFill;
        ctx.beginPath();
        for (let k = 0; k < pts.length; k++) {
            const p = pts[k]!;
            const y = yFor(inOnTop ? p.inV : p.outV);
            if (k === 0) ctx.moveTo(p.x, y);
            else ctx.lineTo(p.x, y);
        }
        for (let k = pts.length - 1; k >= 0; k--) {
            const p = pts[k]!;
            ctx.lineTo(p.x, yFor(inOnTop ? p.outV : p.inV));
        }
        ctx.closePath();
        ctx.fill();
    };

    let runPts: RunPt[] = [];
    let runInOnTop: boolean | null = null;

    const appendSeg = (xa: number, xb: number, ia: number, ib: number, oa: number, ob: number): void => {
        const segInOnTop = ia + ib >= oa + ob;
        if (runInOnTop !== null && runInOnTop !== segInOnTop) {
            flushRun(runPts, runInOnTop);
            runPts = [];
        }
        runInOnTop = segInOnTop;
        if (runPts.length === 0) {
            runPts.push({ x: xa, inV: ia, outV: oa });
        }
        runPts.push({ x: xb, inV: ib, outV: ob });
    };

    for (let i = from; i < to; i++) {
        const in1Raw = inArr[i];
        const in2Raw = inArr[i + 1];
        const out1Raw = outArr[i];
        const out2Raw = outArr[i + 1];

        const hasIn =
            typeof in1Raw === 'number' &&
            Number.isFinite(in1Raw) &&
            typeof in2Raw === 'number' &&
            Number.isFinite(in2Raw);
        const hasOut =
            typeof out1Raw === 'number' &&
            Number.isFinite(out1Raw) &&
            typeof out2Raw === 'number' &&
            Number.isFinite(out2Raw);
        if (!hasIn && !hasOut) {
            if (runInOnTop !== null) {
                flushRun(runPts, runInOnTop);
                runPts = [];
                runInOnTop = null;
            }
            continue;
        }

        const x1 = xFor(i);
        const x2 = xFor(i + 1);
        const in1 = hasIn ? Math.max(0, in1Raw) : 0;
        const in2 = hasIn ? Math.max(0, in2Raw) : 0;
        const out1 = hasOut ? Math.max(0, out1Raw) : 0;
        const out2 = hasOut ? Math.max(0, out2Raw) : 0;

        const d1 = in1 - out1;
        const d2 = in2 - out2;
        if (hasIn && hasOut && ((d1 > 0 && d2 < 0) || (d1 < 0 && d2 > 0))) {
            const t = d1 / (d1 - d2);
            const xm = x1 + (x2 - x1) * t;
            const vm = in1 + (in2 - in1) * t;
            appendSeg(x1, xm, in1, vm, out1, vm);
            appendSeg(xm, x2, vm, in2, vm, out2);
        } else {
            appendSeg(x1, x2, in1, in2, out1, out2);
        }
    }

    if (runInOnTop !== null) {
        flushRun(runPts, runInOnTop);
    }
}
