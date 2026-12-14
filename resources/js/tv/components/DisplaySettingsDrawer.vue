<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    GRID_PRESETS,
    ROTATE_OPTIONS,
    clampChartHeight,
    clampGridDim,
    type TvDisplayPrefs,
    type TvFlowMode,
    type TvRotateScope,
} from '@/tv/utils/tvLayout';

const props = defineProps<{
    open: boolean;
    prefs: TvDisplayPrefs;
    shareUrl: string;
    hasMultipleDashboards: boolean;
    resolvedLabel: string;
}>();

const emit = defineEmits<{
    close: [];
    update: [next: TvDisplayPrefs];
    reset: [];
}>();

const copied = ref(false);

const activePresetKey = computed(() => {
    if (props.prefs.gridZoom > 0) return '';
    if (props.prefs.mode === 'auto') return 'auto';
    return `${props.prefs.cols}x${props.prefs.rows}`;
});

function patch(partial: Partial<TvDisplayPrefs>): void {
    emit('update', { ...props.prefs, ...partial });
}

function selectPreset(key: string, cols: number, rows: number): void {
    if (key === 'auto') {
        patch({ mode: 'auto', gridZoom: 0 });
    } else {
        patch({ mode: 'custom', cols, rows, gridZoom: 0 });
    }
}

function onColsInput(raw: string): void {
    patch({ mode: 'custom', cols: clampGridDim(raw, props.prefs.cols), gridZoom: 0 });
}

function onRowsInput(raw: string): void {
    patch({ mode: 'custom', rows: clampGridDim(raw, props.prefs.rows), gridZoom: 0 });
}

function setFlow(flow: TvFlowMode): void {
    patch({ flow });
}

function setRotate(sec: number): void {
    patch({ rotateSec: sec });
}

function setScope(scope: TvRotateScope): void {
    patch({ rotateScope: scope });
}

function onHeightInput(raw: string): void {
    patch({ chartHeight: clampChartHeight(raw) });
}

async function copyShareUrl(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.shareUrl);
        copied.value = true;
        window.setTimeout(() => {
            copied.value = false;
        }, 1600);
    } catch {
        // Ignore clipboard failures on non-HTTPS origins
    }
}
</script>

<template>
    <div
        v-if="open"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex justify-end bg-black/55"
        @click.self="emit('close')"
    >
        <div class="flex h-full w-full max-w-sm flex-col border-l border-[var(--lg-border)] bg-[var(--lg-card)] text-[var(--lg-fg)] shadow-2xl">
            <div class="flex items-center justify-between border-b border-[var(--lg-border)] px-4 py-3 shrink-0">
                <div>
                    <h2 class="text-sm font-semibold">Display Settings</h2>
                    <div class="text-xs text-[var(--lg-muted)] font-mono">{{ resolvedLabel }}</div>
                </div>
                <button
                    type="button"
                    aria-label="Close Display Settings"
                    class="rounded px-2 py-1 text-xs text-[var(--lg-muted)] hover:bg-[var(--lg-accent)] hover:text-[var(--lg-fg)]"
                    @click="emit('close')"
                >
                    ✕
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-4 space-y-5 text-xs">
                <!-- Grid Layout (N×N) -->
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold uppercase tracking-wider text-[var(--lg-muted)]">Grid Layout (N×N)</span>
                        <button
                            v-if="prefs.gridZoom > 0"
                            type="button"
                            class="text-xs font-medium text-amber-500 hover:underline"
                            @click="patch({ gridZoom: 0 })"
                        >
                            Clear Zoom
                        </button>
                    </div>
                    <div class="grid grid-cols-4 gap-1.5">
                        <button
                            v-for="p in GRID_PRESETS"
                            :key="p.key"
                            type="button"
                            class="rounded border px-2 py-1.5 font-mono text-xs transition-colors"
                            :class="activePresetKey === p.key
                                ? 'border-[var(--lg-primary)] bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] font-semibold'
                                : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-fg)] hover:bg-[var(--lg-accent)]'"
                            @click="selectPreset(p.key, p.cols, p.rows)"
                        >
                            {{ p.label }}
                        </button>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5 pt-1">
                        <label class="space-y-1">
                            <span class="block text-[var(--lg-muted)]">Columns (1–6)</span>
                            <input
                                type="number"
                                min="1"
                                max="6"
                                :value="prefs.cols"
                                class="w-full rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 font-mono text-xs text-[var(--lg-fg)]"
                                @input="onColsInput(($event.target as HTMLInputElement).value)"
                            />
                        </label>
                        <label class="space-y-1">
                            <span class="block text-[var(--lg-muted)]">Rows / Page (1–6)</span>
                            <input
                                type="number"
                                min="1"
                                max="6"
                                :value="prefs.rows"
                                class="w-full rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 font-mono text-xs text-[var(--lg-fg)]"
                                @input="onRowsInput(($event.target as HTMLInputElement).value)"
                            />
                        </label>
                    </div>
                </div>

                <!-- Flow Mode -->
                <div class="space-y-2 border-t border-[var(--lg-border)] pt-4">
                    <span class="block font-semibold uppercase tracking-wider text-[var(--lg-muted)]">Flow Mode</span>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            class="rounded border px-3 py-1.5 text-xs font-medium transition-colors"
                            :class="prefs.flow === 'slides'
                                ? 'border-[var(--lg-primary)] bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] font-semibold'
                                : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-fg)] hover:bg-[var(--lg-accent)]'"
                            @click="setFlow('slides')"
                        >
                            Slides (Paginated)
                        </button>
                        <button
                            type="button"
                            class="rounded border px-3 py-1.5 text-xs font-medium transition-colors"
                            :class="prefs.flow === 'scroll'
                                ? 'border-[var(--lg-primary)] bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] font-semibold'
                                : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-fg)] hover:bg-[var(--lg-accent)]'"
                            @click="setFlow('scroll')"
                        >
                            Scroll (All Cards)
                        </button>
                    </div>
                </div>

                <!-- Auto-Carousel / Auto-Rotate -->
                <div class="space-y-2.5 border-t border-[var(--lg-border)] pt-4">
                    <span class="block font-semibold uppercase tracking-wider text-[var(--lg-muted)]">Auto-Carousel</span>
                    <div class="grid grid-cols-5 gap-1.5">
                        <button
                            v-for="sec in ROTATE_OPTIONS"
                            :key="sec"
                            type="button"
                            class="rounded border px-1.5 py-1.5 font-mono text-xs transition-colors"
                            :class="prefs.rotateSec === sec
                                ? 'border-[var(--lg-primary)] bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] font-semibold'
                                : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-fg)] hover:bg-[var(--lg-accent)]'"
                            @click="setRotate(sec)"
                        >
                            {{ sec === 0 ? 'Off' : `${sec}s` }}
                        </button>
                    </div>

                    <div v-if="prefs.rotateSec > 0" class="grid grid-cols-2 gap-2 pt-1">
                        <button
                            type="button"
                            class="rounded border px-2.5 py-1.5 text-xs font-medium transition-colors"
                            :class="prefs.rotateScope === 'dashboard'
                                ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)] font-semibold text-[var(--lg-fg)]'
                                : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-muted)]'"
                            @click="setScope('dashboard')"
                        >
                            This Dashboard Only
                        </button>
                        <button
                            type="button"
                            :disabled="!hasMultipleDashboards"
                            class="rounded border px-2.5 py-1.5 text-xs font-medium transition-colors disabled:opacity-45"
                            :class="prefs.rotateScope === 'all' && hasMultipleDashboards
                                ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)] font-semibold text-[var(--lg-fg)]'
                                : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-muted)]'"
                            @click="setScope('all')"
                        >
                            All Dashboards
                        </button>
                    </div>
                </div>

                <!-- Chart Height -->
                <div class="space-y-2 border-t border-[var(--lg-border)] pt-4">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold uppercase tracking-wider text-[var(--lg-muted)]">Chart Height</span>
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-[var(--lg-fg)]">{{ prefs.chartHeight > 0 ? `${prefs.chartHeight}px` : 'Auto' }}</span>
                            <button
                                v-if="prefs.chartHeight > 0"
                                type="button"
                                class="rounded border border-[var(--lg-border)] px-1.5 py-0.5 text-xs text-[var(--lg-muted)] hover:text-[var(--lg-fg)]"
                                @click="patch({ chartHeight: 0 })"
                            >
                                Auto
                            </button>
                        </div>
                    </div>
                    <input
                        type="range"
                        min="120"
                        max="420"
                        step="20"
                        :value="prefs.chartHeight > 0 ? prefs.chartHeight : 180"
                        class="w-full accent-emerald-500"
                        @input="onHeightInput(($event.target as HTMLInputElement).value)"
                    />
                </div>

                <!-- Reboot-Safe TV URL -->
                <div class="space-y-1.5 border-t border-[var(--lg-border)] pt-4">
                    <span class="block font-semibold uppercase tracking-wider text-[var(--lg-muted)]">Reboot-Safe Display URL</span>
                    <div class="flex gap-1.5">
                        <input
                            type="text"
                            readonly
                            :value="shareUrl"
                            class="w-full rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 font-mono text-xs text-[var(--lg-muted)]"
                        />
                        <button
                            type="button"
                            class="shrink-0 rounded bg-[var(--lg-primary)] px-3 py-1.5 text-xs font-semibold text-[var(--lg-primary-fg)]"
                            @click="copyShareUrl"
                        >
                            {{ copied ? 'Copied' : 'Copy' }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between border-t border-[var(--lg-border)] px-4 py-3 shrink-0">
                <button
                    type="button"
                    class="rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-3 py-1.5 text-xs text-[var(--lg-muted)] hover:text-[var(--lg-fg)]"
                    @click="emit('reset')"
                >
                    Reset All
                </button>
                <button
                    type="button"
                    class="rounded bg-[var(--lg-primary)] px-4 py-1.5 text-xs font-semibold text-[var(--lg-primary-fg)]"
                    @click="emit('close')"
                >
                    Done
                </button>
            </div>
        </div>
    </div>
</template>
