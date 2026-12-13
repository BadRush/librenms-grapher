<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { PanelTelemetry, TvBootstrap, TvTelemetryPayload } from '@/shared/types';
import GraphCard from '@/tv/components/GraphCard.vue';
import TvTopbar from '@/tv/components/TvTopbar.vue';
import { copyOrDownloadPanelPng } from '@/tv/utils/pngExport';

const props = defineProps<{
    bootstrap: TvBootstrap;
}>();

const activeRange = ref(props.bootstrap.defaultTimeframe || '3h');
const customWindow = ref<{ from: number; to: number } | null>(null);
const panels = ref<PanelTelemetry[]>([]);
const isOffline = ref(false);
const cursorHidden = ref(false);

const contextMenu = ref<{ x: number; y: number; panel: PanelTelemetry } | null>(null);

let refreshTimer: number | null = null;
let cursorTimer: number | null = null;
let carouselTimer: number | null = null;
let activeController: AbortController | null = null;
let offlineTrailingAppended = false;
let lastSyncSec = Math.floor(Date.now() / 1000);

const gridClass = computed(() => {
    const cols = props.bootstrap.layoutCols;
    if (cols === 4) return 'grid-cols-1 md:grid-cols-2 xl:grid-cols-4';
    if (cols === 2) return 'grid-cols-1 md:grid-cols-2';
    if (cols === 1) return 'grid-cols-1';
    return 'grid-cols-1 md:grid-cols-2 xl:grid-cols-3';
});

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
        // Ignore superseded request cancellations (e.g., rapid range switching)
        if (controller.signal.aborted && !timedOut) {
            return;
        }

        // Keep last rendered graphs visible and slide 1 trailing OFFLINE point (zero array growth 24/7)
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
        x: Math.min(window.innerWidth - 200, ev.clientX),
        y: Math.min(window.innerHeight - 90, ev.clientY),
        panel,
    };
}

async function handleExportPng(mode: 'copy' | 'save'): Promise<void> {
    const target = contextMenu.value;
    contextMenu.value = null;
    if (!target) return;
    await copyOrDownloadPanelPng(
        target.panel,
        activeRange.value,
        props.bootstrap.theme,
        props.bootstrap.timezone,
        mode,
    );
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

onMounted(() => {
    void fetchTelemetry();
    refreshTimer = window.setInterval(() => {
        if (!document.hidden) {
            void fetchTelemetry();
        }
    }, Math.max(15, props.bootstrap.refreshSeconds) * 1000);

    if (props.bootstrap.carouselEnabled && props.bootstrap.carouselSlides.length > 1) {
        carouselTimer = window.setInterval(() => {
            const slides = props.bootstrap.carouselSlides;
            const curIdx = slides.findIndex((s) => s.slug === props.bootstrap.slug);
            const nextSlide = slides[(curIdx + 1) % slides.length];
            if (nextSlide) {
                const nextUrl = new URL(`/grapher/tv/${nextSlide.slug}`, window.location.origin);
                if (props.bootstrap.token) {
                    nextUrl.searchParams.set('token', props.bootstrap.token);
                }
                window.location.href = nextUrl.toString();
            }
        }, Math.max(15, props.bootstrap.carouselIntervalSeconds) * 1000);
    }

    window.addEventListener('mousemove', bumpCursorIdle);
    window.addEventListener('click', closeContextMenu);
    document.addEventListener('visibilitychange', handleVisibilityChange);
});

onBeforeUnmount(() => {
    activeController?.abort('unmount');
    if (refreshTimer !== null) window.clearInterval(refreshTimer);
    if (cursorTimer !== null) window.clearTimeout(cursorTimer);
    if (carouselTimer !== null) window.clearInterval(carouselTimer);
    window.removeEventListener('mousemove', bumpCursorIdle);
    window.removeEventListener('click', closeContextMenu);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});
</script>

<template>
    <div
        class="min-h-screen bg-[var(--lg-bg)] text-[var(--lg-fg)] p-3 md:p-4"
        :class="[{ 'lg-light': bootstrap.theme === 'light' }, { 'cursor-none': cursorHidden }]"
    >
        <div class="rounded-xl border border-[var(--lg-border)] bg-[var(--lg-content)] shadow-sm">
            <TvTopbar
                :title="bootstrap.title"
                :active-range="activeRange"
                :timezone="bootstrap.timezone"
                :is-offline="isOffline"
                @select-range="onSelectRange"
                @select-custom="onSelectCustom"
            />

            <div class="p-3 grid gap-3" :class="gridClass">
                <GraphCard
                    v-for="(panel, idx) in panels"
                    :key="panel.id ?? idx"
                    :panel="panel"
                    :range-label="activeRange"
                    :theme="bootstrap.theme"
                    :timezone="bootstrap.timezone"
                    @contextmenu="openContextMenu"
                />
            </div>
        </div>

        <div
            v-if="contextMenu"
            class="fixed z-50 min-w-[180px] rounded-lg border border-[var(--lg-border)] bg-[var(--lg-card)] p-1 shadow-lg text-xs"
            :style="{ left: `${contextMenu.x}px`, top: `${contextMenu.y}px` }"
            @click.stop
        >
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
        </div>
    </div>
</template>
