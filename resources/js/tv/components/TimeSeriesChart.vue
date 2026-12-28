<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import uPlot from 'uplot';
import 'uplot/dist/uPlot.min.css';
import {
    computeNanGaps,
    computeTimeSplits,
    DEFAULT_CURVE_MODE,
    DEFAULT_GRAPH_PALETTE,
    DEFAULT_GRAPH_STYLE,
    DEFAULT_LINE_WIDTH,
    drawSmoothInOutGraph,
    formatAxisTick,
    formatBps,
    hexToRgba,
    lineWidthToPx,
    resolveGraphPalette,
} from '@/shared/format';
import type {
    GraphCurveMode,
    GraphLineWidth,
    GraphPaletteId,
    GraphStyle,
    PanelTelemetry,
    ThemeMode,
} from '@/shared/types';

const props = withDefaults(
    defineProps<{
        panel: PanelTelemetry;
        rangeLabel: string;
        theme: ThemeMode;
        timezone: string;
        height?: number;
        colorPalette?: GraphPaletteId;
        customInColor?: string | null;
        customOutColor?: string | null;
        graphStyle?: GraphStyle;
        curveMode?: GraphCurveMode;
        lineWidth?: GraphLineWidth;
    }>(),
    {
        height: 176,
        colorPalette: DEFAULT_GRAPH_PALETTE,
        customInColor: null,
        customOutColor: null,
        graphStyle: DEFAULT_GRAPH_STYLE,
        curveMode: DEFAULT_CURVE_MODE,
        lineWidth: DEFAULT_LINE_WIDTH,
    },
);

const emit = defineEmits<{
    zoomChange: [zoomed: boolean];
}>();

const containerEl = ref<HTMLDivElement | null>(null);
const hoverIdx = ref<number | null>(null);
const isTimeZoomed = ref(false);
let plot: uPlot | null = null;
let resizeObserver: ResizeObserver | null = null;
let lastRangeLabel = props.rangeLabel;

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

    const pal = resolveGraphPalette(
        props.colorPalette,
        props.theme === 'light',
        props.customInColor,
        props.customOutColor,
    );
    const inVal = props.panel.inBps?.[idx] ?? null;
    const outVal = props.panel.outBps?.[idx] ?? null;
    const isGap = inVal === null && outVal === null;
    const isDown = props.panel.status === 'down' && inVal === 0 && outVal === 0;

    return {
        timeStr,
        isGap,
        isDown,
        items: [
            { label: 'In', color: pal.inStroke, value: formatBps(inVal) },
            { label: 'Out', color: pal.outStroke, value: formatBps(outVal) },
        ],
    };
});

function buildAlignedData(): uPlot.AlignedData {
    const ts = props.panel.timestamps;
    if (props.panel.overlaySeries) {
        return [ts, ...props.panel.overlaySeries.map((s) => s.values)];
    }

    const inSeries = props.panel.inBps ?? ts.map(() => null);
    const rawOut = props.panel.outBps ?? ts.map(() => null);
    const outSeries =
        props.graphStyle === 'mirrored'
            ? rawOut.map((v) => (v === null || v === undefined ? null : -Math.max(0, v)))
            : rawOut;

    return [ts, inSeries, outSeries];
}

function updateZoomFlag(u: uPlot): void {
    const ts = props.panel.timestamps;
    if (ts.length < 2) {
        if (isTimeZoomed.value) {
            isTimeZoomed.value = false;
            emit('zoomChange', false);
        }
        return;
    }
    const xMin = u.scales.x?.min;
    const xMax = u.scales.x?.max;
    const fullMin = ts[0] ?? 0;
    const fullMax = ts[ts.length - 1] ?? fullMin;
    const zoomed =
        typeof xMin === 'number' &&
        typeof xMax === 'number' &&
        (xMin > fullMin + 1 || xMax < fullMax - 1);
    if (zoomed !== isTimeZoomed.value) {
        isTimeZoomed.value = zoomed;
        emit('zoomChange', zoomed);
    }
}

function resetZoom(): void {
    const ts = props.panel.timestamps;
    if (plot && ts.length >= 2) {
        const fullMin = ts[0]!;
        const fullMax = ts[ts.length - 1]!;
        plot.setScale('x', { min: fullMin, max: fullMax });
    }
    if (isTimeZoomed.value) {
        isTimeZoomed.value = false;
        emit('zoomChange', false);
    }
}

defineExpose({ resetZoom });

function buildOptions(width: number, height: number): uPlot.Options {
    const isLight = props.theme === 'light';
    const gridColor = isLight ? 'rgba(15, 23, 42, 0.08)' : 'rgba(148, 163, 184, 0.11)';
    const axisText = isLight ? '#64748b' : '#7f90aa';
    const pal = resolveGraphPalette(
        props.colorPalette,
        isLight,
        props.customInColor,
        props.customOutColor,
    );
    const mirrored = !props.panel.overlaySeries && props.graphStyle === 'mirrored';
    const baseStroke = lineWidthToPx(props.lineWidth);

    const series: uPlot.Series[] = [{}];
    if (props.panel.overlaySeries) {
        for (const s of props.panel.overlaySeries) {
            series.push({
                label: s.label,
                stroke: s.color,
                width: s.dashed ? Math.max(1.2, baseStroke - 0.1) : baseStroke,
                dash: s.dashed ? [5, 3] : undefined,
                spanGaps: false,
                points: { show: false },
            });
        }
    } else {
        // Smooth vertical gradients & monotone curves are rendered in drawAxes for smooth overlap;
        // keeping series registered preserves auto-scaling, hover tooltips, cursor dots, and drag-zoom.
        series.push({
            label: 'Inbound',
            stroke: pal.inStroke,
            width: baseStroke,
            paths: () => null,
            spanGaps: false,
            points: { show: false },
        });
        series.push({
            label: 'Outbound',
            stroke: pal.outStroke,
            width: baseStroke,
            paths: () => null,
            spanGaps: false,
            points: { show: false },
        });
    }

    return {
        width: Math.max(120, width),
        height: Math.max(100, height),
        legend: { show: false },
        cursor: {
            drag: { x: true, y: false, uni: 12 },
            points: { size: 6 },
        },
        scales: {
            x: { time: false },
            y: {
                auto: props.panel.yAxisMode !== 'capacity',
                range: (_u, dataMin, dataMax) => {
                    if (mirrored) {
                        if (props.panel.yAxisMode === 'capacity' && props.panel.capacityBps > 0) {
                            return [-props.panel.capacityBps, props.panel.capacityBps];
                        }
                        const top = Math.max(1_000_000, (dataMax && dataMax > 0 ? dataMax : 1_000_000) * 1.15);
                        const maxOut = Math.abs(Math.min(0, dataMin || 0));
                        const bottom = -Math.max(top * 0.25, maxOut * 1.15);
                        return [bottom, top];
                    }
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
                splits: (_u, _axisIdx, scaleMin, scaleMax) => {
                    const effectiveRange = isTimeZoomed.value ? 'custom' : props.rangeLabel;
                    return computeTimeSplits(scaleMin, scaleMax, effectiveRange, props.timezone);
                },
                values: (_u, splits) => {
                    const effectiveRange = isTimeZoomed.value ? 'custom' : props.rangeLabel;
                    return splits.map((v) => formatAxisTick(Math.round(v), effectiveRange, props.timezone));
                },
            },
            {
                stroke: axisText,
                font: '12px ui-monospace, SFMono-Regular, Menlo, monospace',
                grid: { stroke: gridColor, width: 1 },
                ticks: { show: false },
                size: 48,
                values: (_u, splits) => splits.map((v) => formatBps(Math.abs(v))),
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
            setScale: [
                (u, key) => {
                    if (key === 'x') {
                        updateZoomFlag(u);
                    }
                },
            ],
            drawAxes: [
                (u) => {
                    if (props.panel.overlaySeries) return;
                    const ts = props.panel.timestamps;
                    if (ts.length < 2) return;

                    const inArr = props.panel.inBps ?? [];
                    const outArr = props.panel.outBps ?? [];
                    const xMin = u.scales.x?.min ?? ts[0] ?? 0;
                    const xMax = u.scales.x?.max ?? ts[ts.length - 1] ?? xMin;

                    // Restrict drawing to visible slice (+1 neighbor each side for seamless clipping)
                    let iStart = 0;
                    while (iStart < ts.length - 1 && (ts[iStart + 1] ?? 0) < xMin) iStart++;
                    let iEnd = ts.length - 1;
                    while (iEnd > iStart && (ts[iEnd - 1] ?? 0) > xMax) iEnd--;

                    const ctx = u.ctx;
                    const { left, top, width: bWidth, height: bHeight } = u.bbox;
                    ctx.save();
                    ctx.beginPath();
                    ctx.rect(left, top, bWidth, bHeight);
                    ctx.clip();

                    const activePal = resolveGraphPalette(
                        props.colorPalette,
                        props.theme === 'light',
                        props.customInColor,
                        props.customOutColor,
                    );

                    drawSmoothInOutGraph(
                        ctx,
                        ts.length,
                        inArr,
                        outArr,
                        (idx) => u.valToPos(ts[idx] ?? 0, 'x', true),
                        (bps) => u.valToPos(bps, 'y', true),
                        activePal,
                        {
                            startIdx: iStart,
                            endIdx: iEnd,
                            graphStyle: props.graphStyle,
                            curveMode: props.curveMode,
                            lineWidth: props.lineWidth,
                            pxRatio: uPlot.pxRatio || 1,
                            plotLeft: left,
                            plotRight: left + bWidth,
                            zeroLineColor: props.theme === 'light' ? 'rgba(15, 23, 42, 0.28)' : 'rgba(148, 163, 184, 0.35)',
                        },
                    );

                    ctx.restore();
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

                    ctx.save();
                    ctx.beginPath();
                    ctx.rect(left, top, bWidth, bHeight);
                    ctx.clip();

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

                    // 95th percentile dashed line (Single / Aggregate, soft non-neon rose)
                    if (!props.panel.overlaySeries && props.panel.show95th && props.panel.stats) {
                        const p95 = props.panel.stats.in.p95;
                        const yPos = Math.round(u.valToPos(p95, 'y', true)) + 0.5;
                        if (yPos >= top && yPos <= top + bHeight) {
                            const activePal = resolveGraphPalette(
                                props.colorPalette,
                                props.theme === 'light',
                                props.customInColor,
                                props.customOutColor,
                            );
                            ctx.save();
                            ctx.setLineDash([4, 4]);
                            ctx.strokeStyle = hexToRgba(activePal.p95Stroke, 0.72);
                            ctx.lineWidth = 1;
                            ctx.beginPath();
                            ctx.moveTo(left, yPos);
                            ctx.lineTo(left + bWidth, yPos);
                            ctx.stroke();
                            ctx.restore();
                        }
                    }

                    ctx.restore();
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
    return `${props.theme}|${props.colorPalette}|${props.customInColor ?? ''}|${props.customOutColor ?? ''}|${props.graphStyle}|${props.curveMode}|${props.lineWidth}|${props.panel.type}|${props.panel.yAxisMode}|${props.panel.show95th ? 1 : 0}|${overlaySig}`;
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
    const h = rect.height > 0 ? rect.height : props.height;
    lastStructureKey = computeStructureKey();
    isTimeZoomed.value = false;
    emit('zoomChange', false);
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
    () => props.height,
    (nextH) => {
        if (plot && containerEl.value) {
            const rect = containerEl.value.getBoundingClientRect();
            plot.setSize({
                width: Math.max(120, Math.floor(rect.width || 360)),
                height: Math.max(100, Math.floor(nextH)),
            });
        }
    },
);

watch(
    () => [
        props.panel,
        props.theme,
        props.rangeLabel,
        props.colorPalette,
        props.customInColor,
        props.customOutColor,
        props.graphStyle,
        props.curveMode,
        props.lineWidth,
    ],
    () => {
        const rangeChanged = props.rangeLabel !== lastRangeLabel;
        lastRangeLabel = props.rangeLabel;
        const nextKey = computeStructureKey();
        if (plot && nextKey === lastStructureKey) {
            if (rangeChanged || !isTimeZoomed.value) {
                plot.setData(buildAlignedData(), true);
                if (rangeChanged && isTimeZoomed.value) {
                    isTimeZoomed.value = false;
                    emit('zoomChange', false);
                }
            } else {
                // Keep active drag-zoom window intact during live background telemetry refreshes
                plot.setData(buildAlignedData(), false);
            }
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
    <div
        class="relative w-full px-1 pt-1"
        :style="{ height: `${height}px` }"
        @mouseleave="hoverIdx = null"
        @dblclick.stop="resetZoom"
    >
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
