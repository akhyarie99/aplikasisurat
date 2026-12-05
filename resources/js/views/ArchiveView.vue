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

                    <div class="flex items-center justify-between pt-1">
                        <span class="text-[11px] font-semibold uppercase text-slate-500">
                            {{ item.status }} · Kode {{ item.classification_code || '-' }}
                        </span>
                        <button
                            v-if="item.status !== 'archived' && canArchive"
                            @click="archiveItem(item.id)"
                            class="px-3 py-1 bg-sky-500 hover:bg-sky-600 text-white rounded-xl text-xs font-semibold"
                        >
                            Arsipkan
                        </button>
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
                            <td class="py-3 px-3 text-right">
                                <button
                                    v-if="item.status !== 'archived' && canArchive"
                                    @click="archiveItem(item.id)"
                                    class="px-2.5 py-1 bg-sky-500 hover:bg-sky-600 text-white rounded-lg text-xs font-semibold"
                                >
                                    Arsipkan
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

onMounted(loadArchive);
</script>
