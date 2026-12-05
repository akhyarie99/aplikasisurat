<template>
    <div class="space-y-6">
        <!-- Mobile Quick Menu Grid (matches reference mockup) -->
        <div :class="isMobilePreview ? 'space-y-5' : 'lg:hidden space-y-5'">
            <div class="flex items-center justify-between px-1">
                <h3 class="font-bold text-slate-900 text-sm">Menu Cepat</h3>
                <router-link to="/reports" class="text-xs font-semibold text-sky-600 hover:underline">Lihat Analitik &gt;</router-link>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <router-link
                    v-for="m in quickMenus"
                    :key="m.to"
                    :to="m.to"
                    class="relative bg-white rounded-2xl border border-sky-100/80 p-3.5 flex flex-col items-center gap-2 shadow-sm hover:border-sky-300 transition"
                >
                    <span
                        v-if="m.badge > 0"
                        class="absolute top-2 right-2 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold flex items-center justify-center"
                    >
                        {{ m.badge }}
                    </span>
                    <div :class="['w-11 h-11 rounded-2xl flex items-center justify-center', m.bg]">
                        <component :is="m.icon" class="w-5 h-5" :class="m.fg" />
                    </div>
                    <span class="text-xs font-semibold text-slate-700 text-center leading-tight">{{ m.label }}</span>
                </router-link>
            </div>

            <!-- Compact Digital Correspondence Promo Banner -->
            <div class="rounded-2xl bg-gradient-to-r from-sky-100 via-sky-50 to-cyan-100 border border-sky-200 p-4 flex items-center justify-between gap-3">
                <div>
                    <div class="font-bold text-sm text-sky-950">Pelayanan Surat Lebih Mudah & Digital</div>
                    <div class="text-xs text-sky-700 mt-0.5">Notifikasi instan WhatsApp & Email · SLA terpantau</div>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-white/90 text-sky-600 flex items-center justify-center shrink-0 shadow-sm">
                    <Sparkles class="w-6 h-6" />
                </div>
            </div>

            <!-- Mobile Latest Numbers Strip -->
            <div v-if="latestNumbers" class="bg-white rounded-2xl border border-sky-100 p-3.5 shadow-sm grid grid-cols-2 gap-3 text-xs">
                <router-link to="/outgoing" class="block">
                    <div class="text-[10px] font-semibold uppercase text-slate-400">Keluar Terakhir</div>
                    <div class="font-mono font-bold text-sky-700 truncate mt-0.5">
                        {{ latestNumbers.outgoing?.latest_letter?.number || latestNumbers.outgoing?.last_formatted || '-' }}
                    </div>
                    <div class="text-[10px] text-slate-500 truncate">Next: {{ latestNumbers.outgoing?.next_preview }}</div>
                </router-link>
                <router-link to="/incoming" class="block border-l border-slate-100 pl-3">
                    <div class="text-[10px] font-semibold uppercase text-slate-400">Masuk Terakhir</div>
                    <div class="font-mono font-bold text-emerald-700 truncate mt-0.5">
                        {{ latestNumbers.incoming?.latest_letter?.number || latestNumbers.incoming?.last_formatted || '-' }}
                    </div>
                    <div class="text-[10px] text-slate-500 truncate">Next: {{ latestNumbers.incoming?.next_preview }}</div>
                </router-link>
            </div>

            <!-- Compact Live KPI Strip -->
            <div v-if="stats" class="grid grid-cols-2 gap-3">
                <div class="bg-white rounded-2xl border border-sky-100 p-3.5 shadow-sm">
                    <div class="text-[11px] text-slate-500">Menunggu Pimpinan</div>
                    <div class="text-xl font-bold text-sky-600 mt-0.5">{{ stats.kpis.waiting_leader }}</div>
                </div>
                <div class="bg-white rounded-2xl border border-sky-100 p-3.5 shadow-sm">
                    <div class="text-[11px] text-slate-500">Disposisi Aktif / Overdue</div>
                    <div class="text-xl font-bold text-slate-900 mt-0.5">
                        {{ stats.kpis.active_dispositions }}
                        <span class="text-xs text-rose-600 font-semibold">({{ stats.kpis.total_overdue }} overdue)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Desktop Executive Dashboard -->
        <div :class="isMobilePreview ? 'hidden' : 'hidden lg:block space-y-6'">
            <div v-if="loading" class="text-sm text-slate-500 py-8 text-center">Memuat metrik analitik...</div>

            <template v-else-if="stats">
                <!-- Latest Letter Number Tracker Bar -->
                <div v-if="latestNumbers" class="grid sm:grid-cols-2 gap-4">
                    <div class="bg-white rounded-2xl border border-sky-100 p-4 shadow-sm flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Surat Keluar Terakhir Dibuat</div>
                            <div class="font-mono text-base font-bold text-sky-700 mt-0.5 truncate">
                                {{ latestNumbers.outgoing?.latest_letter?.number || latestNumbers.outgoing?.last_formatted || 'Belum terbit bulan ini' }}
                            </div>
                            <div v-if="latestNumbers.outgoing?.latest_letter" class="text-[11px] text-slate-500 truncate mt-0.5">
                                {{ latestNumbers.outgoing.latest_letter.subject }} · Ke: {{ latestNumbers.outgoing.latest_letter.recipient }}
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-[10px] text-slate-400">Berikutnya</div>
                            <div class="font-mono text-xs font-semibold text-slate-800">{{ latestNumbers.outgoing?.next_preview }}</div>
                            <router-link to="/outgoing" class="text-[11px] text-sky-600 font-semibold hover:underline">Buka →</router-link>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-emerald-100 p-4 shadow-sm flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Agenda Surat Masuk Terakhir</div>
                            <div class="font-mono text-base font-bold text-emerald-700 mt-0.5 truncate">
                                {{ latestNumbers.incoming?.latest_letter?.number || latestNumbers.incoming?.last_formatted || 'Belum terbit bulan ini' }}
                            </div>
                            <div v-if="latestNumbers.incoming?.latest_letter" class="text-[11px] text-slate-500 truncate mt-0.5">
                                {{ latestNumbers.incoming.latest_letter.subject }} · Dari: {{ latestNumbers.incoming.latest_letter.recipient }}
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-[10px] text-slate-400">Berikutnya</div>
                            <div class="font-mono text-xs font-semibold text-slate-800">{{ latestNumbers.incoming?.next_preview }}</div>
                            <router-link to="/incoming" class="text-[11px] text-emerald-600 font-semibold hover:underline">Buka →</router-link>
                        </div>
                    </div>
                </div>

                <!-- KPI Cards -->
                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-white rounded-2xl border border-sky-100 p-4 shadow-sm">
                        <div class="text-xs text-slate-500">Surat Masuk (Bulan Ini)</div>
                        <div class="text-2xl font-bold text-slate-900 mt-1">{{ stats.kpis.incoming_this_month }}</div>
                        <div class="text-[11px] text-slate-400 mt-1">Bulan lalu: {{ stats.kpis.incoming_last_month }}</div>
                    </div>
                    <div class="bg-white rounded-2xl border border-sky-100 p-4 shadow-sm">
                        <div class="text-xs text-slate-500">Menunggu Disposisi Pimpinan</div>
                        <div class="text-2xl font-bold text-sky-600 mt-1">{{ stats.kpis.waiting_leader }}</div>
                        <div class="text-[11px] text-slate-400 mt-1">ATT Meja Pimpinan: {{ stats.kpis.att_leader_hours }} jam kerja</div>
                    </div>
                    <div class="bg-white rounded-2xl border border-sky-100 p-4 shadow-sm">
                        <div class="text-xs text-slate-500">Disposisi Aktif / Jatuh Tempo Hari Ini</div>
                        <div class="text-2xl font-bold text-indigo-600 mt-1">
                            {{ stats.kpis.active_dispositions }}
                            <span class="text-sm font-normal text-slate-400">/ {{ stats.kpis.due_today }} hari ini</span>
                        </div>
                        <div class="text-[11px] text-rose-600 font-semibold mt-1">Overdue: {{ stats.kpis.total_overdue }}</div>
                    </div>
                    <div class="bg-white rounded-2xl border border-sky-100 p-4 shadow-sm">
                        <div class="text-xs text-slate-500">SLA Compliance Rate</div>
                        <div class="text-2xl font-bold text-emerald-600 mt-1">{{ stats.kpis.sla_compliance_rate }}%</div>
                        <div class="text-[11px] text-slate-400 mt-1">ATT Unit: {{ stats.kpis.att_unit_hours }} jam · Keluar: {{ stats.kpis.outgoing_total }}</div>
                    </div>
                </div>

                <!-- Charts -->
                <div class="grid lg:grid-cols-2 gap-6">
                    <div class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm">
                        <h3 class="font-semibold text-slate-900 text-sm mb-3">Tren Kepatuhan SLA (6 Bulan Terakhir)</h3>
                        <div class="h-64">
                            <Bar :data="slaChartData" :options="chartOptions" />
                        </div>
                    </div>
                    <div class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm">
                        <h3 class="font-semibold text-slate-900 text-sm mb-3">Beban Kerja & Bottleneck per Unit</h3>
                        <div class="h-64">
                            <Bar :data="workloadChartData" :options="chartOptions" />
                        </div>
                    </div>
                </div>

                <!-- Multi-Horizon Letter Traffic (Harian / Mingguan / Bulanan / Tahunan) -->
                <div v-if="traffic" class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-slate-900 text-sm">Analitik Lalu-Lintas Surat Masuk &amp; Keluar</h3>
                            <p class="text-xs text-slate-500">Pantau volume surat harian, mingguan, bulanan, hingga tahunan.</p>
                        </div>
                        <div class="flex flex-wrap gap-1.5 bg-sky-50/70 p-1 rounded-xl border border-sky-100">
                            <button
                                v-for="p in trafficPeriods"
                                :key="p.id"
                                @click="changeTrafficPeriod(p.id)"
                                :class="[
                                    'px-3 py-1 rounded-lg text-xs font-semibold transition',
                                    trafficFilters.period === p.id
                                        ? 'bg-sky-500 text-white shadow-sm'
                                        : 'text-slate-600 hover:text-slate-900',
                                ]"
                            >
                                {{ p.label }}
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <button
                            v-for="snap in [
                                { key: 'today', label: 'Hari Ini', period: 'daily', scope: 'today' },
                                { key: 'this_week', label: 'Minggu Ini', period: 'weekly', scope: 'week' },
                                { key: 'this_month', label: 'Bulan Ini', period: 'monthly', scope: 'month' },
                                { key: 'this_year', label: 'Tahun Ini', period: 'yearly', scope: 'year' },
                            ]"
                            :key="snap.key"
                            type="button"
                            @click="selectTrafficView(snap.period, snap.scope)"
                            :class="[
                                'rounded-xl border p-3 text-xs text-left transition cursor-pointer',
                                trafficFilters.destination_scope === snap.scope
                                    ? 'border-sky-400 bg-sky-50 ring-2 ring-sky-200'
                                    : 'border-sky-100 bg-sky-50/40 hover:border-sky-300',
                            ]"
                        >
                            <div class="font-semibold text-slate-600">{{ snap.label }}</div>
                            <div class="mt-1.5 flex items-center justify-between">
                                <span class="text-sky-700 font-bold">{{ traffic.snapshots[snap.key].incoming }} Masuk</span>
                                <span class="text-emerald-700 font-bold">{{ traffic.snapshots[snap.key].outgoing }} Keluar</span>
                            </div>
                        </button>
                    </div>

                    <div class="h-64">
                        <Bar :data="trafficChartData" :options="chartOptions" />
                    </div>
                </div>

                <!-- Outgoing Destinations Breakdown ("Keluar ke Mana Saja") -->
                <div v-if="traffic" class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-slate-900 text-sm">Rekap Tujuan Surat Keluar (Keluar ke Mana Saja)</h3>
                            <p class="text-xs text-slate-500">Daftar instansi/penerima surat keluar beserta nomor surat dan perihal terakhir.</p>
                        </div>
                        <div class="flex flex-wrap gap-2 items-center">
                            <input
                                v-model="trafficFilters.destination_search"
                                @input="trafficFilters.page = 1; loadTraffic()"
                                type="text"
                                placeholder="Cari instansi, nomor, perihal..."
                                class="px-3 py-1.5 border border-sky-200 rounded-xl text-xs bg-white"
                            />
                            <select
                                v-model="trafficFilters.destination_scope"
                                @change="trafficFilters.page = 1; loadTraffic()"
                                class="px-3 py-1.5 border border-sky-200 rounded-xl text-xs bg-white text-slate-700"
                            >
                                <option value="all">Semua Waktu</option>
                                <option value="today">Hari Ini</option>
                                <option value="week">Minggu Ini</option>
                                <option value="month">Bulan Ini</option>
                                <option value="year">Tahun Ini</option>
                            </select>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="uppercase text-slate-500 bg-sky-50/70 border-y border-sky-100">
                                <tr>
                                    <th class="py-2.5 px-3">Tujuan / Instansi Penerima</th>
                                    <th class="py-2.5 px-3 text-center">Total Surat Keluar</th>
                                    <th class="py-2.5 px-3 text-center">Approved / Terkirim</th>
                                    <th class="py-2.5 px-3">No. Surat Terakhir</th>
                                    <th class="py-2.5 px-3">Perihal Terakhir</th>
                                    <th class="py-2.5 px-3">Tanggal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-if="!traffic.outgoing_destinations.data.length">
                                    <td colspan="6" class="py-6 text-center text-slate-400">Belum ada surat keluar pada rentang ini.</td>
                                </tr>
                                <tr v-for="dest in traffic.outgoing_destinations.data" :key="dest.destination_key" class="hover:bg-sky-50/30">
                                    <td class="py-2.5 px-3 font-medium text-slate-900">
                                        <div>{{ dest.destination_name }}</div>
                                        <div v-if="dest.contact_person" class="text-[11px] text-slate-400">UP: {{ dest.contact_person }}</div>
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-bold text-sky-700">{{ dest.total_letters }}</td>
                                    <td class="py-2.5 px-3 text-center font-semibold text-emerald-700">{{ dest.approved_or_sent }}</td>
                                    <td class="py-2.5 px-3 font-mono font-semibold text-slate-800">{{ dest.latest_letter_number }}</td>
                                    <td class="py-2.5 px-3 max-w-xs truncate text-slate-700">{{ dest.latest_subject }}</td>
                                    <td class="py-2.5 px-3 whitespace-nowrap text-slate-500">{{ formatDate(dest.latest_date) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <PaginationBar
                        :meta="traffic.outgoing_destinations"
                        :per-page-options="[5, 10, 20, 50]"
                        @update:page="(p) => { trafficFilters.page = p; loadTraffic(); }"
                        @update:per-page="(pp) => { trafficFilters.per_page = pp; trafficFilters.page = 1; loadTraffic(); }"
                    />
                </div>

                <!-- Priority & Notification Delivery -->
                <div class="grid lg:grid-cols-2 gap-6">
                    <div class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm">
                        <h3 class="font-semibold text-slate-900 text-sm mb-3">Distribusi Sifat Surat</h3>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                            <div v-for="(val, key) in stats.priority_distribution" :key="key" class="p-3 rounded-xl bg-sky-50/50 border border-sky-100">
                                <div class="text-xs uppercase font-semibold text-slate-500">{{ key }}</div>
                                <div class="text-xl font-bold text-slate-900 mt-1">{{ val }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm">
                        <h3 class="font-semibold text-slate-900 text-sm mb-3">Log Pengiriman Notifikasi (Dual-Channel)</h3>
                        <div class="grid grid-cols-2 gap-3 text-xs">
                            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                                <div class="font-semibold text-emerald-800">WhatsApp CRM</div>
                                <div class="mt-1">Terkirim: <strong>{{ stats.notification_stats.wa_sent }}</strong> · Gagal (DLQ): <strong class="text-rose-600">{{ stats.notification_stats.wa_failed }}</strong></div>
                            </div>
                            <div class="p-3 rounded-xl bg-sky-50 border border-sky-200">
                                <div class="font-semibold text-sky-800">Email (SMTP/Fallback)</div>
                                <div class="mt-1">Terkirim: <strong>{{ stats.notification_stats.email_sent }}</strong> · Gagal: <strong class="text-rose-600">{{ stats.notification_stats.email_failed }}</strong></div>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Bar } from 'vue-chartjs';
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale } from 'chart.js';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useBrandingStore } from '@/stores/branding';
import PaginationBar from '@/components/PaginationBar.vue';
import { Mail, Send, Archive, GitBranch, Radar, Settings, Sparkles } from 'lucide-vue-next';

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale);

const auth = useAuthStore();
const branding = useBrandingStore();
const isMobilePreview = computed(() => branding.uiMode === 'mobile');

const stats = ref(null);
const traffic = ref(null);
const latestNumbers = ref(null);
const loading = ref(true);

const trafficPeriods = [
    { id: 'daily', label: 'Harian (14 Hari)' },
    { id: 'weekly', label: 'Mingguan (12 Mgg)' },
    { id: 'monthly', label: 'Bulanan (12 Bln)' },
    { id: 'yearly', label: 'Tahunan (5 Thn)' },
];

const trafficFilters = reactive({
    period: 'monthly',
    destination_scope: 'all',
    destination_search: '',
    page: 1,
    per_page: 5,
});

const trafficChartData = computed(() => {
    const rows = traffic.value?.series || [];
    return {
        labels: rows.map((r) => r.label),
        datasets: [
            { label: 'Surat Masuk', backgroundColor: '#0ea5e9', data: rows.map((r) => r.incoming) },
            { label: 'Surat Keluar', backgroundColor: '#10b981', data: rows.map((r) => r.outgoing) },
        ],
    };
});

const formatDate = (val) => (val ? new Date(val).toLocaleDateString('id-ID') : '-');

const loadTraffic = async () => {
    try {
        const { data } = await api.get('/analytics/traffic', { params: trafficFilters });
        traffic.value = data.data;
    } catch {
        // non-analytics roles skip
    }
};

const periodScopeMap = {
    daily: 'today',
    weekly: 'week',
    monthly: 'month',
    yearly: 'year',
};

const changeTrafficPeriod = (periodId) => {
    trafficFilters.period = periodId;
    trafficFilters.destination_scope = periodScopeMap[periodId] || 'all';
    trafficFilters.page = 1;
    loadTraffic();
};

const selectTrafficView = (periodId, scopeId) => {
    trafficFilters.period = periodId;
    trafficFilters.destination_scope = scopeId;
    trafficFilters.page = 1;
    loadTraffic();
};

const quickMenus = computed(() => [
    { to: '/incoming', label: 'Surat Masuk', icon: Mail, bg: 'bg-sky-100', fg: 'text-sky-600', badge: branding.counts.unread_incoming || 0 },
    { to: '/outgoing', label: 'Surat Keluar', icon: Send, bg: 'bg-cyan-100', fg: 'text-cyan-600', badge: 0 },
    { to: '/archive', label: 'Arsip Surat', icon: Archive, bg: 'bg-amber-100', fg: 'text-amber-600', badge: 0 },
    { to: '/dispositions', label: 'Disposisi', icon: GitBranch, bg: 'bg-emerald-100', fg: 'text-emerald-600', badge: branding.counts.pending_dispositions || 0 },
    { to: '/tracking', label: 'Tracking', icon: Radar, bg: 'bg-indigo-100', fg: 'text-indigo-600', badge: 0 },
    {
        to: ['super_admin', 'pimpinan'].includes(auth.role) ? '/admin' : '/contacts',
        label: ['super_admin', 'pimpinan'].includes(auth.role) ? 'Pengaturan' : 'Kontak',
        icon: Settings,
        bg: 'bg-slate-100',
        fg: 'text-slate-600',
        badge: 0,
    },
]);

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { position: 'bottom' } },
};

const slaChartData = computed(() => {
    const trend = stats.value?.sla_trend || [];
    return {
        labels: trend.map((t) => t.month),
        datasets: [
            { label: 'Tepat Waktu', backgroundColor: '#0ea5e9', data: trend.map((t) => t.on_time) },
            { label: 'Terlambat', backgroundColor: '#f43f5e', data: trend.map((t) => t.late) },
        ],
    };
});

const workloadChartData = computed(() => {
    const list = stats.value?.unit_workload || [];
    return {
        labels: list.map((u) => u.unit),
        datasets: [
            { label: 'Disposisi Aktif', backgroundColor: '#38bdf8', data: list.map((u) => u.active) },
            { label: 'Overdue', backgroundColor: '#e11d48', data: list.map((u) => u.overdue) },
        ],
    };
});

onMounted(async () => {
    try {
        const [dashRes, seqRes] = await Promise.all([
            api.get('/analytics/dashboard'),
            api.get('/agenda-numbers/status').catch(() => ({ data: { data: null } })),
            loadTraffic(),
        ]);
        stats.value = dashRes.data.data;
        latestNumbers.value = seqRes.data?.data || null;
    } finally {
        loading.value = false;
    }
});
</script>
