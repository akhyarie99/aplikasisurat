<template>
    <div class="space-y-6">
        <div class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm space-y-5">
            <!-- Header & Exports -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Laporan Standar &amp; Ekspor</h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Buku Agenda, Kinerja SLA, Aging Report, dan Audit Trail Dokumen Rahasia dengan filter &amp; pagination real-time.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        @click="download('pdf')"
                        class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold shadow-sm transition"
                    >
                        Ekspor PDF
                    </button>
                    <button
                        @click="download('xlsx')"
                        class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-semibold shadow-sm transition"
                    >
                        Ekspor Excel (.xlsx)
                    </button>
                    <button
                        @click="download('csv')"
                        class="px-3.5 py-2 bg-slate-700 hover:bg-slate-800 text-white rounded-xl text-xs font-semibold shadow-sm transition"
                    >
                        Ekspor CSV
                    </button>
                </div>
            </div>

            <!-- Report Tabs -->
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="rt in reportTypes"
                    :key="rt.id"
                    @click="selectReport(rt.id)"
                    :class="[
                        'px-3.5 py-2 rounded-xl text-xs font-semibold border transition',
                        reportType === rt.id
                            ? 'bg-sky-500 text-white border-sky-500 shadow-sm'
                            : 'bg-sky-50/50 text-slate-700 border-sky-100 hover:bg-sky-50',
                    ]"
                >
                    {{ rt.label }}
                </button>
            </div>

            <!-- Dynamic Filter Toolbar -->
            <div class="p-3.5 rounded-2xl bg-sky-50/60 border border-sky-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-end">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Pencarian</label>
                    <input
                        v-model="filters.search"
                        @input="onSearchInput"
                        type="text"
                        :placeholder="searchPlaceholder"
                        class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-400"
                    />
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Dari Tanggal</label>
                    <input
                        v-model="filters.date_from"
                        @change="applyFilters"
                        type="date"
                        class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-400"
                    />
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
                    <input
                        v-model="filters.date_to"
                        @change="applyFilters"
                        type="date"
                        class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-400"
                    />
                </div>

                <div v-if="reportType === 'agenda'">
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jenis Surat</label>
                    <select
                        v-model="filters.type"
                        @change="applyFilters"
                        class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-400"
                    >
                        <option value="">Semua Jenis</option>
                        <option value="incoming">Surat Masuk</option>
                        <option value="outgoing">Surat Keluar</option>
                    </select>
                </div>

                <div v-if="reportType === 'agenda' || reportType === 'aging'">
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Sifat / Prioritas</label>
                    <select
                        v-model="filters.priority"
                        @change="applyFilters"
                        class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-400"
                    >
                        <option value="">Semua Sifat</option>
                        <option value="biasa">Biasa</option>
                        <option value="penting">Penting</option>
                        <option value="segera">Segera</option>
                        <option value="rahasia">Rahasia</option>
                    </select>
                </div>

                <div v-if="reportType === 'agenda' || reportType === 'aging'" class="sm:col-span-2 lg:col-span-3">
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Status Surat</label>
                    <select
                        v-model="filters.status"
                        @change="applyFilters"
                        class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-400"
                    >
                        <option value="">Semua Status</option>
                        <option value="draft">Draft</option>
                        <option value="submitted_to_leader">Diajukan ke Pimpinan</option>
                        <option value="read_by_leader">Dibaca Pimpinan</option>
                        <option value="disposed">Didisposisikan</option>
                        <option value="in_progress">Dalam Tindak Lanjut</option>
                        <option value="waiting_verification">Menunggu Verifikasi</option>
                        <option value="completed">Selesai</option>
                        <option value="review_atasan">Review Atasan</option>
                        <option value="paraf_tu">Paraf TU</option>
                        <option value="sign_pimpinan">TTD Pimpinan</option>
                        <option value="approved">Approved</option>
                        <option value="sent">Terkirim</option>
                        <option value="archived">Diarsipkan</option>
                    </select>
                </div>

                <div class="flex items-center gap-2 lg:justify-end" :class="reportType === 'agenda' || reportType === 'aging' ? 'lg:col-span-3' : 'lg:col-span-2'">
                    <button
                        v-if="hasActiveFilter"
                        type="button"
                        @click="resetFilters"
                        class="px-3.5 py-2 bg-white hover:bg-rose-50 border border-rose-200 text-rose-600 rounded-xl text-xs font-semibold transition"
                    >
                        Reset Filter
                    </button>
                    <span v-if="loading" class="text-xs text-sky-600 font-medium">Memuat...</span>
                </div>
            </div>

            <!-- Table -->
            <div v-if="preview" class="overflow-x-auto rounded-xl border border-sky-100">
                <table class="w-full text-xs text-left">
                    <thead class="uppercase text-sky-900 bg-sky-50/90 border-b border-sky-100">
                        <tr>
                            <th v-for="h in preview.headers" :key="h" class="py-3 px-3.5 font-semibold whitespace-nowrap">{{ h }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <tr v-for="(row, i) in preview.rows" :key="i" class="hover:bg-sky-50/40 transition">
                            <td v-for="(cell, j) in row" :key="j" class="py-2.5 px-3.5 align-top">
                                <span
                                    v-if="badgeClass(preview.headers[j], cell)"
                                    :class="badgeClass(preview.headers[j], cell)"
                                    class="inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap"
                                >
                                    {{ formatCell(preview.headers[j], cell) }}
                                </span>
                                <span v-else class="text-slate-700">{{ cell }}</span>
                            </td>
                        </tr>
                        <tr v-if="!preview.rows.length">
                            <td :colspan="preview.headers.length" class="py-10 text-center text-slate-400">
                                Tidak ada data laporan yang cocok dengan filter saat ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="preview?.meta"
                :per-page-options="[10, 15, 25, 50]"
                @update:page="onPageChange"
                @update:per-page="onPerPageChange"
            />
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import PaginationBar from '@/components/PaginationBar.vue';

const reportType = ref('agenda');
const preview = ref(null);
const loading = ref(false);
const filters = reactive({
    search: '',
    date_from: '',
    date_to: '',
    type: '',
    priority: '',
    status: '',
    page: 1,
    per_page: 10,
});

let searchTimer = null;

const reportTypes = [
    { id: 'agenda', label: '1. Buku Agenda Masuk & Keluar' },
    { id: 'sla', label: '2. Laporan Kinerja SLA & Disposisi' },
    { id: 'aging', label: '3. Aging Report (Follow-Up Terbuka)' },
    { id: 'audit', label: '4. Audit Trail Dokumen Rahasia' },
];

const searchPlaceholder = computed(() => {
    if (reportType.value === 'sla') return 'Cari kode atau nama unit...';
    if (reportType.value === 'audit') return 'Cari pengguna, aksi, atau IP...';
    return 'Cari no. agenda, no. surat, perihal, instansi...';
});

const hasActiveFilter = computed(() =>
    Boolean(filters.search || filters.date_from || filters.date_to || filters.type || filters.priority || filters.status)
);

const buildParams = (format) => {
    const params = { report_type: reportType.value, format };
    if (filters.search) params.search = filters.search;
    if (filters.date_from) params.date_from = filters.date_from;
    if (filters.date_to) params.date_to = filters.date_to;
    if (filters.type && reportType.value === 'agenda') params.type = filters.type;
    if (filters.priority && (reportType.value === 'agenda' || reportType.value === 'aging')) params.priority = filters.priority;
    if (filters.status && (reportType.value === 'agenda' || reportType.value === 'aging')) params.status = filters.status;
    if (format === 'json') {
        params.page = filters.page;
        params.per_page = filters.per_page;
    }
    return params;
};

const loadPreview = async () => {
    loading.value = true;
    try {
        const { data } = await api.get('/reports/agenda/export', { params: buildParams('json') });
        preview.value = data;
    } finally {
        loading.value = false;
    }
};

const applyFilters = async () => {
    filters.page = 1;
    await loadPreview();
};

const onSearchInput = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
};

const resetFilters = async () => {
    Object.assign(filters, { search: '', date_from: '', date_to: '', type: '', priority: '', status: '', page: 1 });
    await loadPreview();
};

const selectReport = async (id) => {
    reportType.value = id;
    filters.page = 1;
    await loadPreview();
};

const onPageChange = async (page) => {
    filters.page = page;
    await loadPreview();
};

const onPerPageChange = async (perPage) => {
    filters.per_page = perPage;
    filters.page = 1;
    await loadPreview();
};

const download = async (format) => {
    const response = await api.get('/reports/agenda/export', {
        params: buildParams(format),
        responseType: 'blob',
    });
    const url = window.URL.createObjectURL(new Blob([response.data]));
    const a = document.createElement('a');
    a.href = url;
    a.download = `${reportType.value}-report.${format}`;
    a.click();
    window.URL.revokeObjectURL(url);
};

const badgeClass = (header, val) => {
    const h = String(header || '').toLowerCase();
    const v = String(val || '').toLowerCase();
    if (h === 'jenis') {
        return v === 'masuk' ? 'bg-sky-100 text-sky-700' : 'bg-emerald-100 text-emerald-700';
    }
    if (h === 'sifat') {
        return {
            segera: 'bg-rose-100 text-rose-700',
            penting: 'bg-amber-100 text-amber-800',
            rahasia: 'bg-purple-100 text-purple-800',
            biasa: 'bg-slate-100 text-slate-700',
        }[v] || 'bg-slate-100 text-slate-700';
    }
    if (h === 'status') {
        if (['completed', 'approved', 'sent', 'archived'].includes(v)) return 'bg-emerald-50 text-emerald-700';
        if (['disposed', 'in_progress', 'paraf_tu', 'sign_pimpinan'].includes(v)) return 'bg-sky-50 text-sky-700';
        if (['waiting_verification', 'submitted_to_leader', 'review_atasan'].includes(v)) return 'bg-amber-50 text-amber-700';
        if (v === 'rejected') return 'bg-rose-50 text-rose-700';
        return 'bg-slate-100 text-slate-700';
    }
    return null;
};

const formatCell = (header, val) => {
    if (String(header || '').toLowerCase() === 'status') {
        return String(val || '').replaceAll('_', ' ');
    }
    return val;
};

onMounted(loadPreview);
</script>
