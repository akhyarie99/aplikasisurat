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
import { computed, onMounted, ref } from 'vue';
import { Bar } from 'vue-chartjs';
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale } from 'chart.js';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useBrandingStore } from '@/stores/branding';
import { Mail, Send, Archive, GitBranch, Radar, Settings, Sparkles } from 'lucide-vue-next';

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale);

const auth = useAuthStore();
const branding = useBrandingStore();
const isMobilePreview = computed(() => branding.uiMode === 'mobile');

const stats = ref(null);
const loading = ref(true);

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
        const { data } = await api.get('/analytics/dashboard');
        stats.value = data.data;
    } finally {
        loading.value = false;
    }
});
</script>
