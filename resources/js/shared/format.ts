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

export function formatAxisTick(unixSec: number, range: string, timezone: string): string {
    const date = new Date(unixSec * 1000);
    if (range === '48h' || range === '7d' || range === 'custom') {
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
    '7d': 86400,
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
