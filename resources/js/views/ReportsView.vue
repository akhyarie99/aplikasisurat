<template>
    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-slate-900">Laporan Standar & Ekspor</h3>
                    <p class="text-xs text-slate-500">Buku Agenda, Kinerja SLA, Aging Report, dan Audit Trail Dokumen Rahasia.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button @click="download('pdf')" class="px-3.5 py-2 bg-rose-600 text-white rounded-lg text-xs font-semibold">Ekspor PDF</button>
                    <button @click="download('xlsx')" class="px-3.5 py-2 bg-emerald-600 text-white rounded-lg text-xs font-semibold">Ekspor Excel (.xlsx)</button>
                    <button @click="download('csv')" class="px-3.5 py-2 bg-slate-700 text-white rounded-lg text-xs font-semibold">Ekspor CSV</button>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    v-for="rt in reportTypes"
                    :key="rt.id"
                    @click="selectReport(rt.id)"
                    :class="[
                        'px-3.5 py-2 rounded-lg text-xs font-semibold border transition',
                        reportType === rt.id ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    {{ rt.label }}
                </button>
            </div>

            <div v-if="preview" class="overflow-x-auto">
                <table class="w-full text-xs text-left border">
                    <thead class="uppercase text-slate-600 bg-slate-50">
                        <tr>
                            <th v-for="h in preview.headers" :key="h" class="py-2 px-3 border">{{ h }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, i) in preview.rows" :key="i" class="hover:bg-slate-50">
                            <td v-for="(cell, j) in row" :key="j" class="py-2 px-3 border">{{ cell }}</td>
                        </tr>
                        <tr v-if="!preview.rows.length">
                            <td :colspan="preview.headers.length" class="py-6 text-center text-slate-400">Tidak ada data untuk laporan ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '@/services/api';

const reportType = ref('agenda');
const preview = ref(null);

const reportTypes = [
    { id: 'agenda', label: '1. Buku Agenda Masuk & Keluar' },
    { id: 'sla', label: '2. Laporan Kinerja SLA & Disposisi' },
    { id: 'aging', label: '3. Aging Report (Follow-Up Terbuka)' },
    { id: 'audit', label: '4. Audit Trail Dokumen Rahasia' },
];

const loadPreview = async () => {
    const { data } = await api.get('/reports/agenda/export', { params: { report_type: reportType.value, format: 'json' } });
    preview.value = data;
};

const selectReport = async (id) => {
    reportType.value = id;
    await loadPreview();
};

const download = async (format) => {
    const response = await api.get('/reports/agenda/export', {
        params: { report_type: reportType.value, format },
        responseType: 'blob',
    });
    const url = window.URL.createObjectURL(new Blob([response.data]));
    const a = document.createElement('a');
    a.href = url;
    a.download = `${reportType.value}-report.${format}`;
    a.click();
    window.URL.revokeObjectURL(url);
};

onMounted(loadPreview);
</script>
