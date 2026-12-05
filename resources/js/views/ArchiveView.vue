<template>
    <div class="space-y-4">
        <div class="bg-white rounded-2xl border border-sky-100 p-4 sm:p-5 shadow-sm space-y-4">
            <div>
                <h3 class="font-semibold text-slate-900">Arsip Digital &amp; Manajemen Retensi</h3>
                <p class="text-xs text-slate-500">Pencarian multi-kriteria arsip surat masuk &amp; keluar beserta status masa simpan (Aktif / Inaktif).</p>
            </div>

            <!-- Search + Labeled Filter Controls (never truncated on mobile or desktop) -->
            <div :class="isMobilePreview ? 'space-y-3' : 'space-y-3 lg:space-y-0 lg:flex lg:items-end lg:gap-3'">
                <div class="flex-1">
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Pencarian</label>
                    <div class="relative">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="filters.search"
                            @input="resetPageAndLoad"
                            placeholder="Cari nomor, perihal, atau catatan..."
                            class="w-full pl-9 pr-3 py-2 border border-sky-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-400"
                        />
                    </div>
                </div>

                <div :class="isMobilePreview ? 'grid grid-cols-3 gap-2 w-full' : 'grid grid-cols-3 gap-2 lg:w-[390px] shrink-0'">
                    <div class="min-w-0">
                        <label class="flex items-center gap-1 text-[11px] font-semibold text-slate-500 mb-1">
                            <FolderOpen class="w-3 h-3 text-sky-500 shrink-0" />
                            <span class="truncate">Jenis</span>
                        </label>
                        <select v-model="filters.type" @change="resetPageAndLoad" class="w-full px-2 py-2 border border-sky-200 bg-sky-50/40 rounded-xl text-xs font-medium text-slate-700">
                            <option value="">Semua</option>
                            <option value="incoming">Masuk</option>
                            <option value="outgoing">Keluar</option>
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label class="flex items-center gap-1 text-[11px] font-semibold text-slate-500 mb-1">
                            <Tag class="w-3 h-3 text-sky-500 shrink-0" />
                            <span class="truncate">Sifat</span>
                        </label>
                        <select v-model="filters.priority" @change="resetPageAndLoad" class="w-full px-2 py-2 border border-sky-200 bg-sky-50/40 rounded-xl text-xs font-medium text-slate-700">
                            <option value="">Semua</option>
                            <option value="biasa">Biasa</option>
                            <option value="penting">Penting</option>
                            <option value="segera">Segera</option>
                            <option value="rahasia">Rahasia</option>
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label class="flex items-center gap-1 text-[11px] font-semibold text-slate-500 mb-1">
                            <Clock class="w-3 h-3 text-sky-500 shrink-0" />
                            <span class="truncate">Retensi</span>
                        </label>
                        <select v-model="filters.retention_status" @change="loadArchive" class="w-full px-2 py-2 border border-sky-200 bg-sky-50/40 rounded-xl text-xs font-medium text-slate-700">
                            <option value="">Semua</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Inaktif</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Mobile Card List -->
            <div :class="isMobilePreview ? 'space-y-2.5' : 'lg:hidden space-y-2.5'">
                <div v-if="!items.length" class="text-center py-8 text-sm text-slate-400">
                    Tidak ada arsip yang sesuai filter.
                </div>
                <div
                    v-for="item in items"
                    :key="item.id"
                    class="border border-sky-100 rounded-2xl p-3.5 bg-white shadow-sm space-y-2"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <span :class="item.type === 'incoming' ? 'bg-sky-100 text-sky-700' : 'bg-cyan-100 text-cyan-700'" class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase shrink-0">
                                {{ item.type === 'incoming' ? 'Masuk' : 'Keluar' }}
                            </span>
                            <span class="font-mono text-xs font-semibold text-sky-700 truncate">
                                {{ item.agenda_number || item.letter_number || 'DRAFT' }}
                            </span>
                        </div>
                        <span :class="item.retention_status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'" class="px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase shrink-0">
                            {{ item.retention_status }}
                        </span>
                    </div>

                    <div>
                        <div class="font-semibold text-sm text-slate-900">{{ item.subject }}</div>
                        <div class="text-xs text-slate-500">{{ item.contact?.organization || item.contact?.name || '-' }}</div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <span class="text-[11px] font-semibold uppercase text-slate-500">
                            {{ item.status }} · Kode {{ item.classification_code || '-' }}
                        </span>
                        <div class="flex flex-wrap gap-1.5">
                            <button v-if="item.file_path" @click="openPdf(item)" class="px-2.5 py-1 bg-slate-100 text-slate-700 rounded-lg text-xs font-semibold">📄 PDF</button>
                            <button @click="openDetail(item)" class="px-2.5 py-1 bg-sky-50 text-sky-700 rounded-lg text-xs font-semibold">👁 Detail</button>
                            <button v-if="canArchive" @click="openEditMeta(item)" class="px-2.5 py-1 bg-amber-50 text-amber-800 rounded-lg text-xs font-semibold">✏️ Retensi</button>
                            <button
                                v-if="item.status !== 'archived' && canArchive"
                                @click="archiveItem(item.id)"
                                class="px-2.5 py-1 bg-sky-500 hover:bg-sky-600 text-white rounded-lg text-xs font-semibold"
                            >
                                Arsipkan
                            </button>
                            <button v-if="auth.isSuperAdmin" @click="deleteArchive(item)" class="px-2.5 py-1 bg-rose-50 text-rose-700 rounded-lg text-xs font-semibold">🗑 Hapus</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Desktop Table -->
            <div :class="isMobilePreview ? 'hidden' : 'hidden lg:block overflow-x-auto'">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 bg-sky-50/60 border-y border-sky-100">
                        <tr>
                            <th class="py-2.5 px-3">Jenis &amp; Nomor</th>
                            <th class="py-2.5 px-3">Perihal</th>
                            <th class="py-2.5 px-3">Klasifikasi</th>
                            <th class="py-2.5 px-3">Retensi</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in items" :key="item.id" class="hover:bg-sky-50/40">
                            <td class="py-3 px-3">
                                <span class="text-[10px] uppercase font-bold px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 mr-1">{{ item.type === 'incoming' ? 'Masuk' : 'Keluar' }}</span>
                                <span class="font-mono text-xs text-sky-700">{{ item.agenda_number || item.letter_number || 'DRAFT' }}</span>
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
                            <td class="py-3 px-3 text-right whitespace-nowrap space-x-1.5">
                                <button v-if="item.file_path" @click="openPdf(item)" class="px-2 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100 rounded-lg">📄 PDF</button>
                                <button @click="openDetail(item)" class="px-2 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-50 rounded-lg">👁 Detail</button>
                                <button v-if="canArchive" @click="openEditMeta(item)" class="px-2 py-1 text-xs font-semibold text-amber-700 hover:bg-amber-50 rounded-lg">✏️ Edit Retensi</button>
                                <button
                                    v-if="item.status !== 'archived' && canArchive"
                                    @click="archiveItem(item.id)"
                                    class="px-2.5 py-1 bg-sky-500 hover:bg-sky-600 text-white rounded-lg text-xs font-semibold"
                                >
                                    Arsipkan
                                </button>
                                <button
                                    v-else-if="item.status === 'archived' && canArchive"
                                    @click="unarchiveItem(item)"
                                    class="px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-lg"
                                >
                                    Buka Arsip
                                </button>
                                <button
                                    v-if="auth.isSuperAdmin"
                                    @click="deleteArchive(item)"
                                    class="px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 rounded-lg"
                                >
                                    🗑 Hapus
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="paginationMeta"
                :per-page-options="[10, 15, 25, 50]"
                @update:page="onPageChange"
                @update:per-page="onPerPageChange"
            />
        </div>

        <!-- Detail Arsip Modal -->
        <div v-if="detailItem" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2 text-xs">
                            <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 font-bold uppercase">
                                {{ detailItem.type === 'incoming' ? 'Surat Masuk' : 'Surat Keluar' }}
                            </span>
                            <span class="font-mono font-semibold text-slate-700">{{ detailItem.agenda_number || detailItem.letter_number || 'DRAFT' }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 uppercase font-semibold">{{ detailItem.status }}</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 mt-1">{{ detailItem.subject }}</h4>
                    </div>
                    <button @click="detailItem = null" class="text-xs text-slate-500 hover:text-slate-800">Tutup</button>
                </div>

                <div class="grid sm:grid-cols-2 gap-3 text-xs bg-sky-50/50 border border-sky-100 rounded-xl p-3.5">
                    <div><strong>Instansi / Kontak:</strong> {{ detailItem.contact?.organization || detailItem.contact?.name || '-' }}</div>
                    <div><strong>Sifat Surat:</strong> <span class="uppercase font-semibold">{{ detailItem.priority }}</span></div>
                    <div>
                        <strong>Klasifikasi:</strong>
                        {{ detailItem.classification_code ? `${detailItem.classification_code} — ${detailItem.classification?.name || ''}` : '-' }}
                    </div>
                    <div><strong>Retensi:</strong> <span class="uppercase font-semibold">{{ detailItem.retention_status }}</span></div>
                    <div class="sm:col-span-2"><strong>Ringkasan / Catatan:</strong> {{ detailItem.summary || '-' }}</div>
                </div>

                <div v-if="detailItem.dispositions?.length" class="space-y-1.5 text-xs">
                    <div class="font-semibold text-slate-700">Riwayat Disposisi</div>
                    <div v-for="d in detailItem.dispositions" :key="d.id" class="p-2.5 rounded-lg border border-slate-100 bg-slate-50/70">
                        <div class="font-semibold">{{ d.to_unit?.name || d.to_user?.name || 'Unit' }} · <span class="uppercase">{{ d.status }}</span></div>
                        <div class="text-slate-600">{{ d.instruction_type }} — {{ d.notes || '-' }}</div>
                    </div>
                </div>

                <div v-if="detailItem.approval_steps?.length" class="space-y-1.5 text-xs">
                    <div class="font-semibold text-slate-700">Riwayat Persetujuan Surat Keluar</div>
                    <div v-for="s in detailItem.approval_steps" :key="s.id" class="p-2.5 rounded-lg border border-slate-100 bg-slate-50/70 flex items-center justify-between">
                        <span>{{ s.step_order }}. {{ s.step_name }} ({{ s.approver?.name || '-' }})</span>
                        <span class="uppercase font-semibold">{{ s.status }}</span>
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-2 pt-3 border-t">
                    <a
                        v-if="detailItem.verification_token"
                        :href="`/verify/${detailItem.verification_token}`"
                        target="_blank"
                        class="px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-semibold"
                    >
                        QR Verifikasi
                    </a>
                    <button
                        v-if="detailItem.file_path"
                        @click="openPdf(detailItem)"
                        class="px-4 py-2 rounded-xl bg-sky-500 hover:bg-sky-600 text-white text-xs font-semibold"
                    >
                        📄 Buka File PDF
                    </button>
                </div>
            </div>
        </div>

        <!-- Edit Klasifikasi & Retensi Arsip Modal -->
        <div v-if="editingMeta" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between">
                    <h4 class="font-semibold text-slate-900">Edit Klasifikasi &amp; Retensi Arsip</h4>
                    <button @click="editingMeta = null" class="text-xs text-slate-500">Tutup</button>
                </div>
                <div class="space-y-3 text-xs">
                    <div class="font-semibold text-slate-800">{{ editingMeta.subject }}</div>
                    <div>
                        <label class="block font-medium text-slate-600 mb-1">Kode Klasifikasi</label>
                        <select v-model="editingMeta.classification_code" class="w-full px-3 py-2 border rounded-xl">
                            <option value="">-- Tanpa Klasifikasi --</option>
                            <option v-for="c in classifications" :key="c.code" :value="c.code">
                                {{ c.code }} — {{ c.name }} ({{ c.retention_active_years }} thn aktif)
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-600 mb-1">Status Retensi</label>
                        <select v-model="editingMeta.retention_status" class="w-full px-3 py-2 border rounded-xl">
                            <option value="active">Aktif</option>
                            <option value="inactive">Inaktif (Siap Musnah / Statis)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-600 mb-1">Catatan / Ringkasan Arsip</label>
                        <textarea v-model="editingMeta.summary" rows="3" class="w-full px-3 py-2 border rounded-xl"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t">
                    <button @click="editingMeta = null" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button @click="saveMeta" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">Simpan Perubahan</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useBrandingStore } from '@/stores/branding';
import PaginationBar from '@/components/PaginationBar.vue';
import { Search, FolderOpen, Tag, Clock } from 'lucide-vue-next';

const auth = useAuthStore();
const branding = useBrandingStore();
const isMobilePreview = computed(() => branding.uiMode === 'mobile');
const canArchive = computed(() => ['super_admin', 'tu', 'pimpinan'].includes(auth.role));
const items = ref([]);
const classifications = ref([]);
const detailItem = ref(null);
const editingMeta = ref(null);
const paginationMeta = ref(null);
const filters = reactive({ search: '', type: '', priority: '', retention_status: '', page: 1, per_page: 10 });

const loadArchive = async () => {
    const { data } = await api.get('/archive', { params: filters });
    items.value = data.data;
    paginationMeta.value = data;
};

const resetPageAndLoad = () => {
    filters.page = 1;
    return loadArchive();
};

const onPageChange = (page) => {
    filters.page = page;
    loadArchive();
};

const onPerPageChange = (perPage) => {
    filters.per_page = perPage;
    filters.page = 1;
    loadArchive();
};

const archiveItem = async (id) => {
    await api.post(`/correspondences/${id}/archive`);
    await loadArchive();
};

const unarchiveItem = async (item) => {
    if (!confirm(`Keluarkan surat "${item.subject}" dari status arsip?`)) return;
    await api.post(`/correspondences/${item.id}/unarchive`);
    await loadArchive();
};

const openPdf = async (item) => {
    try {
        const base = item.type === 'incoming' ? '/incoming' : '/outgoing';
        const { data } = await api.get(`${base}/${item.id}/signed-url`);
        window.open(data.url, '_blank');
    } catch (e) {
        alert(e.response?.data?.message || 'File PDF tidak dapat dibuka.');
    }
};

const openDetail = async (item) => {
    const { data } = await api.get(`/archive/${item.id}`);
    detailItem.value = data.data;
};

const openEditMeta = (item) => {
    editingMeta.value = {
        id: item.id,
        subject: item.subject,
        classification_code: item.classification_code || '',
        retention_status: item.retention_status || 'active',
        summary: item.summary || '',
    };
};

const saveMeta = async () => {
    await api.put(`/correspondences/${editingMeta.value.id}/archive-meta`, {
        classification_code: editingMeta.value.classification_code || null,
        retention_status: editingMeta.value.retention_status,
        summary: editingMeta.value.summary,
    });
    editingMeta.value = null;
    await loadArchive();
};

const deleteArchive = async (item) => {
    if (!confirm(`HAPUS PERMANEN arsip "${item.subject}"?\nData & file fisik akan dihapus oleh Super Admin.`)) return;
    try {
        await api.delete(`/archive/${item.id}`);
        await loadArchive();
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal menghapus arsip.');
    }
};

onMounted(async () => {
    await loadArchive();
    try {
        const { data } = await api.get('/classifications');
        classifications.value = data.data;
    } catch {
        // ignore
    }
});
</script>
