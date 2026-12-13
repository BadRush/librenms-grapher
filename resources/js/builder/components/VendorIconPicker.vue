<script setup lang="ts">
import { onMounted, ref } from 'vue';
import type { VendorAssetItem } from '@/shared/types';

const props = defineProps<{
    selectedAssetId: number | null | undefined;
}>();

const emit = defineEmits<{
    select: [assetId: number | null];
}>();

const assets = ref<VendorAssetItem[]>([]);
const vendorDir = ref('storage/app/grapher/assets/vendors');
const busy = ref(false);
const errorMsg = ref('');
const fileInput = ref<HTMLInputElement | null>(null);

function csrfToken(): string {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function fetchAssets(): Promise<void> {
    const res = await fetch('/grapher/api/assets?kind=vendor', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });
    if (!res.ok) return;
    const data = (await res.json()) as { assets: VendorAssetItem[]; vendorDir?: string };
    assets.value = data.assets;
    if (data.vendorDir) vendorDir.value = data.vendorDir;
}

async function onFileChange(ev: Event): Promise<void> {
    const input = ev.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    busy.value = true;
    errorMsg.value = '';
    try {
        const form = new FormData();
        form.append('kind', 'vendor');
        form.append('file', file);
        const res = await fetch('/grapher/api/assets', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            credentials: 'same-origin',
            body: form,
        });
        const data = (await res.json()) as { asset?: VendorAssetItem; message?: string };
        if (!res.ok || !data.asset) {
            errorMsg.value = data.message ?? 'Upload failed.';
            return;
        }
        if (!assets.value.some((a) => a.id === data.asset!.id)) {
            assets.value.unshift(data.asset);
        }
        emit('select', data.asset.id);
    } finally {
        busy.value = false;
    }
}

async function syncFolder(): Promise<void> {
    busy.value = true;
    errorMsg.value = '';
    try {
        const res = await fetch('/grapher/api/assets/sync', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            credentials: 'same-origin',
        });
        const data = (await res.json()) as { assets?: VendorAssetItem[]; message?: string };
        if (!res.ok) {
            errorMsg.value = data.message ?? 'Sync failed.';
            return;
        }
        if (data.assets) {
            assets.value = data.assets;
        }
    } finally {
        busy.value = false;
    }
}

onMounted(() => {
    void fetchAssets();
});
</script>

<template>
    <div class="pt-3 border-t border-[var(--lg-border)] space-y-2 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-semibold text-[var(--lg-fg)]">Vendor Icon</span>
            <div class="flex items-center gap-1.5">
                <button
                    v-if="selectedAssetId"
                    type="button"
                    class="px-2 py-1 rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-fg)] hover:bg-[var(--lg-accent)]"
                    @click="emit('select', null)"
                >
                    Clear
                </button>
                <button
                    type="button"
                    :disabled="busy"
                    class="px-2 py-1 rounded border border-[var(--lg-border)] bg-[var(--lg-bg)] text-[var(--lg-fg)] hover:bg-[var(--lg-accent)] disabled:opacity-60"
                    @click="syncFolder"
                >
                    Sync vendors/
                </button>
                <button
                    type="button"
                    :disabled="busy"
                    class="px-2 py-1 rounded bg-[var(--lg-primary)] text-[var(--lg-primary-fg)] font-medium disabled:opacity-60"
                    @click="fileInput?.click()"
                >
                    + Upload
                </button>
                <input
                    ref="fileInput"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    class="hidden"
                    @change="onFileChange"
                />
            </div>
        </div>

        <div v-if="errorMsg" class="text-red-500">{{ errorMsg }}</div>

        <div
            v-if="assets.length > 0"
            class="grid grid-cols-4 sm:grid-cols-6 gap-1.5 max-h-28 overflow-y-auto rounded-md border border-[var(--lg-border)] bg-[var(--lg-bg)] p-1.5"
        >
            <button
                v-for="asset in assets"
                :key="asset.id"
                type="button"
                class="flex flex-col items-center gap-1 rounded border p-1.5 text-center transition-colors"
                :class="selectedAssetId === asset.id
                    ? 'border-[var(--lg-primary)] bg-[var(--lg-accent)] text-[var(--lg-fg)]'
                    : 'border-[var(--lg-border)] bg-[var(--lg-card)] text-[var(--lg-muted)] hover:border-[var(--lg-primary)]'"
                :title="asset.name"
                @click="emit('select', asset.id)"
            >
                <img :src="asset.url" :alt="asset.name" class="w-5 h-5 object-contain" />
                <span class="w-full truncate text-[10px]">{{ asset.name }}</span>
            </button>
        </div>

        <div class="text-[var(--lg-muted)]">
            Drop PNG/JPG/WebP in <code>{{ vendorDir }}</code> (SVG rejected).
        </div>
    </div>
</template>
