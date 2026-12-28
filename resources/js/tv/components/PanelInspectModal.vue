<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    DEFAULT_CURVE_MODE,
    DEFAULT_GRAPH_PALETTE,
    DEFAULT_GRAPH_STYLE,
    DEFAULT_LINE_WIDTH,
    formatBps,
    formatCapacity,
    resolveGraphPalette,
    TV_TIMEFRAMES,
} from '@/shared/format';
import type {
    GraphCurveMode,
    GraphLineWidth,
    GraphPaletteId,
    GraphStyle,
    PanelTelemetry,
    ThemeMode,
    TvTelemetryPayload,
} from '@/shared/types';
import TimeSeriesChart from '@/tv/components/TimeSeriesChart.vue';
import { copyOrDownloadPanelPng } from '@/tv/utils/pngExport';

const props = withDefaults(
    defineProps<{
        panel: PanelTelemetry | null;
        initialRange: string;
        dataUrl: string;
        token: string | null;
        theme: ThemeMode;
        timezone: string;
        colorPalette?: GraphPaletteId;
        customInColor?: string | null;
        customOutColor?: string | null;
        graphStyle?: GraphStyle;
        curveMode?: GraphCurveMode;
        lineWidth?: GraphLineWidth;
    }>(),
    {
        colorPalette: DEFAULT_GRAPH_PALETTE,
        customInColor: null,
        customOutColor: null,
        graphStyle: DEFAULT_GRAPH_STYLE,
        curveMode: DEFAULT_CURVE_MODE,
        lineWidth: DEFAULT_LINE_WIDTH,
    },
);

const emit = defineEmits<{
    close: [];
}>();

const modalRange = ref(props.initialRange || '3h');
const activePanel = ref<PanelTelemetry | null>(props.panel);
const loading = ref(false);
const timeZoomed = ref(false);
const exportStatus = ref<string | null>(null);
const chartRef = ref<InstanceType<typeof TimeSeriesChart> | null>(null);
let fetchController: AbortController | null = null;

const pal = computed(() =>
    resolveGraphPalette(
        props.colorPalette,
        props.theme === 'light',
        props.customInColor,
        props.customOutColor,
    ),
);

const statusText = computed(() => {
    const p = activePanel.value;
    if (!p) return '';
    const cap = formatCapacity(p.capacityBps);
    if (p.status === 'down') return 'DEVICE DOWN · 0%';
    if (p.status === 'offline') return `${cap} · OFFLINE ${p.staleMinutes ?? 1}m`;
    if (p.status === 'stale') return `${cap} · STALE ${p.staleMinutes ?? 1}m`;
    return `${cap} · ${p.utilizationPct.toFixed(1)}%`;
});

const libreNmsPortUrl = computed(() => {
    const p = activePanel.value;
    if (p?.primaryDeviceId && p?.primaryPortId) {
        return `/device/device=${p.primaryDeviceId}/tab=port/port=${p.primaryPortId}/`;
    }
    return null;
});

async function loadPanelRange(range: string): Promise<void> {
    const base = props.panel;
    if (!base) return;
    modalRange.value = range;
    if (!base.id) {
        activePanel.value = base;
        return;
    }

    fetchController?.abort('superseded');
    const controller = new AbortController();
    fetchController = controller;
    loading.value = true;

    try {
        const url = new URL(props.dataUrl, window.location.origin);
        url.searchParams.set('range', range);
        url.searchParams.set('panel', String(base.id));
        if (props.token) {
            url.searchParams.set('token', props.token);
        }
        const res = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        });
        if (!res.ok) return;
        const payload = (await res.json()) as TvTelemetryPayload;
        if (fetchController !== controller) return;
        const found = payload.panels[0];
        if (found) {
            activePanel.value = found;
        }
    } catch {
        // Keep current series on transient failure
    } finally {
        if (fetchController === controller) {
            loading.value = false;
            fetchController = null;
        }
    }
}

async function handleExport(mode: 'copy' | 'save'): Promise<void> {
    if (!activePanel.value) return;
    const outcome = await copyOrDownloadPanelPng(
        activePanel.value,
        modalRange.value,
        props.theme,
        props.timezone,
        mode,
        {
            paletteId: props.colorPalette,
            customInColor: props.customInColor,
            customOutColor: props.customOutColor,
            graphStyle: props.graphStyle,
            curveMode: props.curveMode,
            lineWidth: props.lineWidth,
        },
    );
    exportStatus.value = outcome === 'copied' ? 'Copied PNG' : 'Saved PNG';
    window.setTimeout(() => {
        exportStatus.value = null;
    }, 1800);
}

watch(
    () => props.panel,
    (next) => {
        activePanel.value = next;
        modalRange.value = props.initialRange || '3h';
        timeZoomed.value = false;
    },
);

onBeforeUnmount(() => {
    fetchController?.abort('unmount');
});
</script>

<template>
    <div
        v-if="panel && activePanel"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-3 md:p-6"
        @click.self="emit('close')"
    >
        <div class="flex w-full max-w-6xl max-h-[92vh] flex-col overflow-hidden rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] text-[var(--lg-fg)] shadow-2xl">
            <div class="h-[3px] w-full shrink-0" :style="{ backgroundColor: activePanel.scaleColor }"></div>

            <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-[var(--lg-border)] px-4 py-3 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span
                        v-if="activePanel.iconUrl"
                        class="inline-flex items-center justify-center rounded bg-white/95 px-1.5 py-0.5 shrink-0 border border-black/10"
                    >
                        <img :src="activePanel.iconUrl" alt="" class="h-4 w-auto max-w-[48px] object-contain" />
                    </span>
                    <h2 class="text-sm font-semibold truncate">{{ activePanel.title }}</h2>
                    <span class="text-xs font-semibold tabular-nums shrink-0" :style="{ color: activePanel.scaleColor }">
                        {{ statusText }}
                    </span>
                    <span v-if="loading" class="text-xs text-[var(--lg-muted)]">Loading…</span>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <div class="inline-flex items-center rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] p-0.5 tabular-nums">
                        <button
                            v-for="r in TV_TIMEFRAMES"
                            :key="r"
                            type="button"
                            class="px-2 py-0.5 rounded text-xs transition-colors"
                            :class="modalRange === r
                                ? 'font-semibold bg-[var(--lg-primary)] text-[var(--lg-primary-fg)]'
                                : 'text-[var(--lg-muted)] hover:text-[var(--lg-fg)]'"
                            @click="loadPanelRange(r)"
                        >
                            {{ r }}
                        </button>
                    </div>

                    <button
                        v-if="timeZoomed"
                        type="button"
                        class="rounded-md border border-amber-500/50 bg-amber-500/15 px-2.5 py-1 text-xs font-semibold text-amber-500 hover:bg-amber-500/25"
                        @click="chartRef?.resetZoom()"
                    >
                        Reset Zoom
                    </button>

                    <button
                        type="button"
                        class="rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1 text-xs hover:bg-[var(--lg-accent)]"
                        @click="handleExport('copy')"
                    >
                        {{ exportStatus ?? 'Copy PNG' }}
                    </button>

                    <a
                        v-if="libreNmsPortUrl"
                        :href="libreNmsPortUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1 text-xs hover:bg-[var(--lg-accent)]"
                    >
                        LibreNMS Port ↗
                    </a>

                    <button
                        type="button"
                        class="rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1 text-xs font-medium hover:bg-[var(--lg-accent)]"
                        @click="emit('close')"
                    >
                        Close
                    </button>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto p-4 space-y-3">
                <div class="rounded-lg border border-[var(--lg-border)] bg-[var(--lg-bg)]/50 p-2">
                    <TimeSeriesChart
                        ref="chartRef"
                        :panel="activePanel"
                        :range-label="modalRange"
                        :theme="theme"
                        :timezone="timezone"
                        :height="360"
                        :color-palette="colorPalette"
                        :custom-in-color="customInColor"
                        :custom-out-color="customOutColor"
                        :graph-style="graphStyle"
                        :curve-mode="curveMode"
                        :line-width="lineWidth"
                        @zoom-change="timeZoomed = $event"
                    />
                </div>

                <div
                    v-if="activePanel.overlaySeries"
                    class="rounded-lg border border-[var(--lg-border)] bg-[var(--lg-bg)]/50 p-3 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 text-xs tabular-nums"
                >
                    <div
                        v-for="(s, idx) in activePanel.overlaySeries"
                        :key="idx"
                        class="flex items-center justify-between gap-2 rounded border border-[var(--lg-border)] bg-[var(--lg-card)] px-3 py-2"
                    >
                        <span class="inline-flex items-center gap-2 truncate">
                            <span class="h-2.5 w-2.5 rounded-sm shrink-0" :style="{ backgroundColor: s.color }"></span>
                            <span class="truncate font-medium">{{ s.label }}</span>
                        </span>
                        <span class="text-[var(--lg-muted)] shrink-0">
                            Cur <strong class="text-[var(--lg-fg)]">{{ formatBps(s.stats.cur) }}</strong> · Max <strong class="text-[var(--lg-fg)]">{{ formatBps(s.stats.max) }}</strong>
                        </span>
                    </div>
                </div>

                <div
                    v-else-if="activePanel.stats"
                    class="rounded-lg border border-[var(--lg-border)] bg-[var(--lg-bg)]/50 px-4 py-2.5 text-xs tabular-nums grid grid-cols-1 md:grid-cols-2 gap-3"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold w-10" :style="{ color: pal.inStroke }">IN</span>
                        <span class="text-[var(--lg-muted)]">Cur <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.in.cur) }}</strong></span>
                        <span class="text-[var(--lg-muted)]">Avg <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.in.avg) }}</strong></span>
                        <span class="text-[var(--lg-muted)]">Max <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.in.max) }}</strong></span>
                        <span v-if="activePanel.show95th" class="text-[var(--lg-muted)]">95th <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.in.p95) }}</strong></span>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold w-10" :style="{ color: pal.outStroke }">OUT</span>
                        <span class="text-[var(--lg-muted)]">Cur <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.out.cur) }}</strong></span>
                        <span class="text-[var(--lg-muted)]">Avg <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.out.avg) }}</strong></span>
                        <span class="text-[var(--lg-muted)]">Max <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.out.max) }}</strong></span>
                        <span v-if="activePanel.show95th" class="text-[var(--lg-muted)]">95th <strong class="text-[var(--lg-fg)]">{{ formatBps(activePanel.stats.out.p95) }}</strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
