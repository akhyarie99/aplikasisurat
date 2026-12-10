<template>
    <div class="space-y-4">
        <!-- Mobile Compact List View (matches reference mockup) -->
        <div :class="isMobilePreview ? 'space-y-4' : 'lg:hidden space-y-4'">
            <div class="flex items-center gap-2">
                <input
                    v-model="filters.search"
                    @input="loadLetters"
                    type="text"
                    placeholder="Cari nomor agenda / perihal..."
                    class="flex-1 px-3.5 py-2 bg-white border border-sky-200 rounded-xl text-sm focus:ring-2 focus:ring-sky-400 outline-none"
                />
                <button
                    v-if="canCreate"
                    @click="openForm()"
                    class="px-3.5 py-2 rounded-xl bg-sky-500 text-white text-xs font-semibold shrink-0 shadow-sm"
                >
                    + Scan
                </button>
            </div>

            <!-- Filter Pills -->
            <div class="flex gap-2 overflow-x-auto pb-1">
                <button
                    v-for="tab in mobileTabs"
                    :key="tab.val"
                    @click="filters.status = tab.val; loadLetters()"
                    :class="[
                        'px-3.5 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition',
                        filters.status === tab.val
                            ? 'bg-sky-500 text-white shadow-sm'
                            : 'bg-white text-slate-600 border border-slate-200',
                    ]"
                >
                    {{ tab.label }}
                </button>
            </div>

            <!-- Mobile Cards -->
            <div class="space-y-2.5">
                <div
                    v-for="(item, idx) in letters"
                    :key="item.id"
                    @click="openDetail(item)"
                    class="bg-white rounded-2xl border border-slate-100 p-3.5 flex items-start gap-3 shadow-sm active:scale-[0.99] transition cursor-pointer"
                >
                    <div :class="['w-11 h-11 rounded-2xl flex items-center justify-center shrink-0', cardIconBg(idx)]">
                        <Mail class="w-5 h-5" :class="cardIconFg(idx)" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <div class="font-semibold text-sm text-slate-900 truncate">{{ item.subject }}</div>
                            <ChevronRight class="w-4 h-4 text-slate-400 shrink-0" />
                        </div>
                        <div class="text-xs text-slate-500 truncate mt-0.5">
                            Dari: {{ item.contact?.organization || item.contact?.name || 'Internal' }}
                        </div>
                        <div class="flex items-center justify-between gap-2 mt-1.5">
                            <span class="text-[11px] font-mono text-sky-700 font-semibold">{{ item.agenda_number || 'DRAF' }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-sky-50 text-sky-700">
                                {{ statusLabel(item.status) }}
                            </span>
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

        <!-- Desktop Table View -->
        <div :class="isMobilePreview ? 'hidden' : 'hidden lg:block bg-white rounded-2xl border border-sky-100 p-5 shadow-sm'">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Manajemen Surat Masuk</h3>
                    <p class="text-xs text-slate-500">Input metadata, scan kamera HP ke PDF, tandai Unit Pemantau, dan ajukan ke Pimpinan.</p>
                </div>
                <button
                    v-if="canCreate"
                    @click="openForm()"
                    class="px-4 py-2 rounded-xl bg-sky-500 hover:bg-sky-600 text-white text-xs font-semibold transition"
                >
                    + Registrasi / Scan Surat Masuk
                </button>
            </div>

            <div class="flex flex-wrap gap-3 mb-4">
                <input
                    v-model="filters.search"
                    @input="resetPageAndLoad"
                    type="text"
                    placeholder="Cari No. Agenda, No. Surat, Perihal, Pengirim..."
                    class="flex-1 min-w-[220px] px-3 py-2 border border-slate-300 rounded-xl text-sm"
                />
                <select v-model="filters.priority" @change="resetPageAndLoad" class="px-3 py-2 border border-slate-300 rounded-xl text-sm">
                    <option value="">Semua Sifat</option>
                    <option value="biasa">Biasa</option>
                    <option value="penting">Penting</option>
                    <option value="segera">Segera</option>
                    <option value="rahasia">Rahasia</option>
                </select>
                <select v-model="filters.status" @change="resetPageAndLoad" class="px-3 py-2 border border-slate-300 rounded-xl text-sm">
                    <option value="">Semua Status</option>
                    <option value="draft">Draft</option>
                    <option value="submitted_to_leader">Diajukan ke Pimpinan</option>
                    <option value="read_by_leader">Dibaca Pimpinan</option>
                    <option value="disposed">Didisposisikan</option>
                    <option value="in_progress">Dalam Tindak Lanjut</option>
                    <option value="completed">Selesai</option>
                    <option value="archived">Diarsipkan</option>
                </select>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 bg-sky-50/60 border-y border-sky-100">
                        <tr>
                            <th class="py-2.5 px-3">Agenda / No. Surat</th>
                            <th class="py-2.5 px-3">Perihal & Pengirim</th>
                            <th class="py-2.5 px-3">Sifat</th>
                            <th class="py-2.5 px-3">Unit Pemantau</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in letters" :key="item.id" class="hover:bg-sky-50/40">
                            <td class="py-3 px-3">
                                <div class="font-mono text-xs font-semibold text-sky-700">{{ item.agenda_number || 'BELUM DIAJUKAN' }}</div>
                                <div class="text-xs text-slate-500">{{ item.letter_number || '-' }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-medium text-slate-900">{{ item.subject }}</div>
                                <div class="text-xs text-slate-500">{{ item.contact?.organization || item.contact?.name || '-' }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <span :class="priorityClass(item.priority)" class="px-2 py-0.5 rounded-full text-xs font-semibold uppercase">
                                    {{ item.priority }}
                                </span>
                            </td>
                            <td class="py-3 px-3">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="u in item.watcher_units"
                                        :key="u.id"
                                        class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px]"
                                    >
                                        {{ u.code }}
                                    </span>
                                    <span v-if="!item.watcher_units?.length" class="text-xs text-slate-400">-</span>
                                </div>
                            </td>
                            <td class="py-3 px-3">
                                <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-sky-50 text-sky-700">
                                    {{ statusLabel(item.status) }}
                                </span>
                            </td>
                            <td class="py-3 px-3 text-right space-x-2 whitespace-nowrap">
                                <button @click="openDetail(item)" class="text-xs text-sky-600 font-semibold hover:underline">Detail / Timeline</button>
                                <button
                                    v-if="item.status === 'draft' && canCreate"
                                    @click="openForm(item)"
                                    class="text-xs text-slate-600 hover:underline"
                                >
                                    Edit
                                </button>
                                <button
                                    v-if="item.status === 'draft' && canCreate"
                                    @click="submitToLeader(item)"
                                    class="px-2.5 py-1 bg-sky-500 hover:bg-sky-600 text-white rounded-lg text-xs font-semibold"
                                >
                                    Ajukan ke Pimpinan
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

        <!-- Form Modal -->
        <div v-if="showForm" class="fixed inset-0 bg-slate-900/50 z-40 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[92vh] overflow-y-auto p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between">
                    <h4 class="font-semibold text-slate-900">{{ form.id ? 'Edit Draf Surat Masuk' : 'Registrasi Surat Masuk Baru' }}</h4>
                    <button @click="showForm = false" class="text-xs text-slate-500">Tutup</button>
                </div>

                <!-- Auto Agenda Reminder Strip -->
                <div v-if="incomingSeq" class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div>
                        <span class="text-slate-600">Agenda Masuk Terakhir:</span>
                        <span class="ml-1 font-mono font-bold text-slate-900">
                            {{ incomingSeq.latest_letter?.number || incomingSeq.last_formatted || 'Belum ada bulan ini' }}
                        </span>
                    </div>
                    <div>
                        <span class="text-slate-600">{{ incomingSeq.mode === 'manual' ? 'Penomoran Agenda:' : 'No. Agenda Otomatis Berikutnya:' }}</span>
                        <span v-if="incomingSeq.mode === 'manual'" class="ml-1 font-semibold text-amber-800">Mode Manual (Input User)</span>
                        <span v-else class="ml-1 font-mono font-bold text-emerald-700">{{ incomingSeq.next_preview }}</span>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-3 text-sm">
                    <div v-if="incomingSeq?.mode === 'manual'" class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 mb-1">Nomor Agenda Masuk (Mode Manual) *</label>
                        <input
                            v-model="form.agenda_number"
                            class="w-full px-3 py-2 border border-amber-300 rounded-xl font-mono"
                            placeholder="Contoh: AG-SM/2026/12/0015"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Nomor Surat Asal (Dari Pengirim)</label>
                        <input
                            v-model="form.letter_number"
                            class="w-full px-3 py-2 border rounded-xl"
                            :placeholder="incomingExternalPlaceholder"
                        />
                        <p v-if="incomingSeq?.latest_letter?.letter_number" class="text-[10px] text-slate-500 mt-0.5">
                            No. surat pengirim terakhir tercatat: <span class="font-mono font-semibold">{{ incomingSeq.latest_letter.letter_number }}</span>
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Sifat Surat *</label>
                        <select v-model="form.priority" class="w-full px-3 py-2 border rounded-xl">
                            <option value="biasa">Biasa</option>
                            <option value="penting">Penting</option>
                            <option value="segera">Segera</option>
                            <option value="rahasia">Rahasia (Privasi Ketat)</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 mb-1">Perihal *</label>
                        <input v-model="form.subject" class="w-full px-3 py-2 border rounded-xl" placeholder="Undangan Rapat Koordinasi..." />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Pengirim (Master Kontak)</label>
                        <select v-model="form.contact_id" class="w-full px-3 py-2 border rounded-xl">
                            <option :value="null">-- Pilih Kontak --</option>
                            <option v-for="c in contacts" :key="c.id" :value="c.id">{{ c.name }} ({{ c.organization || c.type }})</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Target Pimpinan</label>
                        <select v-model="form.target_leader_id" class="w-full px-3 py-2 border rounded-xl">
                            <option v-for="l in leaders" :key="l.id" :value="l.id">{{ l.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Tanggal Surat</label>
                        <input v-model="form.letter_date" type="date" class="w-full px-3 py-2 border rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Kode Klasifikasi</label>
                        <select v-model="form.classification_code" class="w-full px-3 py-2 border rounded-xl">
                            <option value="">-- Pilih Kode --</option>
                            <option v-for="cl in classifications" :key="cl.id" :value="cl.code">{{ cl.code }} — {{ cl.name }}</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 mb-1">Ringkasan Isi</label>
                        <textarea v-model="form.summary" rows="2" class="w-full px-3 py-2 border rounded-xl"></textarea>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 mb-1">Unit Terkait / Pemantau (Tracking Resi)</label>
                        <div class="flex flex-wrap gap-2 p-2.5 border rounded-xl bg-sky-50/40">
                            <label v-for="u in units" :key="u.id" class="inline-flex items-center gap-1.5 text-xs cursor-pointer">
                                <input type="checkbox" :value="u.id" v-model="form.watcher_unit_ids" class="rounded" />
                                <span>{{ u.code }} — {{ u.name }}</span>
                            </label>
                        </div>
                    </div>
                    <div class="sm:col-span-2 space-y-2">
                        <label class="block text-xs font-medium text-slate-600">Dokumen Scan PDF</label>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="showScanner = true"
                                class="px-3.5 py-2 bg-sky-50 text-sky-700 border border-sky-200 rounded-xl text-xs font-semibold hover:bg-sky-100"
                            >
                                📷 Scan Kamera HP (Web-to-PDF)
                            </button>
                            <input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="onFileChange" class="text-xs" />
                        </div>
                        <p v-if="form.file" class="text-xs text-emerald-700 font-medium">
                            File siap diunggah: {{ form.file.name }} ({{ (form.file.size / 1024).toFixed(0) }} KB)
                        </p>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button @click="showForm = false" class="px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-xl">Batal</button>
                    <button @click="saveLetter(false)" :disabled="saving" class="px-4 py-2 text-xs font-semibold bg-slate-800 text-white rounded-xl">
                        Simpan Draf
                    </button>
                    <button @click="saveLetter(true)" :disabled="saving" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">
                        Simpan & Ajukan ke Pimpinan
                    </button>
                </div>
            </div>
        </div>

        <!-- Detail & Timeline Modal (matches Screenshot 4 style) -->
        <div v-if="detail" class="fixed inset-0 bg-slate-900/50 z-40 flex items-center justify-center p-3 sm:p-4">
            <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] overflow-y-auto p-5 sm:p-6 space-y-4 shadow-2xl">
                <div class="flex items-center justify-between">
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-sky-100 text-sky-700">
                        {{ statusLabel(detail.data.status) }}
                    </span>
                    <button @click="detail = null" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Tutup</button>
                </div>

                <div class="text-center space-y-1.5 py-2">
                    <div class="w-14 h-14 mx-auto rounded-full bg-sky-100 text-sky-600 flex items-center justify-center">
                        <Mail class="w-7 h-7" />
                    </div>
                    <div class="font-mono text-xs font-bold text-sky-700">{{ detail.data.agenda_number || 'DRAF' }}</div>
                    <h4 class="text-lg font-bold text-slate-900">{{ detail.data.subject }}</h4>
                    <p class="text-xs text-slate-500">
                        Dari: {{ detail.data.contact?.organization || detail.data.contact?.name || '-' }} · No. {{ detail.data.letter_number || '-' }}
                    </p>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-sm text-slate-700">
                    {{ detail.data.summary || 'Tidak ada ringkasan isi surat.' }}
                </div>

                <div v-if="detail.data.file_path" class="p-3.5 rounded-2xl border border-sky-100 bg-sky-50/40 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="px-2 py-1 rounded-lg bg-rose-100 text-rose-700 text-xs font-bold">PDF</span>
                        <span class="text-xs font-semibold text-slate-700">Lampiran Dokumen Surat</span>
                    </div>
                    <button
                        v-if="detail.can_access_attachment"
                        @click="previewPdf(detail.data.id)"
                        class="px-3.5 py-1.5 bg-sky-500 text-white rounded-xl text-xs font-semibold"
                    >
                        Buka PDF
                    </button>
                    <span v-else class="text-xs text-rose-600 font-medium">🔒 Dibatasi RBAC</span>
                </div>

                <div class="space-y-2">
                    <button
                        v-if="detail.data.status === 'draft' && canCreate"
                        @click="submitToLeader(detail.data); detail = null"
                        class="w-full py-2.5 bg-sky-500 text-white rounded-xl text-sm font-semibold"
                    >
                        ✓ Ajukan ke Pimpinan
                    </button>
                    <button
                        v-if="canDispose && detail.data.status !== 'draft'"
                        @click="disposeTarget = detail.data"
                        class="w-full py-2.5 bg-sky-500 text-white rounded-xl text-sm font-semibold"
                    >
                        📌 Buat Disposisi Cepat
                    </button>
                    <router-link
                        :to="`/outgoing?reply_to=${detail.data.id}`"
                        class="block w-full py-2.5 bg-white border border-slate-200 text-slate-700 text-center rounded-xl text-sm font-semibold hover:bg-slate-50"
                    >
                        ↩ Balas dengan Surat Keluar
                    </router-link>
                </div>

                <div class="pt-3 border-t">
                    <h5 class="text-sm font-semibold text-slate-800 mb-3">Tracking Timeline Surat</h5>
                    <TrackingTimeline :steps="detail.timeline" />
                </div>
            </div>
        </div>

        <MobileScannerModal v-if="showScanner" @close="showScanner = false" @pdf-ready="onScanReady" />
        <DispositionFormModal
            v-if="disposeTarget"
            :correspondence-id="disposeTarget.id"
            @close="disposeTarget = null"
            @created="onDisposed"
        />
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useBrandingStore } from '@/stores/branding';
import MobileScannerModal from '@/components/MobileScannerModal.vue';
import TrackingTimeline from '@/components/TrackingTimeline.vue';
import DispositionFormModal from '@/components/DispositionFormModal.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { Mail, ChevronRight } from 'lucide-vue-next';

const auth = useAuthStore();
const branding = useBrandingStore();
const isMobilePreview = computed(() => branding.uiMode === 'mobile');

const canCreate = computed(() => ['super_admin', 'tu', 'sekretaris'].includes(auth.role));
const canDispose = computed(() => ['super_admin', 'pimpinan'].includes(auth.role));

const letters = ref([]);
const paginationMeta = ref(null);
const units = ref([]);
const contacts = ref([]);
const leaders = ref([]);
const classifications = ref([]);
const incomingSeq = ref(null);

const incomingExternalPlaceholder = computed(() => {
    const prev = incomingSeq.value?.latest_letter?.letter_number;
    const nextAgenda = incomingSeq.value?.next_preview;
    if (prev) return `Contoh terakhir: ${prev}`;
    if (nextAgenda) return `Opsional (Agenda otomatis: ${nextAgenda})`;
    return '005/DS/XII/2026';
});

const filters = reactive({ search: '', priority: '', status: '', page: 1, per_page: 10 });
const showForm = ref(false);
const showScanner = ref(false);
const saving = ref(false);
const detail = ref(null);
const disposeTarget = ref(null);

const mobileTabs = [
    { val: '', label: 'Semua' },
    { val: 'submitted_to_leader', label: 'Diajukan' },
    { val: 'in_progress', label: 'Proses' },
    { val: 'completed', label: 'Selesai' },
    { val: 'draft', label: 'Draf' },
];

const cardIconBg = (idx) => ['bg-sky-100', 'bg-emerald-100', 'bg-amber-100', 'bg-purple-100'][idx % 4];
const cardIconFg = (idx) => ['text-sky-600', 'text-emerald-600', 'text-amber-600', 'text-purple-600'][idx % 4];

const form = reactive({
    id: null,
    agenda_number: '',
    letter_number: '',
    subject: '',
    summary: '',
    letter_date: '',
    classification_code: '',
    priority: 'biasa',
    contact_id: null,
    target_leader_id: null,
    watcher_unit_ids: [],
    file: null,
});

const statusLabel = (status) => ({
    draft: 'Draf',
    submitted_to_leader: 'Diajukan ke Pimpinan',
    read_by_leader: 'Dibaca Pimpinan',
    disposed: 'Didisposisikan',
    in_progress: 'Dalam Tindak Lanjut',
    waiting_verification: 'Menunggu Verifikasi',
    completed: 'Selesai',
    archived: 'Diarsipkan',
}[status] || status);

const priorityClass = (p) => ({
    segera: 'bg-rose-100 text-rose-700',
    penting: 'bg-amber-100 text-amber-800',
    rahasia: 'bg-purple-100 text-purple-800',
    biasa: 'bg-slate-100 text-slate-700',
}[p] || 'bg-slate-100 text-slate-700');

const loadLetters = async () => {
    const { data } = await api.get('/incoming', { params: filters });
    letters.value = data.data;
    paginationMeta.value = data;
};

const resetPageAndLoad = () => {
    filters.page = 1;
    return loadLetters();
};

const onPageChange = (page) => {
    filters.page = page;
    loadLetters();
};

const onPerPageChange = (perPage) => {
    filters.per_page = perPage;
    filters.page = 1;
    loadLetters();
};

const loadRefs = async () => {
    const [u, c, l, cl, seqRes] = await Promise.all([
        api.get('/units'),
        api.get('/contacts'),
        api.get('/users/options', { params: { role: 'pimpinan' } }),
        api.get('/classifications'),
        api.get('/agenda-numbers/status').catch(() => ({ data: { data: null } })),
    ]);
    units.value = u.data.data;
    contacts.value = c.data.data;
    leaders.value = l.data.data;
    classifications.value = cl.data.data;
    incomingSeq.value = seqRes.data?.data?.incoming || null;
};

const openForm = (item = null) => {
    if (item) {
        Object.assign(form, {
            id: item.id,
            agenda_number: item.agenda_number || '',
            letter_number: item.letter_number || '',
            subject: item.subject,
            summary: item.summary || '',
            letter_date: item.letter_date ? item.letter_date.slice(0, 10) : '',
            classification_code: item.classification_code || '',
            priority: item.priority,
            contact_id: item.contact_id,
            target_leader_id: item.target_leader_id || leaders.value[0]?.id || null,
            watcher_unit_ids: (item.watcher_units || []).map((u) => u.id),
            file: null,
        });
    } else {
        Object.assign(form, {
            id: null,
            agenda_number: '',
            letter_number: '',
            subject: '',
            summary: '',
            letter_date: new Date().toISOString().slice(0, 10),
            classification_code: '',
            priority: 'biasa',
            contact_id: null,
            target_leader_id: leaders.value[0]?.id || null,
            watcher_unit_ids: [],
            file: null,
        });
    }
    showForm.value = true;
};

const onFileChange = (e) => {
    form.file = e.target.files[0] || null;
};

const onScanReady = ({ file }) => {
    form.file = file;
    showScanner.value = false;
};

const saveLetter = async (submitAfter) => {
    saving.value = true;
    try {
        const fd = new FormData();
        if (form.agenda_number) fd.append('agenda_number', form.agenda_number);
        if (form.letter_number) fd.append('letter_number', form.letter_number);
        fd.append('subject', form.subject);
        if (form.summary) fd.append('summary', form.summary);
        if (form.letter_date) fd.append('letter_date', form.letter_date);
        if (form.classification_code) fd.append('classification_code', form.classification_code);
        fd.append('priority', form.priority);
        if (form.contact_id) fd.append('contact_id', form.contact_id);
        if (form.target_leader_id) fd.append('target_leader_id', form.target_leader_id);
        form.watcher_unit_ids.forEach((id) => fd.append('watcher_unit_ids[]', id));
        if (form.file) fd.append('file', form.file);

        let saved;
        if (form.id) {
            const { data } = await api.post(`/incoming/${form.id}`, fd);
            saved = data.data;
        } else {
            const { data } = await api.post('/incoming', fd);
            saved = data.data;
        }

        if (submitAfter && saved?.id) {
            await api.post(`/incoming/${saved.id}/submit`);
        }

        showForm.value = false;
        await Promise.all([loadRefs(), loadLetters()]);
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal menyimpan surat.');
    } finally {
        saving.value = false;
    }
};

const submitToLeader = async (item) => {
    if (!confirm(`Ajukan surat "${item.subject}" ke Pimpinan? Nomor Agenda akan diterbitkan.`)) return;
    await api.post(`/incoming/${item.id}/submit`);
    await Promise.all([loadRefs(), loadLetters()]);
};

const openDetail = async (item) => {
    const { data } = await api.get(`/incoming/${item.id}`);
    detail.value = data;
    await loadLetters();
};

const onDisposed = async () => {
    disposeTarget.value = null;
    if (detail.value) {
        await openDetail(detail.value.data);
    }
    await loadLetters();
};

const previewPdf = async (id) => {
    try {
        const { data } = await api.get(`/incoming/${id}/signed-url`);
        window.open(data.url, '_blank');
    } catch (e) {
        alert(e.response?.data?.message || 'Tidak dapat membuka dokumen.');
    }
};

onMounted(async () => {
    await Promise.all([loadRefs(), loadLetters()]);
});
</script>
