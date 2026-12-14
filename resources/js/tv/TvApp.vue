<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { TV_TIMEFRAMES } from '@/shared/format';
import type { PanelTelemetry, TvBootstrap, TvDashboardLink, TvTelemetryPayload } from '@/shared/types';
import DashboardSwitcherModal from '@/tv/components/DashboardSwitcherModal.vue';
import DisplaySettingsDrawer from '@/tv/components/DisplaySettingsDrawer.vue';
import GraphCard from '@/tv/components/GraphCard.vue';
import KeyboardShortcutsModal, { isEditableTarget } from '@/tv/components/KeyboardShortcutsModal.vue';
import PanelInspectModal from '@/tv/components/PanelInspectModal.vue';
import TvTopbar from '@/tv/components/TvTopbar.vue';
import { copyOrDownloadPanelPng } from '@/tv/utils/pngExport';
import {
    buildTvShareUrl,
    defaultTvPrefs,
    loadTvPrefs,
    resolveTvGrid,
    saveTvPrefs,
    stepProportionalGridZoom,
    type TvDisplayPrefs,
} from '@/tv/utils/tvLayout';

const props = defineProps<{
    bootstrap: TvBootstrap;
}>();

function resolveInitialRange(): string {
    if (typeof window !== 'undefined') {
        const qRange = new URLSearchParams(window.location.search).get('range');
        if (qRange && ((TV_TIMEFRAMES as readonly string[]).includes(qRange) || qRange === '48h')) {
            return qRange;
        }
    }
    return props.bootstrap.defaultTimeframe || '3h';
}

const activeRange = ref(resolveInitialRange());
const customWindow = ref<{ from: number; to: number } | null>(null);
const panels = ref<PanelTelemetry[]>([]);
const isOffline = ref(false);
const cursorHidden = ref(false);

const prefs = ref<TvDisplayPrefs>(
    loadTvPrefs(
        props.bootstrap.slug,
        props.bootstrap,
        typeof window !== 'undefined' ? window.location.search : '',
    ),
);

const pageIndex = ref(0);
const rotatePaused = ref(false);
const searchOpen = ref(false);
const searchQuery = ref('');
const alertOnly = ref(false);
const showDrawer = ref(false);
const showShortcuts = ref(false);
const showSwitcher = ref(false);
const switcherIdx = ref(0);
const inspectPanel = ref<PanelTelemetry | null>(null);
const hudMessage = ref<string | null>(null);
const contextMenu = ref<{ x: number; y: number; panel: PanelTelemetry } | null>(null);

const topbarRef = ref<InstanceType<typeof TvTopbar> | null>(null);
const stageEl = ref<HTMLDivElement | null>(null);
const stageBox = ref<{ width: number; height: number }>({
    width: typeof window !== 'undefined' ? Math.max(320, window.innerWidth - 48) : 1440,
    height: typeof window !== 'undefined' ? Math.max(240, window.innerHeight - 108) : 820,
});

let refreshTimer: number | null = null;
let cursorTimer: number | null = null;
let rotateTimer: number | null = null;
let hudTimer: number | null = null;
let activeController: AbortController | null = null;
let stageObserver: ResizeObserver | null = null;
let wheelAccum = 0;
let offlineTrailingAppended = false;
let lastSyncSec = Math.floor(Date.now() / 1000);

const accessibleDashboards = computed<TvDashboardLink[]>(() => {
    const raw = props.bootstrap.dashboards;
    if (raw && raw.length > 0) return raw;
    if (props.bootstrap.carouselSlides.length > 0) return props.bootstrap.carouselSlides;
    return [{ slug: props.bootstrap.slug, title: props.bootstrap.title, panelCount: panels.value.length }];
});

const hasMultipleDashboards = computed(() => accessibleDashboards.value.length > 1);

function isAlertPanel(p: PanelTelemetry): boolean {
    return p.status === 'down' || p.status === 'stale' || p.status === 'offline' || p.utilizationPct >= 80;
}

const filteredPanels = computed<PanelTelemetry[]>(() => {
    let list = panels.value;
    if (alertOnly.value) {
        list = list.filter(isAlertPanel);
    }
    const q = searchQuery.value.trim().toLowerCase();
    if (q !== '') {
        list = list.filter((p) => p.title.toLowerCase().includes(q));
    }
    return list;
});

const resolvedGrid = computed(() =>
    resolveTvGrid(
        prefs.value,
        stageBox.value.width,
        stageBox.value.height,
        Math.max(1, filteredPanels.value.length),
        props.bootstrap.layoutCols,
    ),
);

const totalPages = computed(() => {
    if (!resolvedGrid.value.isSlides) return 1;
    const perPage = Math.max(1, resolvedGrid.value.cardsPerPage);
    return Math.max(1, Math.ceil(filteredPanels.value.length / perPage));
});

const visiblePanels = computed<PanelTelemetry[]>(() => {
    const list = filteredPanels.value;
    if (!resolvedGrid.value.isSlides) return list;
    const perPage = Math.max(1, resolvedGrid.value.cardsPerPage);
    const safePage = Math.max(0, Math.min(totalPages.value - 1, pageIndex.value));
    return list.slice(safePage * perPage, (safePage + 1) * perPage);
});

const gridStyle = computed(() => ({
    gridTemplateColumns: `repeat(${resolvedGrid.value.cols}, minmax(0, 1fr))`,
}));

const shareUrl = computed(() =>
    buildTvShareUrl(
        props.bootstrap.slug,
        prefs.value,
        activeRange.value,
        props.bootstrap.token,
        typeof window !== 'undefined' ? window.location.origin : 'http://localhost',
    ),
);

const canRotateNow = computed(() => {
    if (prefs.value.rotateSec <= 0) return false;
    if (totalPages.value > 1) return true;
    return prefs.value.rotateScope === 'all' && hasMultipleDashboards.value;
});

const canNavigatePagesOrDashboards = computed(() => totalPages.value > 1 || hasMultipleDashboards.value);

function flashHud(msg: string): void {
    hudMessage.value = msg;
    if (hudTimer !== null) window.clearTimeout(hudTimer);
    hudTimer = window.setTimeout(() => {
        hudMessage.value = null;
    }, 1500);
}

function navigateToDashboard(targetSlug: string): void {
    if (targetSlug === props.bootstrap.slug) return;
    const nextUrl = new URL(`/grapher/tv/${targetSlug}`, window.location.origin);
    if (props.bootstrap.token) {
        nextUrl.searchParams.set('token', props.bootstrap.token);
    }
    if (activeRange.value !== 'custom') {
        nextUrl.searchParams.set('range', activeRange.value);
    }
    window.location.href = nextUrl.toString();
}

function stepDashboard(dir: -1 | 1): void {
    const list = accessibleDashboards.value;
    if (list.length <= 1) return;
    const curIdx = Math.max(0, list.findIndex((d) => d.slug === props.bootstrap.slug));
    const next = list[(curIdx + dir + list.length) % list.length];
    if (next) {
        navigateToDashboard(next.slug);
    }
}

function stepPage(dir: -1 | 1, allowDashboardJump = true): void {
    if (totalPages.value > 1) {
        if (dir > 0) {
            if (pageIndex.value < totalPages.value - 1) {
                pageIndex.value += 1;
                flashHud(`Page ${pageIndex.value + 1}/${totalPages.value}`);
                return;
            }
            if (allowDashboardJump && hasMultipleDashboards.value) {
                stepDashboard(1);
                return;
            }
            pageIndex.value = 0;
            flashHud(`Page 1/${totalPages.value}`);
            return;
        }

        if (pageIndex.value > 0) {
            pageIndex.value -= 1;
            flashHud(`Page ${pageIndex.value + 1}/${totalPages.value}`);
            return;
        }
        if (allowDashboardJump && hasMultipleDashboards.value) {
            stepDashboard(-1);
            return;
        }
        pageIndex.value = totalPages.value - 1;
        flashHud(`Page ${totalPages.value}/${totalPages.value}`);
        return;
    }

    if (allowDashboardJump && hasMultipleDashboards.value) {
        stepDashboard(dir);
    }
}

function updatePrefs(next: TvDisplayPrefs): void {
    prefs.value = next;
    pageIndex.value = 0;
    saveTvPrefs(props.bootstrap.slug, next);
    restartRotateTimer();
}

function resetAllPrefs(): void {
    const reset = defaultTvPrefs(props.bootstrap);
    searchQuery.value = '';
    searchOpen.value = false;
    alertOnly.value = false;
    rotatePaused.value = false;
    updatePrefs(reset);
    flashHud('Display settings reset');
}

function stepGridZoom(dir: -1 | 1): void {
    const res = stepProportionalGridZoom(prefs.value.gridZoom, dir, {
        width: stageBox.value.width,
        height: stageBox.value.height,
        maxItems: Math.max(1, filteredPanels.value.length),
        scrollMode: prefs.value.flow === 'scroll',
        currentCols: resolvedGrid.value.cols,
        currentRows: resolvedGrid.value.rows,
    });
    updatePrefs({
        ...prefs.value,
        gridZoom: res.gridZoom,
    });
    const label =
        prefs.value.flow === 'scroll'
            ? `Zoom: ${res.step.cols} Col${res.step.cols === 1 ? '' : 's'}`
            : `Zoom: ${res.step.cols}×${res.step.rows} (${res.step.cols * res.step.rows}/page)`;
    flashHud(label);
}

function resetGridZoom(): void {
    updatePrefs({
        ...prefs.value,
        mode: 'auto',
        gridZoom: 0,
    });
    flashHud('Zoom: Auto Best-Fit');
}

function toggleFullscreen(): void {
    if (typeof document === 'undefined') return;
    if (!document.fullscreenElement) {
        void document.documentElement.requestFullscreen?.().catch(() => {});
    } else {
        void document.exitFullscreen?.().catch(() => {});
    }
}

function toggleRotatePause(): void {
    if (prefs.value.rotateSec <= 0) {
        if (totalPages.value > 1 || hasMultipleDashboards.value) {
            rotatePaused.value = false;
            updatePrefs({
                ...prefs.value,
                rotateSec: 30,
                rotateScope: totalPages.value > 1 ? 'dashboard' : 'all',
            });
            flashHud('Auto-Carousel: ON (30s)');
        }
        return;
    }
    rotatePaused.value = !rotatePaused.value;
    flashHud(rotatePaused.value ? 'Auto-Carousel: Paused' : `Auto-Carousel: Playing (${prefs.value.rotateSec}s)`);
}

function restartRotateTimer(): void {
    if (rotateTimer !== null) {
        window.clearInterval(rotateTimer);
        rotateTimer = null;
    }
    if (prefs.value.rotateSec <= 0) return;

    const intervalMs = Math.max(15, prefs.value.rotateSec) * 1000;
    rotateTimer = window.setInterval(() => {
        if (document.hidden || rotatePaused.value || inspectPanel.value || showDrawer.value || showSwitcher.value) {
            return;
        }
        const allowCrossDashboard = prefs.value.rotateScope === 'all' && hasMultipleDashboards.value;
        if (totalPages.value > 1) {
            if (pageIndex.value < totalPages.value - 1) {
                pageIndex.value += 1;
            } else if (allowCrossDashboard) {
                stepDashboard(1);
            } else {
                // Single-dashboard page carousel wraps cleanly to Page 1
                pageIndex.value = 0;
            }
        } else if (allowCrossDashboard) {
            stepDashboard(1);
        }
    }, intervalMs);
}

function buildFetchUrl(): string {
    const url = new URL(props.bootstrap.dataUrl, window.location.origin);
    url.searchParams.set('range', activeRange.value);
    if (activeRange.value === 'custom' && customWindow.value) {
        url.searchParams.set('from', String(customWindow.value.from));
        url.searchParams.set('to', String(customWindow.value.to));
    }
    if (props.bootstrap.token) {
        url.searchParams.set('token', props.bootstrap.token);
    }

    return url.toString();
}

async function fetchTelemetry(): Promise<void> {
    if (activeController) {
        activeController.abort('superseded');
    }
    const controller = new AbortController();
    activeController = controller;
    let timedOut = false;
    const timeoutId = window.setTimeout(() => {
        timedOut = true;
        controller.abort('timeout');
    }, 12_000);

    try {
        const res = await fetch(buildFetchUrl(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        });
        if (!res.ok) {
            throw new Error(`HTTP ${res.status}`);
        }
        const payload = (await res.json()) as TvTelemetryPayload;
        if (activeController !== controller) {
            return;
        }
        panels.value = payload.panels;
        isOffline.value = false;
        offlineTrailingAppended = false;
        lastSyncSec = payload.generatedAt || Math.floor(Date.now() / 1000);
    } catch {
        if (controller.signal.aborted && !timedOut) {
            return;
        }

        isOffline.value = true;
        const nowSec = Math.floor(Date.now() / 1000);
        const staleMins = Math.max(1, Math.round((nowSec - lastSyncSec) / 60));

        panels.value = panels.value.map((p) => {
            const ts = [...p.timestamps];
            const inArr = p.inBps ? [...p.inBps] : undefined;
            const outArr = p.outBps ? [...p.outBps] : undefined;
            const overlay = p.overlaySeries?.map((s) => ({ ...s, values: [...s.values] }));

            if (ts.length > 0) {
                if (offlineTrailingAppended) {
                    ts[ts.length - 1] = Math.max(ts[ts.length - 1] ?? nowSec, nowSec);
                } else if (nowSec > (ts[ts.length - 1] ?? 0)) {
                    ts.push(nowSec);
                    inArr?.push(null);
                    outArr?.push(null);
                    overlay?.forEach((s) => s.values.push(null));
                }
            }

            return {
                ...p,
                status: 'offline',
                scaleColor: '#f59e0b',
                staleMinutes: staleMins,
                timestamps: ts,
                inBps: inArr,
                outBps: outArr,
                overlaySeries: overlay,
            };
        });
        offlineTrailingAppended = true;
    } finally {
        window.clearTimeout(timeoutId);
        if (activeController === controller) {
            activeController = null;
        }
    }
}

function onSelectRange(range: string): void {
    activeRange.value = range;
    customWindow.value = null;
    void fetchTelemetry();
}

function onSelectCustom(from: number, to: number): void {
    activeRange.value = 'custom';
    customWindow.value = { from, to };
    void fetchTelemetry();
}

function openContextMenu(ev: MouseEvent, panel: PanelTelemetry): void {
    contextMenu.value = {
        x: Math.min(window.innerWidth - 210, ev.clientX),
        y: Math.min(window.innerHeight - 160, ev.clientY),
        panel,
    };
}

async function handleExportPng(mode: 'copy' | 'save'): Promise<void> {
    const target = contextMenu.value;
    contextMenu.value = null;
    if (!target) return;
    const outcome = await copyOrDownloadPanelPng(
        target.panel,
        activeRange.value,
        props.bootstrap.theme,
        props.bootstrap.timezone,
        mode,
    );
    flashHud(outcome === 'copied' ? 'Copied PNG to clipboard' : 'Saved PNG');
}

function openContextInspect(): void {
    const target = contextMenu.value;
    contextMenu.value = null;
    if (target) {
        inspectPanel.value = target.panel;
    }
}

function openContextLibreNmsPort(): void {
    const target = contextMenu.value?.panel;
    contextMenu.value = null;
    if (target?.primaryDeviceId && target?.primaryPortId) {
        window.open(
            `/device/device=${target.primaryDeviceId}/tab=port/port=${target.primaryPortId}/`,
            '_blank',
            'noopener',
        );
    }
}

function bumpCursorIdle(): void {
    cursorHidden.value = false;
    if (cursorTimer !== null) window.clearTimeout(cursorTimer);
    cursorTimer = window.setTimeout(() => {
        cursorHidden.value = true;
    }, 3500);
}

function closeContextMenu(): void {
    contextMenu.value = null;
}

function handleVisibilityChange(): void {
    if (!document.hidden) {
        void fetchTelemetry();
    }
}

function onStageWheel(e: WheelEvent): void {
    if (!(e.ctrlKey || e.metaKey)) return;
    if (inspectPanel.value || showDrawer.value || showShortcuts.value || showSwitcher.value) return;
    e.preventDefault();
    if (stageBox.value.width < 640) return;

    wheelAccum += e.deltaY;
    if (Math.abs(wheelAccum) < 35) return;
    const dir: -1 | 1 = wheelAccum < 0 ? -1 : 1;
    wheelAccum = 0;
    stepGridZoom(dir);
}

function openDashboardSwitcher(): void {
    showDrawer.value = false;
    const idx = accessibleDashboards.value.findIndex((d) => d.slug === props.bootstrap.slug);
    switcherIdx.value = idx >= 0 ? idx : 0;
    showSwitcher.value = true;
}

function onKeyDown(e: KeyboardEvent): void {
    const inInput = isEditableTarget(e.target);
    const hasModifier = e.ctrlKey || e.metaKey || e.altKey;
    const lower = e.key.toLowerCase();

    if (showSwitcher.value) {
        const count = accessibleDashboards.value.length;
        if (e.key === 'Escape' || (!hasModifier && lower === 'p')) {
            e.preventDefault();
            showSwitcher.value = false;
            return;
        }
        if (e.key === 'ArrowDown' && count > 0) {
            e.preventDefault();
            switcherIdx.value = (switcherIdx.value + 1) % count;
            return;
        }
        if (e.key === 'ArrowUp' && count > 0) {
            e.preventDefault();
            switcherIdx.value = (switcherIdx.value - 1 + count) % count;
            return;
        }
        if (e.key === 'Enter' && count > 0) {
            e.preventDefault();
            const chosen = accessibleDashboards.value[switcherIdx.value];
            showSwitcher.value = false;
            if (chosen) {
                navigateToDashboard(chosen.slug);
            }
            return;
        }
        return;
    }

    if (e.key === 'Escape') {
        if (inspectPanel.value) {
            e.preventDefault();
            inspectPanel.value = null;
            return;
        }
        if (showShortcuts.value) {
            e.preventDefault();
            showShortcuts.value = false;
            return;
        }
        if (showDrawer.value) {
            e.preventDefault();
            showDrawer.value = false;
            return;
        }
        if (searchOpen.value) {
            e.preventDefault();
            if (searchQuery.value !== '') {
                searchQuery.value = '';
                pageIndex.value = 0;
            } else {
                searchOpen.value = false;
            }
            return;
        }
        if (contextMenu.value) {
            contextMenu.value = null;
        }
        return;
    }

    if (e.key === '?' && !inInput && !hasModifier && !inspectPanel.value && !showDrawer.value) {
        e.preventDefault();
        showShortcuts.value = !showShortcuts.value;
        return;
    }

    if (!inInput && !hasModifier && !inspectPanel.value && !showShortcuts.value && (lower === 's' || e.key === ',')) {
        e.preventDefault();
        showDrawer.value = !showDrawer.value;
        return;
    }

    if (inspectPanel.value || showDrawer.value || showShortcuts.value) return;

    if ((e.ctrlKey || e.metaKey) && e.key === '0' && !inInput) {
        e.preventDefault();
        resetGridZoom();
        return;
    }

    if (((e.ctrlKey || e.metaKey) && lower === 'f') || (e.key === '/' && !inInput && !hasModifier)) {
        e.preventDefault();
        searchOpen.value = true;
        topbarRef.value?.focusSearch();
        return;
    }

    if (inInput || hasModifier) return;

    if (lower === 'p') {
        e.preventDefault();
        openDashboardSwitcher();
        return;
    }

    if (e.key === 'ArrowRight') {
        e.preventDefault();
        stepPage(1, true);
        return;
    }

    if (e.key === 'ArrowLeft') {
        e.preventDefault();
        stepPage(-1, true);
        return;
    }

    if (e.key === ' ') {
        e.preventDefault();
        toggleRotatePause();
        return;
    }

    if (lower === 'f') {
        e.preventDefault();
        toggleFullscreen();
        return;
    }

    if (lower === 'a') {
        e.preventDefault();
        alertOnly.value = !alertOnly.value;
        pageIndex.value = 0;
        flashHud(alertOnly.value ? 'Filter: Alert / Down / ≥80%' : 'Filter: All Panels');
        return;
    }

    if (e.key >= '1' && e.key <= String(TV_TIMEFRAMES.length)) {
        const target = TV_TIMEFRAMES[Number(e.key) - 1];
        if (target) {
            e.preventDefault();
            onSelectRange(target);
            flashHud(`Window: ${target}`);
        }
    }
}

function measureStage(): void {
    const el = stageEl.value;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const availH = Math.max(240, window.innerHeight - rect.top - 24);
    stageBox.value = {
        width: Math.max(320, Math.floor(rect.width - 24)),
        height: Math.floor(availH - 24),
    };
}

watch(totalPages, (tp) => {
    if (pageIndex.value >= tp) {
        pageIndex.value = Math.max(0, tp - 1);
    }
});

onMounted(() => {
    measureStage();
    if (stageEl.value && typeof ResizeObserver !== 'undefined') {
        stageObserver = new ResizeObserver(measureStage);
        stageObserver.observe(stageEl.value);
    }
    stageEl.value?.addEventListener('wheel', onStageWheel, { passive: false });

    void fetchTelemetry();
    refreshTimer = window.setInterval(() => {
        if (!document.hidden) {
            void fetchTelemetry();
        }
    }, Math.max(15, props.bootstrap.refreshSeconds) * 1000);

    restartRotateTimer();

    window.addEventListener('resize', measureStage);
    window.addEventListener('keydown', onKeyDown);
    window.addEventListener('mousemove', bumpCursorIdle);
    window.addEventListener('click', closeContextMenu);
    document.addEventListener('visibilitychange', handleVisibilityChange);
});

onBeforeUnmount(() => {
    activeController?.abort('unmount');
    stageObserver?.disconnect();
    stageEl.value?.removeEventListener('wheel', onStageWheel);
    if (refreshTimer !== null) window.clearInterval(refreshTimer);
    if (cursorTimer !== null) window.clearTimeout(cursorTimer);
    if (rotateTimer !== null) window.clearInterval(rotateTimer);
    if (hudTimer !== null) window.clearTimeout(hudTimer);
    window.removeEventListener('resize', measureStage);
    window.removeEventListener('keydown', onKeyDown);
    window.removeEventListener('mousemove', bumpCursorIdle);
    window.removeEventListener('click', closeContextMenu);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});
</script>

<template>
    <div
        class="min-h-screen bg-[var(--lg-bg)] text-[var(--lg-fg)] p-3 md:p-4"
        :class="[{ 'lg-light': bootstrap.theme === 'light' }, { 'cursor-none': cursorHidden && !showDrawer && !inspectPanel && !showShortcuts && !showSwitcher }]"
    >
        <div class="rounded-xl border border-[var(--lg-border)] bg-[var(--lg-content)] shadow-sm">
            <TvTopbar
                ref="topbarRef"
                :title="bootstrap.title"
                :active-range="activeRange"
                :timezone="bootstrap.timezone"
                :is-offline="isOffline"
                :page-index="pageIndex"
                :total-pages="totalPages"
                :can-navigate="canNavigatePagesOrDashboards"
                :alert-only="alertOnly"
                :rotate-active="canRotateNow"
                :rotate-paused="rotatePaused"
                :search-open="searchOpen"
                :search-query="searchQuery"
                :controls-faded="cursorHidden && !searchOpen"
                @select-range="onSelectRange"
                @select-custom="onSelectCustom"
                @prev-page="stepPage(-1, true)"
                @next-page="stepPage(1, true)"
                @open-settings="showDrawer = true"
                @open-shortcuts="showShortcuts = true"
                @toggle-rotate-pause="toggleRotatePause"
                @update-search="searchQuery = $event; pageIndex = 0"
                @close-search="searchQuery = ''; searchOpen = false; pageIndex = 0"
            />

            <div ref="stageEl" class="p-3">
                <div
                    v-if="visiblePanels.length === 0 && panels.length > 0"
                    class="flex h-48 items-center justify-center rounded-lg border border-dashed border-[var(--lg-border)] text-xs text-[var(--lg-muted)]"
                >
                    No panels match current filter.
                </div>

                <div v-else class="grid gap-3" :style="gridStyle">
                    <GraphCard
                        v-for="(panel, idx) in visiblePanels"
                        :key="panel.id ?? idx"
                        :panel="panel"
                        :range-label="activeRange"
                        :theme="bootstrap.theme"
                        :timezone="bootstrap.timezone"
                        :chart-height="resolvedGrid.chartHeight"
                        :allow-col-span="!resolvedGrid.isSlides && prefs.gridZoom === 0 && prefs.mode === 'auto'"
                        @contextmenu="openContextMenu"
                        @inspect="inspectPanel = $event"
                    />
                </div>
            </div>
        </div>

        <!-- Transient HUD Toast -->
        <div
            v-if="hudMessage"
            class="pointer-events-none fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-lg border border-emerald-500/40 bg-slate-950/90 px-3.5 py-1.5 font-mono text-xs font-semibold text-emerald-300 shadow-lg"
        >
            {{ hudMessage }}
        </div>

        <!-- Context Menu -->
        <div
            v-if="contextMenu"
            class="fixed z-50 min-w-[195px] rounded-lg border border-[var(--lg-border)] bg-[var(--lg-card)] p-1 shadow-lg text-xs"
            :style="{ left: `${contextMenu.x}px`, top: `${contextMenu.y}px` }"
            @click.stop
        >
            <button
                type="button"
                class="w-full text-left px-3 py-1.5 rounded-md hover:bg-[var(--lg-accent)] text-[var(--lg-fg)] flex items-center justify-between gap-3"
                @click="openContextInspect"
            >
                <span>Inspect &amp; Zoom</span>
                <span class="text-[var(--lg-muted)]">⤢</span>
            </button>
            <button
                type="button"
                class="w-full text-left px-3 py-1.5 rounded-md hover:bg-[var(--lg-accent)] text-[var(--lg-fg)] flex items-center justify-between gap-3"
                @click="handleExportPng('copy')"
            >
                <span>Copy Graph (.png)</span>
                <span class="text-[var(--lg-muted)]">PNG</span>
            </button>
            <button
                type="button"
                class="w-full text-left px-3 py-1.5 rounded-md hover:bg-[var(--lg-accent)] text-[var(--lg-fg)] flex items-center justify-between gap-3"
                @click="handleExportPng('save')"
            >
                <span>Save Graph (.png)</span>
                <span class="text-[var(--lg-muted)]">↓</span>
            </button>
            <button
                v-if="contextMenu.panel.primaryDeviceId && contextMenu.panel.primaryPortId"
                type="button"
                class="w-full text-left px-3 py-1.5 rounded-md hover:bg-[var(--lg-accent)] text-[var(--lg-fg)] flex items-center justify-between gap-3 border-t border-[var(--lg-border)] mt-1 pt-1.5"
                @click="openContextLibreNmsPort"
            >
                <span>Open Port in LibreNMS</span>
                <span class="text-[var(--lg-muted)]">↗</span>
            </button>
        </div>

        <PanelInspectModal
            :panel="inspectPanel"
            :initial-range="activeRange"
            :data-url="bootstrap.dataUrl"
            :token="bootstrap.token"
            :theme="bootstrap.theme"
            :timezone="bootstrap.timezone"
            @close="inspectPanel = null"
        />

        <DisplaySettingsDrawer
            :open="showDrawer"
            :prefs="prefs"
            :share-url="shareUrl"
            :has-multiple-dashboards="hasMultipleDashboards"
            :resolved-label="resolvedGrid.label"
            @close="showDrawer = false"
            @update="updatePrefs"
            @reset="resetAllPrefs"
        />

        <DashboardSwitcherModal
            :open="showSwitcher"
            :dashboards="accessibleDashboards"
            :active-slug="bootstrap.slug"
            :selected-index="switcherIdx"
            @close="showSwitcher = false"
            @select="showSwitcher = false; navigateToDashboard($event)"
        />

        <KeyboardShortcutsModal
            :open="showShortcuts"
            @close="showShortcuts = false"
        />
    </div>
</template>
