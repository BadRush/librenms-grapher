<script setup lang="ts">
import { computed } from 'vue';
import { formatBps, formatCapacity } from '@/shared/format';
import type { PanelTelemetry, ThemeMode } from '@/shared/types';
import TimeSeriesChart from '@/tv/components/TimeSeriesChart.vue';

const props = defineProps<{
    panel: PanelTelemetry;
    rangeLabel: string;
    theme: ThemeMode;
    timezone: string;
}>();

const emit = defineEmits<{
    contextmenu: [ev: MouseEvent, panel: PanelTelemetry];
}>();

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

const spanClass = computed(() => {
    if (props.panel.colSpan >= 4) return 'md:col-span-2 xl:col-span-4';
    if (props.panel.colSpan === 3) return 'md:col-span-2 xl:col-span-3';
    if (props.panel.colSpan === 2) return 'md:col-span-2';
    return '';
});

function handleDoubleClick(): void {
    if (props.panel.primaryDeviceId && props.panel.primaryPortId) {
        window.open(
            `/device/device=${props.panel.primaryDeviceId}/tab=port/port=${props.panel.primaryPortId}/`,
            '_blank',
            'noopener',
        );
    }
}
</script>

<template>
    <article
        class="rounded-lg border bg-[var(--lg-card)] overflow-hidden flex flex-col"
        :class="[borderClass, spanClass]"
        @contextmenu.prevent="emit('contextmenu', $event, panel)"
        @dblclick="handleDoubleClick"
    >
        <div class="h-[2px] w-full" :style="{ backgroundColor: panel.scaleColor }"></div>
        <div class="px-3 py-1.5 flex items-center justify-between gap-2 border-b border-[var(--lg-border)]">
            <div class="flex items-center gap-2 min-w-0">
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
                <span class="text-xs font-semibold truncate text-[var(--lg-fg)]">{{ panel.title }}</span>
            </div>
            <span class="text-xs tabular-nums shrink-0 font-semibold" :style="{ color: panel.scaleColor }">
                {{ statusLabel }}
            </span>
        </div>

        <TimeSeriesChart
            :panel="panel"
            :range-label="rangeLabel"
            :theme="theme"
            :timezone="timezone"
        />

        <!-- Overlay Legend Footer -->
        <div
            v-if="panel.overlaySeries"
            class="px-3 py-1.5 border-t border-[var(--lg-border)] bg-[var(--lg-bg)]/40 text-xs tabular-nums grid grid-cols-2 gap-x-3 gap-y-0.5"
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
            class="px-3 py-1.5 border-t border-[var(--lg-border)] bg-[var(--lg-bg)]/40 text-xs tabular-nums space-y-0.5"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="font-semibold text-green-500 w-8">IN</span>
                <span class="text-[var(--lg-muted)]">Cur <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.cur) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Avg <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.avg) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Max <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.max) }}</strong></span>
                <span v-if="panel.show95th" class="text-[var(--lg-muted)]">95th <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.in.p95) }}</strong></span>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="font-semibold text-blue-500 w-8">OUT</span>
                <span class="text-[var(--lg-muted)]">Cur <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.cur) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Avg <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.avg) }}</strong></span>
                <span class="text-[var(--lg-muted)]">Max <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.max) }}</strong></span>
                <span v-if="panel.show95th" class="text-[var(--lg-muted)]">95th <strong class="text-[var(--lg-fg)]">{{ formatBps(panel.stats.out.p95) }}</strong></span>
            </div>
        </div>
    </article>
</template>
