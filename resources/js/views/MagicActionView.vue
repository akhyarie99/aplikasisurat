<template>
    <div class="min-h-screen bg-slate-100 py-8 px-4">
        <div class="max-w-2xl mx-auto bg-white rounded-2xl shadow-lg border border-slate-200 p-6 space-y-5">
            <div v-if="loading" class="text-center py-10 text-sm text-slate-500">Memverifikasi Magic Link...</div>
            <div v-else-if="error" class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                {{ error }}
            </div>
            <template v-else-if="letter">
                <div class="flex items-start justify-between gap-3 border-b pb-4">
                    <div>
                        <span class="font-mono text-xs font-bold text-indigo-700">{{ letter.agenda_number || 'SURAT KELUAR' }}</span>
                        <h1 class="text-lg font-bold text-slate-900 mt-0.5">{{ letter.subject }}</h1>
                        <p class="text-xs text-slate-500">Masuk sebagai: <strong>{{ user?.name }}</strong></p>
                    </div>
                    <button
                        v-if="letter.file_path"
                        @click="openPdf"
                        class="px-3.5 py-2 bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-lg text-xs font-semibold shrink-0"
                    >
                        📄 Lihat PDF
                    </button>
                </div>

                <div class="text-sm text-slate-700 bg-slate-50 p-3.5 rounded-xl">
                    {{ letter.summary || 'Tidak ada ringkasan tambahan.' }}
                </div>

                <!-- Disposition Purpose -->
                <div v-if="purpose === 'disposition'" class="space-y-3">
                    <h2 class="font-semibold text-slate-900 text-sm">Disposisi Cepat Pimpinan</h2>
                    <div class="flex flex-wrap gap-2 p-2.5 border rounded-lg">
                        <label v-for="u in units" :key="u.id" class="inline-flex items-center gap-1.5 text-xs">
                            <input type="checkbox" :value="u.id" v-model="selectedUnits" class="rounded" />
                            <span>{{ u.code }} — {{ u.name }}</span>
                        </label>
                    </div>
                    <select v-model="disp.instruction_type" class="w-full px-3 py-2 border rounded-lg text-sm">
                        <option value="Tindak Lanjuti">Tindak Lanjuti</option>
                        <option value="Telaah & Laporkan">Telaah & Laporkan</option>
                        <option value="Hadiri/Wakili">Hadiri/Wakili</option>
                        <option value="Koordinasikan">Koordinasikan</option>
                        <option value="Arsipkan">Arsipkan</option>
                    </select>
                    <input v-model="disp.due_at" type="datetime-local" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <textarea v-model="disp.notes" rows="2" placeholder="Catatan instruksi..." class="w-full px-3 py-2 border rounded-lg text-sm"></textarea>
                    <button
                        @click="submitDisposition"
                        :disabled="submitting"
                        class="w-full py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold"
                    >
                        {{ submitting ? 'Mengirim...' : 'Kirim Disposisi Sekarang' }}
                    </button>
                </div>

                <!-- Outgoing Approval Purpose -->
                <div v-else-if="purpose === 'approval'" class="space-y-3">
                    <h2 class="font-semibold text-slate-900 text-sm">Persetujuan / Paraf Surat Keluar</h2>
                    <textarea v-model="approvalNotes" rows="2" placeholder="Catatan persetujuan / alasan revisi..." class="w-full px-3 py-2 border rounded-lg text-sm"></textarea>
                    <div class="flex gap-2">
                        <button @click="actApproval('approve')" class="flex-1 py-2.5 bg-emerald-600 text-white rounded-lg text-sm font-semibold">
                            ✅ Setujui / Paraf
                        </button>
                        <button @click="actApproval('reject')" class="flex-1 py-2.5 bg-rose-600 text-white rounded-lg text-sm font-semibold">
                            ✕ Kembalikan / Revisi
                        </button>
                    </div>
                </div>

                <div v-if="doneMessage" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-medium">
                    {{ doneMessage }}
                </div>
            </template>
        </div>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const route = useRoute();
const auth = useAuthStore();

const loading = ref(true);
const error = ref('');
const letter = ref(null);
const user = ref(null);
const purpose = ref('disposition');
const units = ref([]);
const selectedUnits = ref([]);
const submitting = ref(false);
const doneMessage = ref('');
const approvalNotes = ref('');

const disp = reactive({
    instruction_type: 'Tindak Lanjuti',
    due_at: new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 16),
    notes: '',
});

const openPdf = async () => {
    const endpoint = letter.value.type === 'outgoing'
        ? `/outgoing/${letter.value.id}/signed-url`
        : `/incoming/${letter.value.id}/signed-url`;
    const { data } = await api.get(endpoint);
    window.open(data.url, '_blank');
};

const submitDisposition = async () => {
    if (!selectedUnits.value.length) {
        alert('Pilih minimal satu unit tujuan.');
        return;
    }
    submitting.value = true;
    try {
        await api.post(`/incoming/${letter.value.id}/dispositions`, {
            targets: selectedUnits.value.map((id) => ({ to_unit_id: id })),
            instruction_type: disp.instruction_type,
            due_at: disp.due_at,
            notes: disp.notes,
        });
        doneMessage.value = 'Disposisi berhasil dikirim dan notifikasi telah dijadwalkan!';
    } finally {
        submitting.value = false;
    }
};

const actApproval = async (action) => {
    await api.post(`/outgoing/${letter.value.id}/${action}`, { notes: approvalNotes.value });
    doneMessage.value = action === 'approve' ? 'Surat keluar disetujui.' : 'Surat dikembalikan untuk revisi.';
};

onMounted(async () => {
    try {
        const { data } = await api.get(`/magic/${route.params.token}`);
        auth.setSession(data.token, data.user);
        user.value = data.user;
        letter.value = data.correspondence;
        purpose.value = data.purpose;

        const uRes = await api.get('/units');
        units.value = uRes.data.data;
    } catch (e) {
        error.value = e.response?.data?.message || 'Magic Link tidak valid atau kedaluwarsa.';
    } finally {
        loading.value = false;
    }
});
</script>
