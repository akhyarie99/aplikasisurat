<template>
    <div class="space-y-4">
        <div class="bg-white rounded-2xl border border-sky-100 p-4 sm:p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Tracking Surat Unit (Ala Cek Resi)</h3>
                    <p class="text-xs text-slate-500">
                        Lacak progres surat secara real-time. Surat berstatus Rahasia baru tampil setelah disposisi turun.
                    </p>
                </div>
                <input
                    v-model="search"
                    @input="loadWatched"
                    type="text"
                    placeholder="Cari nomor agenda / perihal..."
                    class="px-3 py-2 border border-sky-200 rounded-xl text-sm w-full sm:w-64 outline-none focus:ring-2 focus:ring-sky-400"
                />
            </div>

            <div v-if="!items.length" class="text-center py-10 text-sm text-slate-400">
                Belum ada surat yang dipantau untuk unit Anda.
            </div>

            <div v-else class="space-y-3">
                <div
                    v-for="item in items"
                    :key="item.id"
                    class="border border-sky-100 rounded-2xl p-4 bg-white shadow-sm hover:border-sky-300 transition"
                >
                    <div class="flex items-start gap-3">
                        <div class="w-11 h-11 rounded-full bg-sky-100 text-sky-600 flex items-center justify-center shrink-0">
                            <Send class="w-5 h-5" />
                        </div>
                        <div class="flex-1 min-w-0">
                            <h4 class="font-semibold text-slate-900 text-sm">{{ item.subject }}</h4>
                            <div class="text-xs text-slate-500 mt-0.5">
                                No. Agenda: <span class="font-mono font-semibold text-sky-700">{{ item.agenda_number }}</span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-700">
                                    {{ item.status }}
                                </span>
                                <button
                                    @click="toggleTimeline(item.id)"
                                    class="ml-auto px-3 py-1 bg-sky-500 text-white rounded-xl text-xs font-semibold hover:bg-sky-600"
                                >
                                    {{ expanded[item.id] ? 'Tutup Resi' : 'Lacak Progress' }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="expanded[item.id]" class="mt-4 pt-4 border-t border-sky-100 space-y-4">
                        <TrackingTimeline :steps="expanded[item.id]" />
                        <div v-if="item.sla_due_at" class="p-3 rounded-xl bg-sky-50 border border-sky-100 text-xs flex items-center gap-2 text-sky-900">
                            <Clock class="w-4 h-4 text-sky-600 shrink-0" />
                            <span>Estimasi / Batas SLA: <strong>{{ formatDate(item.sla_due_at) }}</strong></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import TrackingTimeline from '@/components/TrackingTimeline.vue';
import { Send, Clock } from 'lucide-vue-next';

const items = ref([]);
const search = ref('');
const expanded = reactive({});

const formatDate = (val) => (val ? new Date(val).toLocaleString('id-ID') : '-');

const loadWatched = async () => {
    const { data } = await api.get('/incoming', { params: { mode: 'watching', search: search.value } });
    items.value = data.data;
};

const toggleTimeline = async (id) => {
    if (expanded[id]) {
        delete expanded[id];
        return;
    }
    const { data } = await api.get(`/incoming/${id}/timeline`);
    expanded[id] = data.steps;
};

onMounted(loadWatched);
</script>
