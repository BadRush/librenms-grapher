<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { PanelDef, ScaleDef } from '@/shared/types';
import PortPicker from '@/builder/components/PortPicker.vue';
import VendorIconPicker from '@/builder/components/VendorIconPicker.vue';

const props = defineProps<{
    panel: PanelDef;
    scales: ScaleDef[];
}>();

const emit = defineEmits<{
    update: [panel: PanelDef];
}>();

function formatGbpsInput(bps: number): string {
    const g = bps / 1_000_000_000;
    return Number.isFinite(g) && g > 0 ? String(Number(g.toFixed(3))) : '1';
}

const capInput = ref<string>(formatGbpsInput(props.panel.capacity.bps));
const isEditingCap = ref(false);

watch(
    () => [props.panel.id, props.panel.title, props.panel.capacity.bps, props.panel.capacity.source],
    () => {
        if (!isEditingCap.value) {
            capInput.value = formatGbpsInput(props.panel.capacity.bps);
        }
    },
);

function onCapInput(raw: string): void {
    capInput.value = raw;
    const normalized = raw.trim().replace(',', '.');
    if (normalized === '' || normalized.endsWith('.')) {
        return;
    }
    const parsed = Number(normalized);
    if (!Number.isFinite(parsed) || parsed <= 0) {
        return;
    }
    const bps = Math.round(Math.max(0.001, parsed) * 1_000_000_000);
    emit('update', {
        ...props.panel,
        capacity: {
            source: props.panel.capacity.source,
            bps,
            inBps: bps,
            outBps: bps,
        },
    });
}

function onCapBlur(): void {
    isEditingCap.value = false;
    capInput.value = formatGbpsInput(props.panel.capacity.bps);
}

const activeScaleStops = computed(() => {
    const found = props.scales.find((s) => s.name === props.panel.scaleName) ?? props.scales[0];
    return found?.stops ?? [];
});

function updateField<K extends keyof PanelDef>(key: K, value: PanelDef[K]): void {
    emit('update', { ...props.panel, [key]: value });
}

function onCapacitySourceChange(source: 'ifSpeed' | 'manual'): void {
    emit('update', {
        ...props.panel,
        capacity: {
            ...props.panel.capacity,
            source,
        },
    });
}

function onPortsUpdate(portIds: number[], totalIfSpeedBps: number): void {
    const bps =
        props.panel.capacity.source === 'ifSpeed' && totalIfSpeedBps > 0
            ? totalIfSpeedBps
            : props.panel.capacity.bps;
    emit('update', {
        ...props.panel,
        portIds,
        capacity: {
            ...props.panel.capacity,
            bps,
            inBps: bps,
            outBps: bps,
        },
    });
}
</script>

<template>
    <section class="rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] p-4 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--lg-border)] pb-3">
            <h2 class="text-sm font-semibold text-[var(--lg-fg)]">Inspector · {{ panel.title }}</h2>
            <span class="text-xs px-2 py-0.5 rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-muted)]">
                {{ panel.type === 'single' ? 'Single Port' : panel.type === 'aggregate' ? 'Aggregate Sum' : 'Multi-Series Overlay' }}
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            <label class="space-y-1">
                <span class="text-[var(--lg-muted)] block">Panel Label</span>
                <input
                    :value="panel.title"
                    type="text"
                    class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 text-xs text-[var(--lg-fg)]"
                    @input="updateField('title', ($event.target as HTMLInputElement).value)"
                />
            </label>
            <label class="space-y-1">
                <span class="text-[var(--lg-muted)] block">Panel Type</span>
                <select
                    :value="panel.type"
                    class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 text-xs text-[var(--lg-fg)]"
                    @change="updateField('type', ($event.target as HTMLSelectElement).value as PanelDef['type'])"
                >
                    <option value="single">Single Port</option>
                    <option value="aggregate">Aggregate Sum (Multi-Port / LACP)</option>
                    <option value="overlay">Multi-Series Overlay</option>
                </select>
            </label>
        </div>

        <div v-if="panel.type === 'overlay'" class="text-xs">
            <label class="block space-y-1">
                <span class="text-[var(--lg-muted)] block">Overlay Direction / Metric</span>
                <select
                    :value="panel.overlayMetric"
                    class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 text-xs text-[var(--lg-fg)]"
                    @change="updateField('overlayMetric', ($event.target as HTMLSelectElement).value as PanelDef['overlayMetric'])"
                >
                    <option value="in">Inbound (Rx / Download) only</option>
                    <option value="out">Outbound (Tx / Upload) only</option>
                    <option value="total">Total (In + Out combined per port)</option>
                    <option value="both">Both (In = Solid, Out = Dashed)</option>
                </select>
            </label>
        </div>

        <PortPicker
            :selected-port-ids="panel.portIds"
            :single-only="panel.type === 'single'"
            @update-ports="onPortsUpdate"
        />

        <VendorIconPicker
            :selected-asset-id="panel.iconAssetId"
            @select="updateField('iconAssetId', $event)"
        />

        <!-- Symmetric Capacity / Speed -->
        <div class="pt-3 border-t border-[var(--lg-border)] space-y-2.5 text-xs">
            <div class="flex items-center justify-between">
                <span class="font-semibold text-[var(--lg-fg)]">Capacity / Speed</span>
                <select
                    :value="panel.capacity.source"
                    class="rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1 text-xs text-[var(--lg-fg)]"
                    @change="onCapacitySourceChange(($event.target as HTMLSelectElement).value as 'ifSpeed' | 'manual')"
                >
                    <option value="ifSpeed">Auto (ifSpeed)</option>
                    <option value="manual">Manual (Symmetric In/Out)</option>
                </select>
            </div>
            <div :class="{ 'opacity-50 pointer-events-none': panel.capacity.source === 'ifSpeed' }">
                <label class="block space-y-1">
                    <span class="text-[var(--lg-muted)] block">Speed Capacity (Gbps — In/Out Symmetric)</span>
                    <input
                        :value="capInput"
                        type="text"
                        inputmode="decimal"
                        placeholder="e.g. 1.3 or 10"
                        class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 text-xs tabular-nums text-[var(--lg-fg)]"
                        @focus="isEditingCap = true"
                        @input="onCapInput(($event.target as HTMLInputElement).value)"
                        @blur="onCapBlur"
                    />
                </label>
            </div>
        </div>

        <!-- Threshold Scale -->
        <div class="pt-3 border-t border-[var(--lg-border)] space-y-2 text-xs">
            <div class="flex items-center justify-between">
                <span class="font-semibold text-[var(--lg-fg)]">Threshold Scale</span>
                <select
                    :value="panel.scaleName"
                    class="rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1 text-xs text-[var(--lg-fg)]"
                    @change="updateField('scaleName', ($event.target as HTMLSelectElement).value)"
                >
                    <option v-for="sc in scales" :key="sc.name" :value="sc.name">
                        {{ sc.name }}
                    </option>
                </select>
            </div>
            <div class="grid grid-cols-5 gap-1.5 tabular-nums">
                <div
                    v-for="(stop, idx) in activeScaleStops.slice(0, 5)"
                    :key="idx"
                    class="rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-1.5 py-1 text-center text-xs text-[var(--lg-fg)]"
                >
                    <div
                        class="h-1.5 rounded-sm mb-1"
                        :style="{ backgroundColor: `rgb(${stop.rgb[0]}, ${stop.rgb[1]}, ${stop.rgb[2]})` }"
                    ></div>
                    <span>{{ stop.minPct }}-{{ stop.maxPct }}%</span>
                </div>
            </div>
        </div>

        <!-- Y-Axis & Grid Span -->
        <div class="pt-3 border-t border-[var(--lg-border)] grid grid-cols-3 gap-2.5 text-xs">
            <label class="space-y-1">
                <span class="text-[var(--lg-muted)] block">Y-Axis Scale</span>
                <select
                    :value="panel.yAxisMode"
                    class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs text-[var(--lg-fg)]"
                    @change="updateField('yAxisMode', ($event.target as HTMLSelectElement).value as PanelDef['yAxisMode'])"
                >
                    <option value="auto">Auto</option>
                    <option value="capacity">Lock Capacity</option>
                </select>
            </label>
            <label class="space-y-1">
                <span class="text-[var(--lg-muted)] block">Col Span</span>
                <select
                    :value="panel.colSpan"
                    class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs text-[var(--lg-fg)]"
                    @change="updateField('colSpan', Number(($event.target as HTMLSelectElement).value))"
                >
                    <option :value="1">1 Col</option>
                    <option :value="2">2 Cols</option>
                    <option :value="3">3 Cols</option>
                    <option :value="4">4 Cols</option>
                </select>
            </label>
            <label class="flex items-end gap-1.5 pb-1.5 cursor-pointer">
                <input
                    type="checkbox"
                    :checked="panel.show95th"
                    @change="updateField('show95th', ($event.target as HTMLInputElement).checked)"
                />
                <span class="text-[var(--lg-fg)]">Show 95th</span>
            </label>
        </div>
    </section>
</template>
