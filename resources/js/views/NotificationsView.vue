<template>
    <div class="max-w-2xl mx-auto space-y-4">
        <div class="flex flex-wrap gap-2">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                @click="filter = tab.id"
                :class="[
                    'px-4 py-1.5 rounded-full text-xs font-semibold transition',
                    filter === tab.id ? 'bg-sky-500 text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-sky-50',
                ]"
            >
                {{ tab.label }}
            </button>
        </div>

        <div v-if="!filtered.length" class="bg-white rounded-2xl border border-sky-100 p-8 text-center text-sm text-slate-400">
            Tidak ada notifikasi pada kategori ini.
        </div>

        <div v-else class="space-y-2.5">
            <router-link
                v-for="item in filtered"
                :key="item.id"
                :to="item.to || '/'"
                class="flex items-start gap-3 p-4 rounded-2xl bg-white border border-slate-100 shadow-sm hover:border-sky-300 transition"
            >
                <div :class="['w-10 h-10 rounded-xl flex items-center justify-center shrink-0', iconBg(item.category)]">
                    <component :is="iconComp(item.category)" class="w-5 h-5" :class="iconFg(item.category)" />
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <div class="font-semibold text-sm text-slate-900 truncate">{{ item.title }}</div>
                        <span class="text-[11px] text-slate-400 shrink-0">{{ formatDate(item.time) }}</span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2">{{ item.body }}</p>
                </div>
                <span v-if="item.unread" class="w-2.5 h-2.5 rounded-full bg-sky-500 mt-1.5 shrink-0"></span>
            </router-link>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useBrandingStore } from '@/stores/branding';
import { Mail, Info, Settings } from 'lucide-vue-next';

const branding = useBrandingStore();
const filter = ref('all');

const tabs = [
    { id: 'all', label: 'Semua' },
    { id: 'surat', label: 'Surat' },
    { id: 'informasi', label: 'Disposisi' },
    { id: 'sistem', label: 'Sistem' },
];

const filtered = computed(() => {
    if (filter.value === 'all') return branding.notifications;
    return branding.notifications.filter((n) => n.category === filter.value);
});

const iconComp = (cat) => ({ surat: Mail, informasi: Info, sistem: Settings }[cat] || Info);
const iconBg = (cat) => ({ surat: 'bg-sky-100', informasi: 'bg-emerald-100', sistem: 'bg-purple-100' }[cat] || 'bg-slate-100');
const iconFg = (cat) => ({ surat: 'text-sky-600', informasi: 'text-emerald-600', sistem: 'text-purple-600' }[cat] || 'text-slate-600');

const formatDate = (val) => {
    if (!val) return '';
    return new Date(val).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
};

onMounted(() => branding.fetchMobileSummary());
</script>
