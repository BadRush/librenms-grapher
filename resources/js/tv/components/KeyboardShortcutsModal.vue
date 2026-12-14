<script lang="ts">
/**
 * Returns true when focus is inside a text-entry or form control where
 * single-key shortcuts (/, ?, Space, arrows, digits) must not fire.
 */
export function isEditableTarget(target: EventTarget | null): boolean {
    const el = target as HTMLElement | null;
    if (!el) return false;
    const tag = el.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
    return Boolean(el.isContentEditable);
}
</script>

<script setup lang="ts">
defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    close: [];
}>();

interface ShortcutRow {
    keys: string[];
    description: string;
}

const SECTIONS: Array<{ title: string; items: ShortcutRow[] }> = [
    {
        title: 'Zoom & Grid Layout',
        items: [
            { keys: ['Ctrl', 'Scroll'], description: 'Zoom grid cards in / out (1×1 fullscreen to max)' },
            { keys: ['Ctrl', '0'], description: 'Reset grid zoom to Auto Best-Fit' },
            { keys: ['Drag'], description: 'Select time range inside any graph (double-click to reset)' },
            { keys: ['s', ','], description: 'Toggle Display Settings drawer (N×N grid, auto-carousel)' },
            { keys: ['f'], description: 'Toggle Fullscreen / Exit Fullscreen' },
        ],
    },
    {
        title: 'Navigation & Dashboards',
        items: [
            { keys: ['←', '→'], description: 'Previous / Next grid page (steps to next dashboard at ends)' },
            { keys: ['Space'], description: 'Play / Pause Auto-Carousel rotation' },
            { keys: ['p'], description: 'Open Quick Dashboard Switcher (↑ / ↓ + Enter)' },
            { keys: ['1', '–', '9'], description: 'Switch time window (15m, 1h, 3h, 6h, 12h, 24h, 3d, 7d, 30d)' },
        ],
    },
    {
        title: 'Search & Filters',
        items: [
            { keys: ['Ctrl', 'F'], description: 'Quick filter graphs by title on this display' },
            { keys: ['/'], description: 'Focus graph search bar' },
            { keys: ['a'], description: 'Toggle alert filter (Down / Stale / ≥80% utilization)' },
            { keys: ['?'], description: 'Toggle this Keyboard Shortcuts cheatsheet' },
            { keys: ['Esc'], description: 'Clear search or close active modal / drawer' },
        ],
    },
];
</script>

<template>
    <div
        v-if="open"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
        @click.self="emit('close')"
    >
        <div class="w-full max-w-lg overflow-hidden rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] text-[var(--lg-fg)] shadow-2xl">
            <div class="flex items-center justify-between border-b border-[var(--lg-border)] px-5 py-3">
                <h2 class="text-sm font-semibold">Keyboard Shortcuts</h2>
                <button
                    type="button"
                    aria-label="Close Keyboard Shortcuts"
                    class="rounded px-2 py-1 text-xs text-[var(--lg-muted)] hover:bg-[var(--lg-accent)] hover:text-[var(--lg-fg)]"
                    @click="emit('close')"
                >
                    ✕
                </button>
            </div>

            <div class="max-h-[75vh] overflow-y-auto px-5 py-4 space-y-4">
                <div v-for="sec in SECTIONS" :key="sec.title" class="space-y-1.5">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-[var(--lg-muted)]">
                        {{ sec.title }}
                    </h3>
                    <div class="divide-y divide-[var(--lg-border)] rounded-lg border border-[var(--lg-border)] bg-[var(--lg-bg)]">
                        <div
                            v-for="item in sec.items"
                            :key="item.description"
                            class="flex items-center justify-between gap-3 px-3 py-2 text-xs"
                        >
                            <span>{{ item.description }}</span>
                            <span class="flex shrink-0 items-center gap-1">
                                <template v-for="(k, idx) in item.keys" :key="`${k}-${idx}`">
                                    <span v-if="k === '–'" class="text-[var(--lg-muted)]">–</span>
                                    <kbd
                                        v-else
                                        class="inline-flex min-w-[22px] items-center justify-center rounded border border-[var(--lg-border)] bg-[var(--lg-card)] px-1.5 py-0.5 font-mono text-xs font-semibold"
                                    >
                                        {{ k }}
                                    </kbd>
                                </template>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between border-t border-[var(--lg-border)] bg-[var(--lg-bg)]/60 px-5 py-2.5 text-xs text-[var(--lg-muted)]">
                <span>Shortcuts pause automatically while typing.</span>
                <span class="font-mono">Esc to close</span>
            </div>
        </div>
    </div>
</template>
