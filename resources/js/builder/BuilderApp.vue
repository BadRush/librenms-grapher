<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
    DEFAULT_CURVE_MODE,
    DEFAULT_GRAPH_PALETTE,
    DEFAULT_GRAPH_STYLE,
    DEFAULT_LINE_WIDTH,
    GRAPH_LINE_WIDTHS,
    GRAPH_PALETTES,
    GRAPH_STYLES,
    resolveGraphPalette,
} from '@/shared/format';
import type { BuilderBootstrap, DashboardDef, GraphPaletteId, PanelDef } from '@/shared/types';
import PanelInspector from '@/builder/components/PanelInspector.vue';

interface PlaylistTokenItem {
    id: number;
    name: string;
    dashboardIds: number[];
    enabled: boolean;
}

const props = defineProps<{
    bootstrap: BuilderBootstrap;
}>();

function slugifyTitle(title: string): string {
    return (
        title
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .slice(0, 100) || 'noc-display'
    );
}

function createBlankDashboard(): DashboardDef {
    const title = 'Upstream & IIX — Core NOC';
    return {
        slug: slugifyTitle(title),
        title,
        layoutCols: 3,
        defaultTimeframe: '3h',
        refreshSeconds: 60,
        theme: 'dark',
        colorPalette: DEFAULT_GRAPH_PALETTE,
        customInColor: null,
        customOutColor: null,
        graphStyle: DEFAULT_GRAPH_STYLE,
        curveMode: DEFAULT_CURVE_MODE,
        lineWidth: DEFAULT_LINE_WIDTH,
        carouselEnabled: false,
        carouselIntervalSeconds: 60,
        tvTokenEnabled: false,
        scales: props.bootstrap.defaultScales,
        panels: [
            {
                id: null,
                title: 'Border-1',
                iconAssetId: null,
                type: 'single',
                portIds: [1],
                overlayMetric: 'in',
                capacity: { source: 'ifSpeed', bps: 10_000_000_000, inBps: 10_000_000_000, outBps: 10_000_000_000 },
                scaleName: 'Clean',
                yAxisMode: 'auto',
                show95th: true,
                colSpan: 1,
            },
        ],
    };
}

const dashboards = ref<DashboardDef[]>(
    props.bootstrap.dashboards.length > 0 ? props.bootstrap.dashboards : [createBlankDashboard()],
);
const persistedSlugs = ref<Record<number, string>>(
    Object.fromEntries(dashboards.value.map((d, idx) => [idx, d.slug])),
);
const slugManuallyEdited = ref(false);
const activeIndex = ref<number>(
    Math.max(
        0,
        dashboards.value.findIndex((d) => d.slug === props.bootstrap.activeSlug),
    ),
);
const selectedPanelIdx = ref(0);
const saving = ref(false);
const statusMsg = ref('');
const tvTokenPlain = ref<string | null>(null);
const jsonModal = ref<{ mode: 'export' | 'import'; text: string } | null>(null);

const activeDashboard = computed(() => dashboards.value[activeIndex.value] ?? dashboards.value[0]!);
const selectedPanel = computed(() => activeDashboard.value.panels[selectedPanelIdx.value] ?? null);
const activePaletteColors = computed(() =>
    resolveGraphPalette(
        activeDashboard.value.colorPalette,
        activeDashboard.value.theme === 'light',
        activeDashboard.value.customInColor,
        activeDashboard.value.customOutColor,
    ),
);

function selectBuilderPalette(id: GraphPaletteId): void {
    activeDashboard.value.colorPalette = id;
    if (id === 'custom') {
        activeDashboard.value.customInColor ??= activePaletteColors.value.inStroke;
        activeDashboard.value.customOutColor ??= activePaletteColors.value.outStroke;
    }
}

function csrfToken(): string {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function setStatus(msg: string): void {
    statusMsg.value = msg;
    window.setTimeout(() => {
        if (statusMsg.value === msg) statusMsg.value = '';
    }, 3000);
}

async function saveDashboard(): Promise<void> {
    saving.value = true;
    try {
        const dash = activeDashboard.value;
        const isNew = !dash.id;
        const serverSlug = persistedSlugs.value[activeIndex.value] ?? dash.slug;
        const url = isNew
            ? `${props.bootstrap.routes.apiBase}/dashboards`
            : `${props.bootstrap.routes.apiBase}/dashboards/${serverSlug}`;
        const res = await fetch(url, {
            method: isNew ? 'POST' : 'PUT',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify(dash),
        });
        const json = (await res.json()) as { dashboard?: DashboardDef; message?: string };
        if (!res.ok || !json.dashboard) {
            setStatus(json.message ?? `Save failed (${res.status})`);
            return;
        }
        dashboards.value[activeIndex.value] = json.dashboard;
        persistedSlugs.value[activeIndex.value] = json.dashboard.slug;
        slugManuallyEdited.value = false;
        setStatus('Saved');
    } finally {
        saving.value = false;
    }
}

function onTitleInput(val: string): void {
    activeDashboard.value.title = val;
    if (!activeDashboard.value.id && !slugManuallyEdited.value) {
        activeDashboard.value.slug = slugifyTitle(val);
    }
}

function syncSlugFromTitle(): void {
    slugManuallyEdited.value = false;
    activeDashboard.value.slug = slugifyTitle(activeDashboard.value.title);
}

function addNewDashboard(): void {
    dashboards.value.push(createBlankDashboard());
    activeIndex.value = dashboards.value.length - 1;
    selectedPanelIdx.value = 0;
    tvTokenPlain.value = null;
    slugManuallyEdited.value = false;
}

function addPanel(): void {
    activeDashboard.value.panels.push({
        id: null,
        title: `Link ${activeDashboard.value.panels.length + 1}`,
        iconAssetId: null,
        type: 'single',
        portIds: [],
        overlayMetric: 'in',
        capacity: { source: 'ifSpeed', bps: 10_000_000_000, inBps: 10_000_000_000, outBps: 10_000_000_000 },
        scaleName: 'Clean',
        yAxisMode: 'auto',
        show95th: true,
        colSpan: 1,
    });
    selectedPanelIdx.value = activeDashboard.value.panels.length - 1;
}

function movePanel(idx: number, dir: -1 | 1): void {
    const arr = activeDashboard.value.panels;
    const target = idx + dir;
    if (target < 0 || target >= arr.length) return;
    const tmp = arr[idx]!;
    arr[idx] = arr[target]!;
    arr[target] = tmp;
    selectedPanelIdx.value = target;
}

function removePanel(idx: number): void {
    activeDashboard.value.panels.splice(idx, 1);
    selectedPanelIdx.value = Math.max(0, Math.min(selectedPanelIdx.value, activeDashboard.value.panels.length - 1));
}

function updateSelectedPanel(updated: PanelDef): void {
    activeDashboard.value.panels[selectedPanelIdx.value] = updated;
}

async function rotateTvToken(): Promise<void> {
    const dash = activeDashboard.value;
    if (!dash.id) {
        setStatus('Save dashboard first before generating a TV token.');
        return;
    }
    const res = await fetch(`${props.bootstrap.routes.apiBase}/dashboards/${dash.slug}/token/rotate`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        credentials: 'same-origin',
    });
    if (!res.ok) return;
    const json = (await res.json()) as { tvTokenEnabled: boolean; token: string; tvUrl: string };
    dash.tvTokenEnabled = json.tvTokenEnabled;
    tvTokenPlain.value = json.tvUrl;
    setStatus('TV Display Token rotated');
}

async function revokeTvToken(): Promise<void> {
    const dash = activeDashboard.value;
    if (!dash.id) return;
    const res = await fetch(`${props.bootstrap.routes.apiBase}/dashboards/${dash.slug}/token`, {
        method: 'DELETE',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        credentials: 'same-origin',
    });
    if (!res.ok) return;
    dash.tvTokenEnabled = false;
    tvTokenPlain.value = null;
    setStatus('TV Display Token revoked');
}

function openExportJson(): void {
    jsonModal.value = {
        mode: 'export',
        text: JSON.stringify(activeDashboard.value, null, 2),
    };
}

async function applyImportJson(): Promise<void> {
    if (!jsonModal.value) return;
    try {
        const parsed = JSON.parse(jsonModal.value.text) as DashboardDef;
        const res = await fetch(`${props.bootstrap.routes.apiBase}/dashboards/import-json`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify(parsed),
        });
        const json = (await res.json()) as { dashboard?: DashboardDef; message?: string };
        if (!res.ok || !json.dashboard) {
            setStatus(json.message ?? 'Import failed');
            return;
        }
        dashboards.value.push(json.dashboard);
        activeIndex.value = dashboards.value.length - 1;
        jsonModal.value = null;
        setStatus('Imported JSON');
    } catch {
        setStatus('Invalid JSON');
    }
}

async function duplicateDashboard(): Promise<void> {
    const dash = activeDashboard.value;
    if (!dash.id) return;
    const res = await fetch(`${props.bootstrap.routes.apiBase}/dashboards/${dash.slug}/duplicate`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        credentials: 'same-origin',
    });
    const json = (await res.json()) as { dashboard?: DashboardDef; message?: string };
    if (!res.ok || !json.dashboard) {
        setStatus(json.message ?? 'Duplicate failed');
        return;
    }
    dashboards.value.push(json.dashboard);
    activeIndex.value = dashboards.value.length - 1;
    selectedPanelIdx.value = 0;
    setStatus('Duplicated dashboard');
}

async function deleteDashboard(): Promise<void> {
    const dash = activeDashboard.value;
    if (!dash.id) {
        if (dashboards.value.length > 1) {
            dashboards.value.splice(activeIndex.value, 1);
            activeIndex.value = Math.max(0, activeIndex.value - 1);
        }
        return;
    }
    if (!window.confirm(`Delete dashboard "${dash.title}"?`)) {
        return;
    }
    const res = await fetch(`${props.bootstrap.routes.apiBase}/dashboards/${dash.slug}`, {
        method: 'DELETE',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        credentials: 'same-origin',
    });
    if (!res.ok) {
        setStatus('Delete failed');
        return;
    }
    dashboards.value.splice(activeIndex.value, 1);
    if (dashboards.value.length === 0) {
        dashboards.value.push(createBlankDashboard());
    }
    activeIndex.value = Math.max(0, Math.min(activeIndex.value, dashboards.value.length - 1));
    selectedPanelIdx.value = 0;
    setStatus('Dashboard deleted');
}

const playlistTokens = ref<PlaylistTokenItem[]>([]);
const playlistName = ref('');
const playlistSelectedIds = ref<number[]>([]);
const playlistUrlPlain = ref<string | null>(null);

async function loadPlaylistTokens(): Promise<void> {
    if (!props.bootstrap.canEdit) return;
    const res = await fetch(`${props.bootstrap.routes.apiBase}/tv-tokens`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });
    if (!res.ok) return;
    const json = (await res.json()) as { tokens: PlaylistTokenItem[] };
    playlistTokens.value = json.tokens;
}

async function createPlaylistToken(): Promise<void> {
    if (!playlistName.value.trim() || playlistSelectedIds.value.length === 0) {
        setStatus('Enter playlist name and select at least 1 saved dashboard.');
        return;
    }
    const res = await fetch(`${props.bootstrap.routes.apiBase}/tv-tokens`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            name: playlistName.value.trim(),
            dashboardIds: playlistSelectedIds.value,
        }),
    });
    const json = (await res.json()) as { item?: PlaylistTokenItem; tvUrl?: string; message?: string };
    if (!res.ok || !json.item) {
        setStatus(json.message ?? 'Failed to create playlist token');
        return;
    }
    playlistTokens.value.push(json.item);
    playlistUrlPlain.value = json.tvUrl ?? null;
    playlistName.value = '';
    setStatus('Playlist TV Token created');
}

async function deletePlaylistToken(id: number): Promise<void> {
    const res = await fetch(`${props.bootstrap.routes.apiBase}/tv-tokens/${id}`, {
        method: 'DELETE',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        credentials: 'same-origin',
    });
    if (!res.ok) return;
    playlistTokens.value = playlistTokens.value.filter((t) => t.id !== id);
    setStatus('Playlist token revoked');
}

onMounted(() => {
    void loadPlaylistTokens();
});
</script>

<template>
    <div
        class="min-h-screen bg-[var(--lg-bg)] text-[var(--lg-fg)] p-4 md:p-5"
        :class="{ 'lg-light': activeDashboard.theme === 'light' }"
    >
        <div class="max-w-[1600px] mx-auto space-y-4">
            <header class="rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <h1 class="text-sm font-semibold">LibreNMS Grapher — Builder</h1>
                    <span v-if="statusMsg" class="text-xs font-medium text-green-500">{{ statusMsg }}</span>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <a
                        v-if="activeDashboard.id"
                        :href="`${bootstrap.routes.tvBase}/${persistedSlugs[activeIndex] ?? activeDashboard.slug}.png`"
                        target="_blank"
                        rel="noopener"
                        class="px-3 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] font-medium"
                    >
                        Open .png
                    </a>
                    <a
                        v-if="activeDashboard.id"
                        :href="`${bootstrap.routes.tvBase}/${persistedSlugs[activeIndex] ?? activeDashboard.slug}`"
                        target="_blank"
                        rel="noopener"
                        class="px-3 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] font-medium"
                    >
                        Open TV Display
                    </a>
                    <button
                        v-if="bootstrap.canEdit && activeDashboard.id"
                        type="button"
                        class="px-3 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] font-medium"
                        @click="duplicateDashboard"
                    >
                        Duplicate
                    </button>
                    <button
                        v-if="bootstrap.canEdit && activeDashboard.id"
                        type="button"
                        class="px-3 py-1.5 rounded-md border border-red-500/40 text-red-400 hover:bg-red-500/10 font-medium"
                        @click="deleteDashboard"
                    >
                        Delete
                    </button>
                    <button
                        v-if="bootstrap.canEdit"
                        type="button"
                        :disabled="saving"
                        class="px-3 py-1.5 rounded-md bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] font-medium disabled:opacity-60"
                        @click="saveDashboard"
                    >
                        {{ saving ? 'Saving…' : 'Save Dashboard' }}
                    </button>
                </div>
            </header>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                <!-- Left Column: Profiles & Display Settings -->
                <aside class="lg:col-span-3 space-y-4">
                    <section class="rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-semibold">Dashboards</h2>
                            <button
                                v-if="bootstrap.canEdit"
                                type="button"
                                class="px-2.5 py-1 rounded-md text-xs font-medium bg-[var(--lg-primary)] text-[var(--lg-primary-fg)]"
                                @click="addNewDashboard"
                            >
                                + New
                            </button>
                        </div>
                        <div class="space-y-1.5">
                            <button
                                v-for="(d, idx) in dashboards"
                                :key="d.slug + idx"
                                type="button"
                                class="w-full text-left px-3 py-2 rounded-lg border text-xs font-medium flex items-center justify-between"
                                :class="idx === activeIndex
                                    ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)]'
                                    : 'border-[var(--lg-border)] bg-[var(--lg-bg)] hover:border-[var(--lg-primary)]'"
                                @click="activeIndex = idx; selectedPanelIdx = 0; tvTokenPlain = null"
                            >
                                <span class="truncate">{{ d.title }}</span>
                                <span class="text-[var(--lg-muted)] tabular-nums shrink-0">{{ d.panels.length }} panels</span>
                            </button>
                        </div>
                    </section>

                    <section class="rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] p-4 space-y-3 text-xs">
                        <h2 class="text-sm font-semibold">Display Settings</h2>
                        <label class="block space-y-1">
                            <span class="text-[var(--lg-muted)] block">Dashboard Title</span>
                            <input
                                :value="activeDashboard.title"
                                type="text"
                                class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 text-xs"
                                @input="onTitleInput(($event.target as HTMLInputElement).value)"
                            />
                        </label>
                        <div class="space-y-1">
                            <span class="text-[var(--lg-muted)] block">URL Slug (<code>/grapher/tv/{{ activeDashboard.slug || '...' }}</code>)</span>
                            <div class="flex items-center gap-1.5">
                                <input
                                    v-model="activeDashboard.slug"
                                    type="text"
                                    placeholder="upstream-iix"
                                    class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1.5 text-xs font-mono"
                                    @input="slugManuallyEdited = true"
                                />
                                <button
                                    type="button"
                                    class="shrink-0 px-2 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] text-xs"
                                    @click="syncSlugFromTitle"
                                >
                                    From Title
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <label class="space-y-1">
                                <span class="text-[var(--lg-muted)] block">Default Range</span>
                                <select v-model="activeDashboard.defaultTimeframe" class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs">
                                    <option value="15m">15m</option>
                                    <option value="1h">1h</option>
                                    <option value="3h">3h</option>
                                    <option value="6h">6h</option>
                                    <option value="12h">12h</option>
                                    <option value="24h">24h</option>
                                    <option value="48h">48h</option>
                                    <option value="3d">3d</option>
                                    <option value="7d">7d</option>
                                    <option value="30d">30d</option>
                                </select>
                            </label>
                            <label class="space-y-1">
                                <span class="text-[var(--lg-muted)] block">Refresh</span>
                                <select v-model.number="activeDashboard.refreshSeconds" class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs">
                                    <option :value="30">30s</option>
                                    <option :value="60">60s</option>
                                    <option :value="120">120s</option>
                                    <option :value="300">300s</option>
                                </select>
                            </label>
                            <label class="space-y-1">
                                <span class="text-[var(--lg-muted)] block">Grid Columns</span>
                                <select v-model.number="activeDashboard.layoutCols" class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs">
                                    <option :value="1">1 Column</option>
                                    <option :value="2">2 Columns</option>
                                    <option :value="3">3 Columns</option>
                                    <option :value="4">4 Columns</option>
                                </select>
                            </label>
                            <label class="space-y-1">
                                <span class="text-[var(--lg-muted)] block">Theme</span>
                                <select v-model="activeDashboard.theme" class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs">
                                    <option value="dark">Dark NOC</option>
                                    <option value="light">Light LibreNMS</option>
                                </select>
                            </label>
                        </div>

                        <div class="pt-2 border-t border-[var(--lg-border)] space-y-2">
                            <span class="text-[var(--lg-muted)] block">Graph Color Palette</span>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button
                                    v-for="pal in GRAPH_PALETTES"
                                    :key="pal.id"
                                    type="button"
                                    class="flex items-center gap-1.5 rounded-md border px-2 py-1.5 text-left text-xs transition-colors"
                                    :class="(activeDashboard.colorPalette ?? DEFAULT_GRAPH_PALETTE) === pal.id
                                        ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)] font-semibold'
                                        : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-muted)] hover:text-[var(--lg-fg)]'"
                                    @click="selectBuilderPalette(pal.id)"
                                >
                                    <span class="inline-flex shrink-0 items-center -space-x-1">
                                        <span
                                            class="h-2.5 w-2.5 rounded-full border border-black/20"
                                            :style="{ backgroundColor: activeDashboard.theme === 'light' ? pal.light.inStroke : pal.dark.inStroke }"
                                        ></span>
                                        <span
                                            class="h-2.5 w-2.5 rounded-full border border-black/20"
                                            :style="{ backgroundColor: activeDashboard.theme === 'light' ? pal.light.outStroke : pal.dark.outStroke }"
                                        ></span>
                                    </span>
                                    <span class="truncate">{{ pal.label }}</span>
                                </button>
                                <button
                                    type="button"
                                    class="flex items-center gap-1.5 rounded-md border px-2 py-1.5 text-left text-xs transition-colors"
                                    :class="activeDashboard.colorPalette === 'custom'
                                        ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)] font-semibold'
                                        : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-muted)] hover:text-[var(--lg-fg)]'"
                                    @click="selectBuilderPalette('custom')"
                                >
                                    <span class="inline-flex shrink-0 items-center -space-x-1">
                                        <span
                                            class="h-2.5 w-2.5 rounded-full border border-black/20"
                                            :style="{ backgroundColor: activeDashboard.customInColor ?? activePaletteColors.inStroke }"
                                        ></span>
                                        <span
                                            class="h-2.5 w-2.5 rounded-full border border-black/20"
                                            :style="{ backgroundColor: activeDashboard.customOutColor ?? activePaletteColors.outStroke }"
                                        ></span>
                                    </span>
                                    <span>Custom…</span>
                                </button>
                            </div>
                            <div v-if="activeDashboard.colorPalette === 'custom'" class="grid grid-cols-2 gap-2 pt-0.5">
                                <label class="flex items-center justify-between gap-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1">
                                    <span class="text-[var(--lg-muted)]">IN</span>
                                    <input
                                        type="color"
                                        :value="activeDashboard.customInColor ?? activePaletteColors.inStroke"
                                        class="h-5 w-7 cursor-pointer border-0 bg-transparent p-0"
                                        @input="activeDashboard.customInColor = ($event.target as HTMLInputElement).value"
                                    />
                                </label>
                                <label class="flex items-center justify-between gap-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1">
                                    <span class="text-[var(--lg-muted)]">OUT</span>
                                    <input
                                        type="color"
                                        :value="activeDashboard.customOutColor ?? activePaletteColors.outStroke"
                                        class="h-5 w-7 cursor-pointer border-0 bg-transparent p-0"
                                        @input="activeDashboard.customOutColor = ($event.target as HTMLInputElement).value"
                                    />
                                </label>
                            </div>

                            <div class="pt-1.5 space-y-1.5">
                                <span class="text-[var(--lg-muted)] block">Graph Style</span>
                                <div class="grid grid-cols-2 gap-1.5">
                                    <button
                                        v-for="st in GRAPH_STYLES"
                                        :key="st.id"
                                        type="button"
                                        class="rounded-md border px-2 py-1.5 text-left text-xs transition-colors"
                                        :class="(activeDashboard.graphStyle ?? DEFAULT_GRAPH_STYLE) === st.id
                                            ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)] font-semibold'
                                            : 'border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-muted)] hover:text-[var(--lg-fg)]'"
                                        @click="activeDashboard.graphStyle = st.id"
                                    >
                                        {{ st.label }}
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2 pt-0.5">
                                <label class="space-y-1">
                                    <span class="text-[var(--lg-muted)] block">Curve</span>
                                    <select
                                        :value="activeDashboard.curveMode ?? DEFAULT_CURVE_MODE"
                                        class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs"
                                        @change="activeDashboard.curveMode = ($event.target as HTMLSelectElement).value as 'smooth' | 'linear'"
                                    >
                                        <option value="smooth">Smooth</option>
                                        <option value="linear">Linear</option>
                                    </select>
                                </label>
                                <label class="space-y-1">
                                    <span class="text-[var(--lg-muted)] block">Line Width</span>
                                    <select
                                        :value="activeDashboard.lineWidth ?? DEFAULT_LINE_WIDTH"
                                        class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs"
                                        @change="activeDashboard.lineWidth = ($event.target as HTMLSelectElement).value as 'thin' | 'normal' | 'bold'"
                                    >
                                        <option v-for="lw in GRAPH_LINE_WIDTHS" :key="lw.id" :value="lw.id">{{ lw.label }}</option>
                                    </select>
                                </label>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-[var(--lg-border)] space-y-2">
                            <div class="flex items-center justify-between">
                                <span>Auto-Carousel</span>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input v-model="activeDashboard.carouselEnabled" type="checkbox" />
                                    <span>{{ activeDashboard.carouselEnabled ? 'ON' : 'OFF (Pinned)' }}</span>
                                </label>
                            </div>
                            <label v-if="activeDashboard.carouselEnabled" class="flex items-center justify-between gap-2">
                                <span class="text-[var(--lg-muted)]">Carousel Interval</span>
                                <select
                                    v-model.number="activeDashboard.carouselIntervalSeconds"
                                    class="rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1 text-xs"
                                >
                                    <option :value="15">15s</option>
                                    <option :value="30">30s</option>
                                    <option :value="60">60s</option>
                                    <option :value="120">120s</option>
                                    <option :value="300">300s</option>
                                </select>
                            </label>
                            <p v-if="activeDashboard.carouselEnabled" class="text-[var(--lg-muted)]">
                                Rotates pages automatically within this dashboard (or across playlist dashboards when configured).
                            </p>
                        </div>

                        <div class="pt-2 border-t border-[var(--lg-border)] space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-medium">TV Display Token (Read-Only URL)</span>
                                <span class="text-[var(--lg-muted)]">{{ activeDashboard.tvTokenEnabled ? 'Enabled' : 'Disabled' }}</span>
                            </div>
                            <input
                                type="text"
                                readonly
                                :value="tvTokenPlain ?? (activeDashboard.tvTokenEnabled ? `${bootstrap.routes.tvBase}/${activeDashboard.slug}?token=••••` : `${bootstrap.routes.tvBase}/${activeDashboard.slug}`)"
                                class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs tabular-nums text-[var(--lg-muted)]"
                            />
                            <div class="flex items-center gap-2">
                                <button type="button" class="flex-1 px-2.5 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] text-xs" @click="rotateTvToken">
                                    Rotate Token
                                </button>
                                <button v-if="activeDashboard.tvTokenEnabled" type="button" class="px-2.5 py-1.5 rounded-md border border-red-500/40 text-red-400 hover:bg-red-500/10 text-xs" @click="revokeTvToken">
                                    Revoke
                                </button>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-[var(--lg-border)] flex items-center gap-2">
                            <button type="button" class="flex-1 px-2.5 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] text-xs font-medium" @click="openExportJson">
                                Export JSON
                            </button>
                            <button type="button" class="flex-1 px-2.5 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] text-xs font-medium" @click="jsonModal = { mode: 'import', text: '' }">
                                Import JSON
                            </button>
                        </div>

                        <!-- Playlist TV Tokens (Multi-Dashboard Carousel) -->
                        <div v-if="bootstrap.canEdit" class="pt-2 border-t border-[var(--lg-border)] space-y-2">
                            <span class="font-medium block">Playlist TV Tokens (Multi-Dashboard)</span>
                            <input
                                v-model="playlistName"
                                type="text"
                                placeholder="e.g. NOC Wall TV-1"
                                class="w-full rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1.5 text-xs"
                            />
                            <div class="max-h-24 overflow-y-auto space-y-1">
                                <label
                                    v-for="d in dashboards.filter((x) => Boolean(x.id))"
                                    :key="d.id"
                                    class="flex items-center gap-1.5 cursor-pointer text-xs text-[var(--lg-muted)]"
                                >
                                    <input v-model="playlistSelectedIds" type="checkbox" :value="d.id" />
                                    <span class="truncate text-[var(--lg-fg)]">{{ d.title }}</span>
                                </label>
                            </div>
                            <button
                                type="button"
                                class="w-full px-2.5 py-1.5 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] hover:bg-[var(--lg-accent)] text-xs font-medium"
                                @click="createPlaylistToken"
                            >
                                + Create Playlist Token
                            </button>
                            <input
                                v-if="playlistUrlPlain"
                                type="text"
                                readonly
                                :value="playlistUrlPlain"
                                class="w-full rounded-md border border-green-500/50 bg-[var(--lg-bg)] px-2 py-1 text-xs tabular-nums text-green-400"
                            />
                            <div v-if="playlistTokens.length > 0" class="space-y-1">
                                <div
                                    v-for="tok in playlistTokens"
                                    :key="tok.id"
                                    class="flex items-center justify-between gap-2 rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1 text-xs"
                                >
                                    <span class="truncate">{{ tok.name }} ({{ tok.dashboardIds.length }})</span>
                                    <button type="button" class="text-red-400 hover:underline shrink-0" @click="deletePlaylistToken(tok.id)">Revoke</button>
                                </div>
                            </div>
                        </div>
                    </section>
                </aside>

                <!-- Middle Column: Panels List -->
                <section class="lg:col-span-4 rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] p-4 flex flex-col gap-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold">Grid Panels</h2>
                        <button
                            v-if="bootstrap.canEdit"
                            type="button"
                            class="px-2.5 py-1 rounded-md text-xs font-medium bg-[var(--lg-primary)] text-[var(--lg-primary-fg)]"
                            @click="addPanel"
                        >
                            + Add Panel
                        </button>
                    </div>
                    <div class="space-y-2">
                        <div
                            v-for="(p, idx) in activeDashboard.panels"
                            :key="idx"
                            class="rounded-lg border px-3 py-2 flex items-center justify-between gap-2 cursor-pointer text-xs"
                            :class="idx === selectedPanelIdx
                                ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)]'
                                : 'border-[var(--lg-border)] bg-[var(--lg-bg)] hover:border-[var(--lg-primary)]'"
                            @click="selectedPanelIdx = idx"
                        >
                            <div class="min-w-0">
                                <div class="font-medium truncate">{{ idx + 1 }}. {{ p.title }}</div>
                                <div class="text-[var(--lg-muted)] tabular-nums">
                                    {{ p.type }} · {{ p.portIds.length }} port(s) · {{ p.scaleName }}
                                </div>
                            </div>
                            <div class="flex items-center gap-1 shrink-0" @click.stop>
                                <button type="button" class="px-1.5 py-0.5 rounded border border-[var(--lg-border)]" @click="movePanel(idx, -1)">↑</button>
                                <button type="button" class="px-1.5 py-0.5 rounded border border-[var(--lg-border)]" @click="movePanel(idx, 1)">↓</button>
                                <button type="button" class="px-1.5 py-0.5 rounded border border-[var(--lg-border)] text-red-400" @click="removePanel(idx)">×</button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Right Column: Inspector -->
                <div class="lg:col-span-5">
                    <PanelInspector
                        v-if="selectedPanel"
                        :panel="selectedPanel"
                        :scales="activeDashboard.scales"
                        @update="updateSelectedPanel"
                    />
                </div>
            </div>
        </div>

        <!-- JSON Export / Import Modal -->
        <div v-if="jsonModal" class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
            <div class="w-full max-w-xl rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] p-4 space-y-3 shadow-lg">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold">{{ jsonModal.mode === 'export' ? 'Export Dashboard JSON' : 'Import Dashboard JSON' }}</h3>
                    <button type="button" class="text-xs px-2 py-1 rounded border border-[var(--lg-border)]" @click="jsonModal = null">Close</button>
                </div>
                <textarea
                    v-model="jsonModal.text"
                    :readonly="jsonModal.mode === 'export'"
                    rows="14"
                    class="w-full text-xs font-mono bg-[var(--lg-bg)] border border-[var(--lg-border)] rounded-lg p-3 tabular-nums"
                ></textarea>
                <div v-if="jsonModal.mode === 'import'" class="flex justify-end">
                    <button type="button" class="px-3 py-1.5 rounded-md bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] text-xs font-medium" @click="applyImportJson">
                        Import
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
