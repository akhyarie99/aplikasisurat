<template>
    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div>
                <h3 class="font-semibold text-slate-900">Arsip Digital & Manajemen Retensi</h3>
                <p class="text-xs text-slate-500">Pencarian multi-kriteria arsip surat masuk & keluar beserta status masa simpan (Aktif / Inaktif).</p>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input v-model="filters.search" @input="loadArchive" placeholder="Cari nomor / perihal / catatan..." class="lg:col-span-2 px-3 py-2 border rounded-lg text-sm" />
                <select v-model="filters.type" @change="loadArchive" class="px-3 py-2 border rounded-lg text-sm">
                    <option value="">Semua Jenis</option>
                    <option value="incoming">Surat Masuk</option>
                    <option value="outgoing">Surat Keluar</option>
                </select>
                <select v-model="filters.priority" @change="loadArchive" class="px-3 py-2 border rounded-lg text-sm">
                    <option value="">Semua Sifat</option>
                    <option value="biasa">Biasa</option>
                    <option value="penting">Penting</option>
                    <option value="segera">Segera</option>
                    <option value="rahasia">Rahasia</option>
                </select>
                <select v-model="filters.retention_status" @change="loadArchive" class="px-3 py-2 border rounded-lg text-sm">
                    <option value="">Semua Retensi</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Inaktif</option>
                </select>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 bg-slate-50 border-y">
                        <tr>
                            <th class="py-2.5 px-3">Jenis & Nomor</th>
                            <th class="py-2.5 px-3">Perihal</th>
                            <th class="py-2.5 px-3">Klasifikasi</th>
                            <th class="py-2.5 px-3">Retensi</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in items" :key="item.id">
                            <td class="py-3 px-3">
                                <span class="text-[10px] uppercase font-bold px-1.5 py-0.5 rounded bg-slate-100 mr-1">{{ item.type }}</span>
                                <span class="font-mono text-xs text-indigo-700">{{ item.agenda_number || item.letter_number || 'DRAFT' }}</span>
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-medium text-slate-900">{{ item.subject }}</div>
                                <div class="text-xs text-slate-500">{{ item.contact?.organization || item.contact?.name || '-' }}</div>
                            </td>
                            <td class="py-3 px-3 text-xs">{{ item.classification_code || '-' }}</td>
                            <td class="py-3 px-3">
                                <span :class="item.retention_status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'" class="px-2 py-0.5 rounded-full text-xs font-semibold uppercase">
                                    {{ item.retention_status }}
                                </span>
                            </td>
                            <td class="py-3 px-3 text-xs font-semibold uppercase">{{ item.status }}</td>
                            <td class="py-3 px-3 text-right">
                                <button
                                    v-if="item.status !== 'archived' && canArchive"
                                    @click="archiveItem(item.id)"
                                    class="px-2.5 py-1 bg-slate-800 text-white rounded text-xs"
                                >
                                    Arsipkan
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const canArchive = computed(() => ['super_admin', 'tu', 'pimpinan'].includes(auth.role));
const items = ref([]);
const filters = reactive({ search: '', type: '', priority: '', retention_status: '' });

const loadArchive = async () => {
    const { data } = await api.get('/archive', { params: filters });
    items.value = data.data;
};

const archiveItem = async (id) => {
    await api.post(`/correspondences/${id}/archive`);
    await loadArchive();
};

onMounted(loadArchive);
</script>
