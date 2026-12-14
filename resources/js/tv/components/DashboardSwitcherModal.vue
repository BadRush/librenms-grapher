<script setup lang="ts">
import type { TvDashboardLink } from '@/shared/types';

defineProps<{
    open: boolean;
    dashboards: TvDashboardLink[];
    activeSlug: string;
    selectedIndex: number;
}>();

const emit = defineEmits<{
    close: [];
    select: [slug: string];
}>();
</script>

<template>
    <div
        v-if="open"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-start justify-center bg-black/65 p-4 pt-20"
        @click.self="emit('close')"
    >
        <div class="w-full max-w-md overflow-hidden rounded-xl border border-[var(--lg-border)] bg-[var(--lg-card)] text-[var(--lg-fg)] shadow-2xl">
            <div class="flex items-center justify-between border-b border-[var(--lg-border)] px-4 py-3">
                <span class="text-sm font-semibold">Switch Dashboard</span>
                <span class="font-mono text-xs text-[var(--lg-muted)]">↑ / ↓ · Enter</span>
            </div>

            <div class="max-h-80 overflow-y-auto divide-y divide-[var(--lg-border)] p-1.5 text-xs">
                <button
                    v-for="(d, idx) in dashboards"
                    :key="d.slug"
                    type="button"
                    class="flex w-full items-center justify-between gap-2 rounded-md px-3 py-2.5 text-left transition-colors"
                    :class="idx === selectedIndex
                        ? 'bg-[var(--lg-accent)] font-semibold text-[var(--lg-fg)]'
                        : 'hover:bg-[var(--lg-accent)]/60 text-[var(--lg-fg)]'"
                    @click="emit('select', d.slug)"
                >
                    <span class="truncate">{{ d.title }}</span>
                    <span class="flex items-center gap-2 shrink-0 font-mono text-[var(--lg-muted)]">
                        <span v-if="d.slug === activeSlug" class="text-[var(--lg-primary)] font-semibold">Active</span>
                        <span v-if="d.panelCount !== undefined">{{ d.panelCount }} panels</span>
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>
