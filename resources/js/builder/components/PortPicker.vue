<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { PortLookupItem } from '@/shared/types';

const props = defineProps<{
    selectedPortIds: number[];
    singleOnly: boolean;
}>();

const emit = defineEmits<{
    updatePorts: [portIds: number[], totalIfSpeedBps: number];
}>();

const query = ref('');
const results = ref<PortLookupItem[]>([]);
const loading = ref(false);
const knownPorts = ref<Record<number, PortLookupItem>>({});
let searchTimer: number | null = null;

async function fetchPorts(q: string): Promise<void> {
    loading.value = true;
    try {
        const url = new URL('/grapher/api/lookup/ports', window.location.origin);
        if (q.trim() !== '') {
            url.searchParams.set('q', q.trim());
        }
        url.searchParams.set('limit', '25');
        const res = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const json = (await res.json()) as { ports: PortLookupItem[] };
        results.value = json.ports;
        for (const p of json.ports) {
            knownPorts.value[p.port_id] = p;
        }
    } finally {
        loading.value = false;
    }
}

watch(
    query,
    (val) => {
        if (searchTimer !== null) window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => {
            void fetchPorts(val);
        }, 200);
    },
    { immediate: true },
);

const selectedLabels = computed(() =>
    props.selectedPortIds.map((id) => {
        const p = knownPorts.value[id];
        return {
            id,
            label: p ? `${p.hostname} · ${p.ifName}` : `Port #${id}`,
        };
    }),
);

function togglePort(port: PortLookupItem): void {
    knownPorts.value[port.port_id] = port;
    let next: number[];
    if (props.singleOnly) {
        next = [port.port_id];
    } else if (props.selectedPortIds.includes(port.port_id)) {
        next = props.selectedPortIds.filter((id) => id !== port.port_id);
    } else {
        next = [...props.selectedPortIds, port.port_id];
    }

    const totalIfSpeed = next.reduce((sum, id) => {
        const found = knownPorts.value[id];
        return sum + (found?.ifSpeed ?? 0);
    }, 0);

    emit('updatePorts', next, totalIfSpeed);
}

function removePort(id: number): void {
    const next = props.selectedPortIds.filter((pid) => pid !== id);
    const totalIfSpeed = next.reduce((sum, pid) => {
        const found = knownPorts.value[pid];
        return sum + (found?.ifSpeed ?? 0);
    }, 0);
    emit('updatePorts', next, totalIfSpeed);
}

function formatGbps(bps: number): string {
    if (bps >= 1_000_000_000) return `${Math.round(bps / 1_000_000_000)}G`;
    if (bps >= 1_000_000) return `${Math.round(bps / 1_000_000)}M`;
    return `${Math.round(bps / 1_000)}K`;
}
</script>

<template>
    <div class="space-y-2 text-xs">
        <span class="text-[var(--lg-muted)] block">LibreNMS Port Target(s)</span>
        <input
            v-model="query"
            type="text"
            placeholder="Search hostname, ifName, or ifAlias..."
            class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 text-xs text-[var(--lg-fg)]"
        />
        <div class="max-h-36 overflow-y-auto rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] divide-y divide-[var(--lg-border)]">
            <div v-if="loading && results.length === 0" class="px-2.5 py-2 text-[var(--lg-muted)]">
                Loading ports…
            </div>
            <div v-else-if="results.length === 0" class="px-2.5 py-2 text-[var(--lg-muted)]">
                No matching ports found.
            </div>
            <button
                v-for="pt in results"
                :key="pt.port_id"
                type="button"
                class="w-full text-left px-2.5 py-1.5 flex items-center justify-between gap-2 hover:bg-[var(--lg-accent)] text-xs"
                @click="togglePort(pt)"
            >
                <span class="truncate text-[var(--lg-fg)]">
                    <strong>{{ pt.hostname }}</strong> · {{ pt.ifName }}
                    <span v-if="pt.ifAlias" class="text-[var(--lg-muted)]">({{ pt.ifAlias }})</span>
                </span>
                <span
                    class="shrink-0 tabular-nums"
                    :class="selectedPortIds.includes(pt.port_id) ? 'text-green-500 font-semibold' : 'text-[var(--lg-muted)]'"
                >
                    {{ selectedPortIds.includes(pt.port_id) ? 'Selected' : `${formatGbps(pt.ifSpeed)} +` }}
                </span>
            </button>
        </div>
        <div class="flex flex-wrap gap-1.5 pt-1">
            <span
                v-for="chip in selectedLabels"
                :key="chip.id"
                class="inline-flex items-center gap-1.5 rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-0.5 text-xs text-[var(--lg-fg)]"
            >
                <span>{{ chip.label }}</span>
                <button type="button" class="text-[var(--lg-muted)] hover:text-red-400" @click="removePort(chip.id)">×</button>
            </span>
        </div>
    </div>
</template>
