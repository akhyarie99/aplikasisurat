<template>
    <div
        v-if="meta && (meta.total > 0 || (meta.last_page || 1) > 1)"
        class="mt-4 flex flex-wrap items-center justify-between gap-3 pt-3.5 border-t border-sky-100 text-xs text-slate-600"
    >
        <div class="flex flex-wrap items-center gap-3">
            <span>
                Menampilkan
                <strong class="text-slate-900">{{ meta.from ?? 0 }}–{{ meta.to ?? 0 }}</strong>
                dari
                <strong class="text-slate-900">{{ meta.total ?? 0 }}</strong>
                data
            </span>
            <label class="inline-flex items-center gap-1.5">
                <span class="text-slate-500">Per halaman:</span>
                <select
                    :value="currentPerPage"
                    @change="$emit('update:perPage', Number($event.target.value))"
                    class="px-2 py-1 bg-white border border-sky-200 rounded-lg text-xs text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-400"
                >
                    <option v-for="opt in perPageOptions" :key="opt" :value="opt">{{ opt }}</option>
                </select>
            </label>
        </div>

        <div class="flex flex-wrap items-center gap-1">
            <button
                type="button"
                :disabled="currentPage <= 1"
                @click="$emit('update:page', currentPage - 1)"
                class="px-2.5 py-1.5 rounded-lg border border-sky-200 bg-white text-slate-700 font-medium hover:bg-sky-50 disabled:opacity-40 disabled:cursor-not-allowed transition"
            >
                &laquo; Sebelumnya
            </button>

            <template v-for="(item, idx) in pageItems" :key="idx">
                <span v-if="item === '...'" class="px-2 py-1 text-slate-400 select-none">...</span>
                <button
                    v-else
                    type="button"
                    @click="$emit('update:page', item)"
                    :class="[
                        'min-w-[30px] px-2.5 py-1.5 rounded-lg font-semibold transition border',
                        item === currentPage
                            ? 'bg-sky-500 text-white border-sky-500 shadow-sm'
                            : 'bg-white text-slate-700 border-sky-200 hover:bg-sky-50',
                    ]"
                >
                    {{ item }}
                </button>
            </template>

            <button
                type="button"
                :disabled="currentPage >= lastPage"
                @click="$emit('update:page', currentPage + 1)"
                class="px-2.5 py-1.5 rounded-lg border border-sky-200 bg-white text-slate-700 font-medium hover:bg-sky-50 disabled:opacity-40 disabled:cursor-not-allowed transition"
            >
                Berikutnya &raquo;
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    meta: { type: Object, default: null },
    perPageOptions: { type: Array, default: () => [10, 15, 25, 50] },
});

defineEmits(['update:page', 'update:perPage']);

const currentPage = computed(() => Number(props.meta?.current_page ?? props.meta?.page ?? 1));
const lastPage = computed(() => Math.max(1, Number(props.meta?.last_page ?? 1)));
const currentPerPage = computed(() => Number(props.meta?.per_page ?? 10));

const pageItems = computed(() => {
    const total = lastPage.value;
    const cur = currentPage.value;
    if (total <= 7) {
        return Array.from({ length: total }, (_, i) => i + 1);
    }
    const items = [1];
    if (cur > 3) items.push('...');
    const start = Math.max(2, cur - 1);
    const end = Math.min(total - 1, cur + 1);
    for (let p = start; p <= end; p++) items.push(p);
    if (cur < total - 2) items.push('...');
    items.push(total);
    return items;
});
</script>
