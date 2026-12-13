<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import uPlot from 'uplot';
import 'uplot/dist/uPlot.min.css';
import { computeNanGaps, computeTimeSplits, formatAxisTick, formatBps } from '@/shared/format';
import type { PanelTelemetry, ThemeMode } from '@/shared/types';

const props = defineProps<{
    panel: PanelTelemetry;
    rangeLabel: string;
    theme: ThemeMode;
    timezone: string;
}>();

const containerEl = ref<HTMLDivElement | null>(null);
const hoverIdx = ref<number | null>(null);
let plot: uPlot | null = null;
let resizeObserver: ResizeObserver | null = null;

const hoverReadout = computed(() => {
    const idx = hoverIdx.value;
    if (idx === null || idx < 0 || idx >= props.panel.timestamps.length) {
        return null;
    }
    const ts = props.panel.timestamps[idx];
    if (ts === undefined) return null;

    const timeStr = new Intl.DateTimeFormat('en-GB', {
        timeZone: props.timezone,
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(new Date(ts * 1000));

    if (props.panel.overlaySeries) {
        const isGap = props.panel.overlaySeries.every((s) => s.values[idx] === null);
        return {
            timeStr,
            isGap,
            isDown: false,
            items: props.panel.overlaySeries.map((s) => ({
                label: s.label,
                color: s.color,
                value: formatBps(s.values[idx] ?? null),
            })),
        };
    }

    const inVal = props.panel.inBps?.[idx] ?? null;
    const outVal = props.panel.outBps?.[idx] ?? null;
    const isGap = inVal === null && outVal === null;
    const isDown = props.panel.status === 'down' && inVal === 0 && outVal === 0;

    return {
        timeStr,
        isGap,
        isDown,
        items: [
            { label: 'In', color: props.theme === 'light' ? '#009900' : '#22c55e', value: formatBps(inVal) },
            { label: 'Out', color: props.theme === 'light' ? '#0000ff' : '#38bdf8', value: formatBps(outVal) },
        ],
    };
});

function buildAlignedData(): uPlot.AlignedData {
    const ts = props.panel.timestamps;
    if (props.panel.overlaySeries) {
        return [
            ts,
            ...props.panel.overlaySeries.map((s) => s.values),
        ];
    }

    return [
        ts,
        props.panel.inBps ?? ts.map(() => null),
        props.panel.outBps ?? ts.map(() => null),
    ];
}

function buildOptions(width: number, height: number): uPlot.Options {
    const isLight = props.theme === 'light';
    const gridColor = isLight ? 'rgba(15, 23, 42, 0.10)' : 'rgba(148, 163, 184, 0.14)';
    const axisText = isLight ? '#475569' : '#94a3b8';
    const inFill = isLight ? 'rgba(0, 204, 0, 0.72)' : 'rgba(22, 163, 74, 0.72)';
    const inStroke = isLight ? '#009900' : '#22c55e';
    const outStroke = isLight ? '#0000ff' : '#38bdf8';

    const series: uPlot.Series[] = [{}];
    if (props.panel.overlaySeries) {
        for (const s of props.panel.overlaySeries) {
            series.push({
                label: s.label,
                stroke: s.color,
                width: s.dashed ? 1.5 : 1.8,
                dash: s.dashed ? [5, 3] : undefined,
                spanGaps: false,
                points: { show: false },
            });
        }
    } else {
        series.push({
            label: 'Inbound',
            stroke: inStroke,
            fill: inFill,
            width: 1.25,
            spanGaps: false,
            points: { show: false },
        });
        series.push({
            label: 'Outbound',
            stroke: outStroke,
            width: 1.6,
            spanGaps: false,
            points: { show: false },
        });
    }

    return {
        width: Math.max(120, width),
        height: Math.max(100, height),
        legend: { show: false },
        cursor: {
            drag: { x: false, y: false },
            points: { size: 6 },
        },
        scales: {
            x: { time: false },
            y: {
                auto: props.panel.yAxisMode !== 'capacity',
                range: (_u, dataMin, dataMax) => {
                    if (props.panel.yAxisMode === 'capacity' && props.panel.capacityBps > 0) {
                        return [0, props.panel.capacityBps];
                    }
                    const top = Math.max(1_000_000, (dataMax || 1_000_000) * 1.15);
                    return [Math.min(0, dataMin || 0), top];
                },
            },
        },
        axes: [
            {
                stroke: axisText,
                font: '12px ui-monospace, SFMono-Regular, Menlo, monospace',
                grid: { stroke: gridColor, width: 1 },
                ticks: { show: false },
                size: 22,
                splits: (_u, _axisIdx, scaleMin, scaleMax) =>
                    computeTimeSplits(scaleMin, scaleMax, props.rangeLabel, props.timezone),
                values: (_u, splits) =>
                    splits.map((v) => formatAxisTick(Math.round(v), props.rangeLabel, props.timezone)),
            },
            {
                stroke: axisText,
                font: '12px ui-monospace, SFMono-Regular, Menlo, monospace',
                grid: { stroke: gridColor, width: 1 },
                ticks: { show: false },
                size: 48,
                values: (_u, splits) => splits.map((v) => formatBps(v)),
            },
        ],
        series,
        hooks: {
            setCursor: [
                (u) => {
                    const idx = u.cursor.idx;
                    hoverIdx.value = typeof idx === 'number' ? idx : null;
                },
            ],
            draw: [
                (u) => {
                    const ctx = u.ctx;
                    const { left, top, width: bWidth, height: bHeight } = u.bbox;
                    const ts = props.panel.timestamps;
                    if (ts.length < 2) return;

                    const sample = props.panel.overlaySeries
                        ? (props.panel.overlaySeries[0]?.values ?? [])
                        : (props.panel.inBps ?? []);
                    const gaps = computeNanGaps(ts, sample);

                    for (const [gs, ge] of gaps) {
                        const x1 = u.valToPos(ts[gs] ?? ts[0] ?? 0, 'x', true);
                        const x2 = u.valToPos(ts[ge] ?? ts[ts.length - 1] ?? 0, 'x', true);
                        const gw = Math.max(4, x2 - x1);

                        ctx.save();
                        ctx.fillStyle = 'rgba(245, 158, 11, 0.12)';
                        ctx.fillRect(x1, top, gw, bHeight);
                        ctx.setLineDash([3, 3]);
                        ctx.strokeStyle = 'rgba(245, 158, 11, 0.65)';
                        ctx.lineWidth = 1;
                        ctx.beginPath();
                        ctx.moveTo(Math.round(x1) + 0.5, top);
                        ctx.lineTo(Math.round(x1) + 0.5, top + bHeight);
                        ctx.stroke();

                        if (gw >= 56 * (uPlot.pxRatio || 1)) {
                            ctx.font = `600 ${12 * (uPlot.pxRatio || 1)}px ui-monospace, SFMono-Regular, Menlo, monospace`;
                            ctx.fillStyle = isLight ? '#b45309' : '#fbbf24';
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'middle';
                            ctx.fillText(
                                props.panel.status === 'offline' ? 'OFFLINE' : 'NO DATA',
                                x1 + gw / 2,
                                top + bHeight / 2,
                            );
                        }
                        ctx.restore();
                    }

                    // 95th percentile dashed line (Single / Aggregate)
                    if (!props.panel.overlaySeries && props.panel.show95th && props.panel.stats) {
                        const p95 = props.panel.stats.in.p95;
                        const yPos = Math.round(u.valToPos(p95, 'y', true)) + 0.5;
                        if (yPos >= top && yPos <= top + bHeight) {
                            ctx.save();
                            ctx.setLineDash([4, 3]);
                            ctx.strokeStyle = '#ef4444';
                            ctx.lineWidth = 1;
                            ctx.beginPath();
                            ctx.moveTo(left, yPos);
                            ctx.lineTo(left + bWidth, yPos);
                            ctx.stroke();
                            ctx.restore();
                        }
                    }
                },
            ],
        },
    };
}

let lastStructureKey = '';

function computeStructureKey(): string {
    const overlaySig = props.panel.overlaySeries
        ? props.panel.overlaySeries.map((s) => `${s.color}:${s.dashed ? 1 : 0}`).join(',')
        : 'std';
    return `${props.theme}|${props.panel.type}|${props.panel.yAxisMode}|${props.panel.show95th ? 1 : 0}|${overlaySig}`;
}

function mountPlot(): void {
    const el = containerEl.value;
    if (!el) return;
    if (plot) {
        plot.destroy();
        plot = null;
    }

    const rect = el.getBoundingClientRect();
    const w = rect.width > 0 ? rect.width : 360;
    const h = rect.height > 0 ? rect.height : 176;
    lastStructureKey = computeStructureKey();
    plot = new uPlot(buildOptions(w, h), buildAlignedData(), el);
}

onMounted(() => {
    mountPlot();
    if (containerEl.value && typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver((entries) => {
            const entry = entries[0];
            if (entry && plot && entry.contentRect.width > 0) {
                plot.setSize({
                    width: Math.floor(entry.contentRect.width),
                    height: Math.max(100, Math.floor(entry.contentRect.height)),
                });
            }
        });
        resizeObserver.observe(containerEl.value);
    }
});

watch(
    () => [props.panel, props.theme, props.rangeLabel],
    () => {
        const nextKey = computeStructureKey();
        if (plot && nextKey === lastStructureKey) {
            plot.setData(buildAlignedData(), true);
        } else {
            mountPlot();
        }
    },
    { deep: true },
);

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    plot?.destroy();
    plot = null;
});
</script>

<template>
    <div class="relative h-44 w-full px-1 pt-1" @mouseleave="hoverIdx = null">
        <div ref="containerEl" class="h-full w-full"></div>
        <div
            v-if="hoverReadout"
            class="pointer-events-none absolute top-1.5 right-2 rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1 text-xs tabular-nums shadow-sm"
        >
            <span>{{ hoverReadout.timeStr }}</span>
            <template v-if="hoverReadout.isGap">
                · <span class="font-semibold text-amber-500">{{ panel.status === 'offline' ? 'LIBRENMS OFFLINE' : 'NO DATA (RRD NaN)' }}</span>
            </template>
            <template v-else-if="hoverReadout.isDown">
                · <span class="font-semibold text-red-500">DEVICE DOWN (0 bps)</span>
            </template>
            <template v-else>
                <span v-for="(item, idx) in hoverReadout.items" :key="idx">
                    · <span class="font-semibold" :style="{ color: item.color }">{{ item.label }} {{ item.value }}</span>
                </span>
            </template>
        </div>
    </div>
</template>
