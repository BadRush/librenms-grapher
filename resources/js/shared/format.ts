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
        return Number.isInteger(g) ? `${g}G` : `${g.toFixed(1)}G`;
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
