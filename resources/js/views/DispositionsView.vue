<template>
    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Disposisi & Pelacakan Follow-Up</h3>
                    <p class="text-xs text-slate-500">Terima disposisi, delegasikan berjenjang, perbarui progres, dan jadwalkan follow-up berikutnya.</p>
                </div>
                <select v-model="statusFilter" @change="resetPageAndLoad" class="px-3 py-2 border border-slate-300 rounded-lg text-sm">
                    <option value="">Semua Status</option>
                    <option value="pending">Pending</option>
                    <option value="acknowledged">Diterima</option>
                    <option value="in_progress">Dalam Progres</option>
                    <option value="waiting_verification">Menunggu Verifikasi</option>
                    <option value="completed">Selesai</option>
                </select>
            </div>

            <div v-if="!dispositions.length" class="text-center py-10 text-sm text-slate-400">
                Belum ada disposisi untuk ditampilkan.
            </div>

            <div v-else class="space-y-4">
                <div v-for="d in dispositions" :key="d.id" class="border border-slate-200 rounded-xl p-4 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-indigo-700">{{ d.correspondence?.agenda_number }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700">{{ d.instruction_type }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold uppercase bg-slate-100 text-slate-700">{{ d.status }}</span>
                                <span v-if="d.escalation_level > 0" class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700">
                                    Eskalasi Lv.{{ d.escalation_level }}
                                </span>
                            </div>
                            <h4 class="font-semibold text-slate-900 mt-1">{{ d.correspondence?.subject }}</h4>
                            <p class="text-xs text-slate-500">
                                Dari: {{ d.from_user?.name }} → Kepada: {{ d.to_unit?.name || '' }} {{ d.to_user ? `(${d.to_user.name})` : '' }}
                                · Tenggat: <strong>{{ formatDate(d.due_at) }}</strong>
                            </p>
                            <p v-if="d.notes" class="text-xs text-slate-700 mt-1 bg-slate-50 p-2 rounded">{{ d.notes }}</p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="d.correspondence?.file_path"
                                @click="openPdf(d.correspondence_id)"
                                class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-medium"
                            >
                                📄 PDF
                            </button>
                            <button
                                v-if="d.status === 'pending'"
                                @click="acknowledge(d.id)"
                                class="px-3 py-1.5 bg-emerald-600 text-white rounded-lg text-xs font-semibold"
                            >
                                ✅ Terima Disposisi
                            </button>
                            <button
                                v-if="d.status !== 'completed'"
                                @click="openFollowUp(d)"
                                class="px-3 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-semibold"
                            >
                                + Update Progres
                            </button>
                            <button
                                v-if="d.status !== 'completed'"
                                @click="openDelegate(d)"
                                class="px-3 py-1.5 bg-amber-50 text-amber-800 border border-amber-200 rounded-lg text-xs font-semibold"
                            >
                                ↳ Delegasi Berjenjang
                            </button>
                            <router-link
                                :to="`/outgoing?reply_to=${d.correspondence_id}`"
                                class="px-3 py-1.5 bg-slate-800 text-white rounded-lg text-xs font-semibold"
                            >
                                ✉ Buat Surat Balasan
                            </router-link>
                            <button
                                v-if="d.status === 'waiting_verification' && canVerify"
                                @click="verify(d.id)"
                                class="px-3 py-1.5 bg-emerald-700 text-white rounded-lg text-xs font-semibold"
                            >
                                ✓ Verifikasi Selesai
                            </button>
                        </div>
                    </div>

                    <!-- Follow-Up Timeline -->
                    <div v-if="d.follow_ups?.length" class="pt-3 border-t border-slate-100 space-y-2">
                        <div class="text-xs font-semibold text-slate-600">Riwayat Follow-Up:</div>
                        <div v-for="f in d.follow_ups" :key="f.id" class="text-xs flex flex-wrap items-center justify-between gap-2 bg-slate-50 px-3 py-2 rounded-lg">
                            <div>
                                <span class="font-semibold text-indigo-700 mr-2">{{ f.progress_percent }}%</span>
                                <span class="text-slate-800">{{ f.action_note }}</span>
                                <span class="ml-2 px-1.5 py-0.5 rounded bg-white border text-[10px] text-slate-500 uppercase">{{ f.source }}</span>
                            </div>
                            <div class="text-slate-400">
                                {{ formatDate(f.created_at) }}
                                <span v-if="f.next_followup_at" class="ml-2 text-amber-700 font-medium">
                                    (Next: {{ formatDate(f.next_followup_at) }})
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <PaginationBar
                :meta="paginationMeta"
                :per-page-options="[10, 15, 25, 50]"
                @update:page="onPageChange"
                @update:per-page="onPerPageChange"
            />
        </div>

        <!-- Follow-Up Modal -->
        <div v-if="followUpTarget" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
                <h4 class="font-semibold text-slate-900">Catat Progres Follow-Up</h4>
                <div class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Progres: <strong>{{ followForm.progress_percent }}%</strong></label>
                        <input type="range" min="0" max="100" step="5" v-model.number="followForm.progress_percent" class="w-full" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Catatan Tindak Lanjut *</label>
                        <textarea v-model="followForm.action_note" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="Contoh: Rapat koordinasi selesai, menunggu tanda tangan..."></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Jadwal Follow-Up Berikutnya (Opsional)</label>
                        <input v-model="followForm.next_followup_at" type="datetime-local" class="w-full px-3 py-2 border rounded-lg" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Bukti Lampiran (PDF/Foto)</label>
                        <input type="file" @change="(e) => followForm.attachment = e.target.files[0]" class="text-xs" />
                    </div>
                    <label v-if="followForm.progress_percent === 100" class="flex items-center gap-2 text-xs text-slate-700">
                        <input type="checkbox" v-model="followForm.needs_verification" class="rounded" />
                        <span>Ajukan untuk verifikasi Pimpinan / TU terlebih dahulu</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2">
                    <button @click="followUpTarget = null" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button @click="submitFollowUp" class="px-4 py-2 text-xs font-semibold bg-indigo-600 text-white rounded-lg">Simpan Progres</button>
                </div>
            </div>
        </div>

        <DispositionFormModal
            v-if="delegateTarget"
            :correspondence-id="delegateTarget.correspondence_id"
            :parent-disposition-id="delegateTarget.id"
            @close="delegateTarget = null"
            @created="onDelegated"
        />
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import DispositionFormModal from '@/components/DispositionFormModal.vue';
import PaginationBar from '@/components/PaginationBar.vue';

const auth = useAuthStore();
const canVerify = computed(() => ['super_admin', 'pimpinan', 'tu'].includes(auth.role));

const dispositions = ref([]);
const paginationMeta = ref(null);
const statusFilter = ref('');
const page = ref(1);
const perPage = ref(10);
const followUpTarget = ref(null);
const delegateTarget = ref(null);

const followForm = reactive({
    action_note: '',
    progress_percent: 50,
    next_followup_at: '',
    needs_verification: false,
    attachment: null,
});

const formatDate = (val) => (val ? new Date(val).toLocaleString('id-ID') : '-');

const loadDispositions = async () => {
    const { data } = await api.get('/dispositions', {
        params: { status: statusFilter.value, page: page.value, per_page: perPage.value },
    });
    dispositions.value = data.data;
    paginationMeta.value = data;
};

const resetPageAndLoad = () => {
    page.value = 1;
    loadDispositions();
};

const onPageChange = (nextPage) => {
    page.value = nextPage;
    loadDispositions();
};

const onPerPageChange = (nextPerPage) => {
    perPage.value = nextPerPage;
    page.value = 1;
    loadDispositions();
};

const acknowledge = async (id) => {
    await api.patch(`/dispositions/${id}/acknowledge`);
    await loadDispositions();
};

const verify = async (id) => {
    await api.post(`/dispositions/${id}/verify`);
    await loadDispositions();
};

const openPdf = async (correspondenceId) => {
    try {
        const { data } = await api.get(`/incoming/${correspondenceId}/signed-url`);
        window.open(data.url, '_blank');
    } catch (e) {
        alert(e.response?.data?.message || 'Tidak dapat membuka lampiran.');
    }
};

const openFollowUp = (d) => {
    followUpTarget.value = d;
    followForm.action_note = '';
    followForm.progress_percent = 50;
    followForm.next_followup_at = '';
    followForm.needs_verification = false;
    followForm.attachment = null;
};

const submitFollowUp = async () => {
    const fd = new FormData();
    fd.append('action_note', followForm.action_note);
    fd.append('progress_percent', followForm.progress_percent);
    if (followForm.next_followup_at) fd.append('next_followup_at', followForm.next_followup_at);
    fd.append('needs_verification', followForm.needs_verification ? '1' : '0');
    if (followForm.attachment) fd.append('attachment', followForm.attachment);

    await api.post(`/dispositions/${followUpTarget.value.id}/follow-ups`, fd);
    followUpTarget.value = null;
    await loadDispositions();
};

const openDelegate = (d) => {
    delegateTarget.value = d;
};

const onDelegated = async () => {
    delegateTarget.value = null;
    await loadDispositions();
};

onMounted(loadDispositions);
</script>
