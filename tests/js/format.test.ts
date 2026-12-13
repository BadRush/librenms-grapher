import { describe, expect, it } from 'vitest';
import {
    computeNanGaps,
    formatAxisTick,
    formatBps,
    formatCapacity,
    formatDateTimeLocal,
    formatLiveClock,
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
});
