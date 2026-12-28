<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    DEFAULT_CURVE_MODE,
    DEFAULT_GRAPH_PALETTE,
    DEFAULT_GRAPH_STYLE,
    DEFAULT_LINE_WIDTH,
    formatBps,
    formatCapacity,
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
import TimeSeriesChart from '@/tv/components/TimeSeriesChart.vue';

const props = withDefaults(
    defineProps<{
        panel: PanelTelemetry;
        rangeLabel: string;
        theme: ThemeMode;
        timezone: string;
        chartHeight?: number;
        allowColSpan?: boolean;
        colorPalette?: GraphPaletteId;
        customInColor?: string | null;
        customOutColor?: string | null;
        graphStyle?: GraphStyle;
        curveMode?: GraphCurveMode;
        lineWidth?: GraphLineWidth;
    }>(),
    {
        chartHeight: 176,
        allowColSpan: false,
        colorPalette: DEFAULT_GRAPH_PALETTE,
        customInColor: null,
        customOutColor: null,
        graphStyle: DEFAULT_GRAPH_STYLE,
        curveMode: DEFAULT_CURVE_MODE,
        lineWidth: DEFAULT_LINE_WIDTH,
    },
);

const emit = defineEmits<{
    contextmenu: [ev: MouseEvent, panel: PanelTelemetry];
    inspect: [panel: PanelTelemetry];
}>();

const chartRef = ref<InstanceType<typeof TimeSeriesChart> | null>(null);
const timeZoomed = ref(false);

const pal = computed(() =>
    resolveGraphPalette(
        props.colorPalette,
        props.theme === 'light',
        props.customInColor,
        props.customOutColor,
    ),
);

const borderClass = computed(() => {
    if (props.panel.status === 'down') return 'border-red-500';
    if (props.panel.status === 'stale' || props.panel.status === 'offline') return 'border-amber-500/80';
    return 'border-[var(--lg-border)]';
});

const statusLabel = computed(() => {
    const cap = formatCapacity(props.panel.capacityBps);
    if (props.panel.status === 'down') return 'DEVICE DOWN · 0%';
    if (props.panel.status === 'offline') return `${cap} · OFFLINE ${props.panel.staleMinutes ?? 1}m`;
    if (props.panel.status === 'stale') return `${cap} · STALE ${props.panel.staleMinutes ?? 1}m`;
    return `${cap} · ${props.panel.utilizationPct.toFixed(1)}%`;
});

const spanStyle = computed(() => {
    if (!props.allowColSpan || props.panel.colSpan <= 1) return undefined;
    return { gridColumn: `span ${props.panel.colSpan} / span ${props.panel.colSpan}` };
});

function handleResetZoom(): void {
    chartRef.value?.resetZoom();
}
</script>

<template>
    <article
        class="group rounded-lg border bg-[var(--lg-card)] overflow-hidden flex flex-col"
        :class="borderClass"
        :style="spanStyle"
        @contextmenu.prevent="emit('contextmenu', $event, panel)"
    >
        <div class="h-[2px] w-full shrink-0" :style="{ backgroundColor: panel.scaleColor }"></div>
        <div class="px-3 py-1.5 flex items-center justify-between gap-2 border-b border-[var(--lg-border)] shrink-0">
            <button
                type="button"
                class="flex items-center gap-2 min-w-0 text-left hover:text-[var(--lg-primary)] transition-colors"
                title="Click to inspect &amp; zoom graph"
                @click="emit('inspect', panel)"
            >
                <span
                    v-if="panel.iconUrl"
                    class="inline-flex items-center justify-center rounded bg-white/95 px-1 py-0.5 shrink-0 border border-black/10"
                >
                    <img
                        :src="panel.iconUrl"
                        alt=""
                        class="h-4 w-auto max-w-[44px] object-contain"
                    />
                </span>
                <span class="text-xs font-semibold truncate text-[var(--lg-fg)] group-hover:text-[var(--lg-primary)]">
                    {{ panel.title }}
                </span>
            </button>

            <div class="flex items-center gap-1.5 shrink-0">
                <button
                    v-if="timeZoomed"
                    type="button"
                    title="Reset time zoom"
                    class="rounded border border-amber-500/50 bg-amber-500/15 px-1.5 py-0.5 text-xs font-semibold text-amber-500 hover:bg-amber-500/25"
                    @click.stop="handleResetZoom"
                >
                    Reset
                </button>
                <span class="text-xs tabular-nums font-semibold" :style="{ color: panel.scaleColor }">
                    {{ statusLabel }}
                </span>
                <button
                    type="button"
                    title="Inspect graph"
                    aria-label="Inspect graph"
                    class="rounded px-1 py-0.5 text-xs text-[var(--lg-muted)] opacity-0 transition-opacity hover:bg-[var(--lg-accent)] hover:text-[var(--lg-fg)] group-hover:opacity-100 focus:opacity-100"
                    @click.stop="emit('inspect', panel)"
                >
                    ⤢
                </button>
            </div>
        </div>

        <TimeSeriesChart
            ref="chartRef"
            :panel="panel"
            :range-label="rangeLabel"
            :theme="theme"
            :timezone="timezone"
            :height="chartHeight"
            :color-palette="colorPalette"
            :custom-in-color="customInColor"
            :custom-out-color="customOutColor"
            :graph-style="graphStyle"
            :curve-mode="curveMode"
            :line-width="lineWidth"
            @zoom-change="timeZoomed = $event"
        />

        <!-- Overlay Legend Footer -->
        <div
            v-if="panel.overlaySeries"
            class="px-3 py-1.5 border-t border-[var(--lg-border)] bg-[var(--lg-bg)]/40 text-xs tabular-nums grid grid-cols-2 gap-x-3 gap-y-0.5 shrink-0"
        >
            <div
                v-for="(s, idx) in panel.overlaySeries"
                :key="idx"
                class="flex items-center justify-between gap-1.5 min-w-0"
            >
                <span class="inline-flex items-center gap-1.5 truncate text-[var(--lg-fg)]">
                    <span class="w-2 h-2 rounded-sm shrink-0" :style="{ backgroundColor: s.color }"></span>
                    <span class="truncate">{{ s.label }}</span>
                </span>
                <span class="shrink-0 text-[var(--lg-muted)]">
                    <strong class="text-[var(--lg-fg)]">{{ formatBps(s.stats.cur) }}</strong>
                </span>
            </div>
        </div>

        <!-- Single / Aggregate Stats Footer -->
        <div
            v-else-if="panel.stats"
            class="px-3 py-1.5 border-t border-[var(--lg-border)] bg-[var(--lg-bg)]/40 text-xs tabular-nums space-y-0.5 shrink-0"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="font-semibold w-8" :style="{ color: pal.inStroke }">IN</span>
                <span class="text-[var(--lg-muted)]">Cur <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.cur) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Avg <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.avg) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Max <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.max) }}</strong></span>
                <span v-if="panel.show95th" class="text-[var(--lg-muted)]">95th <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.p95) }}</strong></span>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="font-semibold w-8" :style="{ color: pal.outStroke }">OUT</span>
                <span class="text-[var(--lg-muted)]">Cur <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.cur) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Avg <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.avg) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Max <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.max) }}</strong></span>
                <span v-if="panel.show95th" class="text-[var(--lg-muted)]">95th <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.p95) }}</strong></span>
            </div>
        </div>
    </article>
</template>
