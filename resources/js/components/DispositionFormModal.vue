<template>
    <div class="fixed inset-0 bg-slate-900/60 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl">
            <div class="flex items-center justify-between">
                <h4 class="font-semibold text-slate-900">
                    {{ parentDispositionId ? 'Disposisi Berjenjang (Delegasi)' : 'Buat Disposisi Baru' }}
                </h4>
                <button @click="$emit('close')" class="text-xs text-slate-500">Tutup</button>
            </div>

            <div class="space-y-3 text-sm">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Instruksi Baku *</label>
                    <select v-model="form.instruction_type" class="w-full px-3 py-2 border rounded-lg">
                        <option value="Tindak Lanjuti">Tindak Lanjuti</option>
                        <option value="Telaah & Laporkan">Telaah & Laporkan</option>
                        <option value="Hadiri/Wakili">Hadiri/Wakili</option>
                        <option value="Koordinasikan">Koordinasikan</option>
                        <option value="Arsipkan">Arsipkan</option>
                    </select>
                </div>

                <div v-if="!parentDispositionId">
                    <label class="block text-xs font-medium text-slate-600 mb-1">Target Unit (Multi-Penerima)</label>
                    <div class="flex flex-wrap gap-2 p-2.5 border rounded-lg bg-slate-50 max-h-32 overflow-y-auto">
                        <label v-for="u in units" :key="u.id" class="inline-flex items-center gap-1.5 text-xs cursor-pointer">
                            <input type="checkbox" :value="u.id" v-model="selectedUnits" class="rounded" />
                            <span>{{ u.code }} — {{ u.name }}</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Target PIC Spesifik (Opsional)</label>
                    <div class="flex flex-wrap gap-2 p-2.5 border rounded-lg bg-slate-50 max-h-32 overflow-y-auto">
                        <label v-for="usr in pics" :key="usr.id" class="inline-flex items-center gap-1.5 text-xs cursor-pointer">
                            <input type="checkbox" :value="usr.id" v-model="selectedUsers" class="rounded" />
                            <span>{{ usr.name }}</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Prioritas</label>
                        <select v-model="form.priority" class="w-full px-3 py-2 border rounded-lg">
                            <option value="biasa">Biasa</option>
                            <option value="penting">Penting</option>
                            <option value="segera">Segera</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Tenggat SLA</label>
                        <input v-model="form.due_at" type="datetime-local" class="w-full px-3 py-2 border rounded-lg" />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Catatan Khusus</label>
                    <textarea v-model="form.notes" rows="2" class="w-full px-3 py-2 border rounded-lg" placeholder="Arahan pimpinan / catatan pelaksanaan..."></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button @click="$emit('close')" class="px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-lg">Batal</button>
                <button @click="submit" :disabled="saving" class="px-4 py-2 text-xs font-semibold bg-indigo-600 text-white rounded-lg disabled:opacity-50">
                    {{ saving ? 'Mengirim...' : 'Kirim Disposisi' }}
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '@/services/api';

const props = defineProps({
    correspondenceId: { type: Number, required: true },
    parentDispositionId: { type: Number, default: null },
});

const emit = defineEmits(['close', 'created']);

const units = ref([]);
const pics = ref([]);
const selectedUnits = ref([]);
const selectedUsers = ref([]);
const saving = ref(false);

const defaultDue = new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 16);
const form = reactive({
    instruction_type: 'Tindak Lanjuti',
    priority: 'penting',
    due_at: defaultDue,
    notes: '',
});

const submit = async () => {
    const targets = [];
    selectedUnits.value.forEach((uid) => targets.push({ to_unit_id: uid }));
    selectedUsers.value.forEach((usrId) => targets.push({ to_user_id: usrId }));

    if (!targets.length) {
        alert('Pilih minimal satu Unit atau PIC tujuan.');
        return;
    }

    saving.value = true;
    try {
        await api.post(`/incoming/${props.correspondenceId}/dispositions`, {
            targets,
            instruction_type: form.instruction_type,
            priority: form.priority,
            due_at: form.due_at,
            notes: form.notes,
            parent_disposition_id: props.parentDispositionId,
        });
        emit('created');
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal mengirim disposisi.');
    } finally {
        saving.value = false;
    }
};

onMounted(async () => {
    const [u, p] = await Promise.all([
        api.get('/units'),
        api.get('/users/options', { params: { role: 'unit_user,sekretaris,tu' } }),
    ]);
    units.value = u.data.data;
    pics.value = p.data.data;
});
</script>
