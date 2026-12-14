<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { formatDateTimeLocal, formatLiveClock } from '@/shared/format';

const props = withDefaults(
    defineProps<{
        title: string;
        activeRange: string;
        timezone: string;
        isOffline: boolean;
        pageIndex?: number;
        totalPages?: number;
        canNavigate?: boolean;
        alertOnly?: boolean;
        rotateActive?: boolean;
        rotatePaused?: boolean;
        searchOpen?: boolean;
        searchQuery?: string;
        controlsFaded?: boolean;
    }>(),
    {
        pageIndex: 0,
        totalPages: 1,
        canNavigate: false,
        alertOnly: false,
        rotateActive: false,
        rotatePaused: false,
        searchOpen: false,
        searchQuery: '',
        controlsFaded: false,
    },
);

const emit = defineEmits<{
    selectRange: [range: string];
    selectCustom: [from: number, to: number];
    prevPage: [];
    nextPage: [];
    openSettings: [];
    openShortcuts: [];
    toggleRotatePause: [];
    updateSearch: [query: string];
    closeSearch: [];
}>();

const quickRanges = ['15m', '1h', '3h'];
const moreRanges = ['6h', '12h', '24h', '3d', '7d', '30d'];

const menuOpen = ref(false);
const customOpen = ref(false);
const customFrom = ref('');
const customTo = ref('');
const clockText = ref('');
const searchInputEl = ref<HTMLInputElement | null>(null);
let clockTimer: number | null = null;

const isMoreActive = computed(() => !quickRanges.includes(props.activeRange));
const moreLabel = computed(() =>
    isMoreActive.value ? (props.activeRange === 'custom' ? 'Custom' : props.activeRange) : 'Custom',
);

function updateClock(): void {
    clockText.value = formatLiveClock(new Date(), props.timezone);
}

function chooseQuick(range: string): void {
    menuOpen.value = false;
    customOpen.value = false;
    emit('selectRange', range);
}

function chooseMore(range: string): void {
    menuOpen.value = false;
    if (range === 'custom') {
        const now = new Date();
        const past = new Date(now.getTime() - 8 * 3600 * 1000);
        customTo.value = formatDateTimeLocal(now, props.timezone);
        customFrom.value = formatDateTimeLocal(past, props.timezone);
        customOpen.value = true;
        return;
    }
    customOpen.value = false;
    emit('selectRange', range);
}

function applyCustom(): void {
    const f = Math.floor(new Date(customFrom.value).getTime() / 1000);
    const t = Math.floor(new Date(customTo.value).getTime() / 1000);
    if (!Number.isNaN(f) && !Number.isNaN(t) && t > f) {
        customOpen.value = false;
        emit('selectCustom', f, t);
    }
}

function closeAll(): void {
    menuOpen.value = false;
    customOpen.value = false;
}

function focusSearch(): void {
    void nextTick(() => {
        searchInputEl.value?.focus();
        searchInputEl.value?.select();
    });
}

defineExpose({ focusSearch });

watch(
    () => props.searchOpen,
    (open) => {
        if (open) {
            focusSearch();
        }
    },
);

onMounted(() => {
    updateClock();
    clockTimer = window.setInterval(updateClock, 1000);
    window.addEventListener('click', closeAll);
});

onBeforeUnmount(() => {
    if (clockTimer !== null) {
        window.clearInterval(clockTimer);
    }
    window.removeEventListener('click', closeAll);
});
</script>

<template>
    <header class="relative flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 border-b border-[var(--lg-border)] bg-[var(--lg-card)]">
        <div class="flex items-center gap-2.5 min-w-0">
            <h1 class="text-sm font-semibold tracking-tight text-[var(--lg-fg)] truncate">{{ title }}</h1>
            <span
                v-if="totalPages > 1"
                class="rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-1.5 py-0.5 font-mono text-xs tabular-nums text-[var(--lg-muted)] shrink-0"
            >
                {{ pageIndex + 1 }}/{{ totalPages }}
            </span>
            <span v-if="alertOnly" class="text-xs font-semibold text-amber-500 shrink-0">ALERT</span>
            <span v-if="isOffline" class="text-xs font-semibold text-amber-500 shrink-0">OFFLINE</span>
        </div>

        <div v-if="searchOpen" class="flex items-center gap-1.5" @click.stop>
            <input
                ref="searchInputEl"
                type="text"
                :value="searchQuery"
                placeholder="Filter graphs…"
                class="w-44 rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2.5 py-1 text-xs text-[var(--lg-fg)] focus:border-[var(--lg-primary)] focus:outline-none"
                @input="emit('updateSearch', ($event.target as HTMLInputElement).value)"
            />
            <button
                type="button"
                aria-label="Clear search"
                class="rounded border border-[var(--lg-border)] px-2 py-1 text-xs text-[var(--lg-muted)] hover:text-[var(--lg-fg)]"
                @click="emit('closeSearch')"
            >
                ×
            </button>
        </div>

        <div class="relative flex items-center gap-1.5 shrink-0" @click.stop>
            <div class="inline-flex items-center rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] p-0.5 tabular-nums">
                <button
                    v-for="r in quickRanges"
                    :key="r"
                    type="button"
                    class="px-2.5 py-0.5 rounded text-xs transition-colors"
                    :class="activeRange === r
                        ? 'font-semibold bg-[var(--lg-primary)] text-[var(--lg-primary-fg)]'
                        : 'text-[var(--lg-muted)] hover:text-[var(--lg-fg)]'"
                    @click="chooseQuick(r)"
                >
                    {{ r }}
                </button>
                <button
                    type="button"
                    class="px-2.5 py-0.5 rounded text-xs inline-flex items-center gap-1 transition-colors"
                    :class="isMoreActive
                        ? 'font-semibold bg-[var(--lg-primary)] text-[var(--lg-primary-fg)]'
                        : 'text-[var(--lg-muted)] hover:text-[var(--lg-fg)]'"
                    @click="customOpen = false; menuOpen = !menuOpen"
                >
                    <span>{{ moreLabel }}</span>
                    <span>▾</span>
                </button>
            </div>

            <div
                v-if="menuOpen"
                class="absolute top-full right-0 mt-1.5 z-50 w-40 rounded-lg border border-[var(--lg-border)] bg-[var(--lg-card)] p-1 shadow-lg text-xs"
            >
                <button
                    v-for="r in moreRanges"
                    :key="r"
                    type="button"
                    class="w-full text-left px-2.5 py-1.5 rounded hover:bg-[var(--lg-accent)] text-[var(--lg-fg)]"
                    :class="{ 'bg-[var(--lg-accent)] font-semibold': activeRange === r }"
                    @click="chooseMore(r)"
                >
                    {{ r }}
                </button>
                <div class="my-1 border-t border-[var(--lg-border)]"></div>
                <button
                    type="button"
                    class="w-full text-left px-2.5 py-1.5 rounded hover:bg-[var(--lg-accent)] text-[var(--lg-fg)]"
                    :class="{ 'bg-[var(--lg-accent)] font-semibold': activeRange === 'custom' }"
                    @click="chooseMore('custom')"
                >
                    Custom Range…
                </button>
            </div>

            <div
                v-if="customOpen"
                class="absolute top-full right-0 mt-1.5 z-50 w-72 rounded-lg border border-[var(--lg-border)] bg-[var(--lg-card)] p-3 shadow-lg space-y-2.5 text-xs"
            >
                <div class="font-semibold text-[var(--lg-fg)]">Custom Time Range</div>
                <label class="block space-y-1">
                    <span class="text-[var(--lg-muted)] block">From</span>
                    <input
                        v-model="customFrom"
                        type="datetime-local"
                        class="w-full rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1 text-xs tabular-nums text-[var(--lg-fg)]"
                    />
                </label>
                <label class="block space-y-1">
                    <span class="text-[var(--lg-muted)] block">To</span>
                    <input
                        v-model="customTo"
                        type="datetime-local"
                        class="w-full rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] px-2 py-1 text-xs tabular-nums text-[var(--lg-fg)]"
                    />
                </label>
                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        class="px-2.5 py-1 rounded border border-[var(--lg-border)] text-xs text-[var(--lg-fg)]"
                        @click="customOpen = false"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="px-2.5 py-1 rounded bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] text-xs font-medium"
                        @click="applyCustom"
                    >
                        Apply
                    </button>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2 shrink-0 text-xs tabular-nums text-[var(--lg-muted)]">
            <span>{{ clockText }}</span>

            <div
                class="flex items-center gap-0.5 border-l border-[var(--lg-border)] pl-2 transition-opacity duration-300"
                :class="controlsFaded ? 'opacity-0 pointer-events-none' : 'opacity-100'"
                @click.stop
            >
                <template v-if="canNavigate">
                    <button
                        type="button"
                        title="Previous page (←)"
                        aria-label="Previous page"
                        class="inline-flex h-6 w-6 items-center justify-center rounded text-[var(--lg-muted)]/70 transition-colors hover:bg-[var(--lg-accent)]/70 hover:text-[var(--lg-fg)]"
                        @click="emit('prevPage')"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M15 18l-6-6 6-6" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        title="Next page (→)"
                        aria-label="Next page"
                        class="inline-flex h-6 w-6 items-center justify-center rounded text-[var(--lg-muted)]/70 transition-colors hover:bg-[var(--lg-accent)]/70 hover:text-[var(--lg-fg)]"
                        @click="emit('nextPage')"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 18l6-6-6-6" />
                        </svg>
                    </button>
                </template>
                <button
                    v-if="rotateActive"
                    type="button"
                    :title="rotatePaused ? 'Resume Auto-Carousel (Space)' : 'Pause Auto-Carousel (Space)'"
                    aria-label="Toggle Auto-Carousel"
                    class="inline-flex h-6 w-6 items-center justify-center rounded text-[var(--lg-muted)]/70 transition-colors hover:bg-[var(--lg-accent)]/70 hover:text-[var(--lg-fg)]"
                    @click="emit('toggleRotatePause')"
                >
                    <svg v-if="rotatePaused" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polygon points="7 5 19 12 7 19 7 5" />
                    </svg>
                    <svg v-else class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="9" y1="6" x2="9" y2="18" />
                        <line x1="15" y1="6" x2="15" y2="18" />
                    </svg>
                </button>
                <button
                    type="button"
                    title="Display Settings (s)"
                    aria-label="Display Settings"
                    class="inline-flex h-6 w-6 items-center justify-center rounded text-[var(--lg-muted)]/70 transition-colors hover:bg-[var(--lg-accent)]/70 hover:text-[var(--lg-fg)]"
                    @click="emit('openSettings')"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="4" y1="6" x2="20" y2="6" />
                        <line x1="4" y1="12" x2="20" y2="12" />
                        <line x1="4" y1="18" x2="20" y2="18" />
                        <circle cx="9" cy="6" r="2" fill="var(--lg-card)" />
                        <circle cx="15" cy="12" r="2" fill="var(--lg-card)" />
                        <circle cx="10" cy="18" r="2" fill="var(--lg-card)" />
                    </svg>
                </button>
                <button
                    type="button"
                    title="Keyboard Shortcuts (?)"
                    aria-label="Keyboard Shortcuts"
                    class="inline-flex h-6 w-6 items-center justify-center rounded text-[var(--lg-muted)]/70 transition-colors hover:bg-[var(--lg-accent)]/70 hover:text-[var(--lg-fg)]"
                    @click="emit('openShortcuts')"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" />
                        <path d="M9.5 9.25a2.5 2.5 0 0 1 4.75 1c0 1.5-2.25 1.75-2.25 3.25" />
                        <line x1="12" y1="17" x2="12.01" y2="17" />
                    </svg>
                </button>
            </div>
        </div>
    </header>
</template>
