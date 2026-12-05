<template>
    <div class="space-y-6">
        <div class="bg-white rounded-2xl border border-sky-100 p-4 sm:p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Surat Keluar & Approval Berjenjang</h3>
                    <p class="text-xs text-slate-500">
                        Bisa dibuat dari template aplikasi (PDF ber-QR) maupun upload file jadi dari Word / hasil scan TTD &amp; stempel pimpinan.
                    </p>
                </div>
                <button
                    @click="openModal()"
                    class="px-4 py-2 rounded-xl bg-sky-500 hover:bg-sky-600 text-white text-xs font-semibold transition shadow-sm"
                >
                    + Buat / Upload Surat Keluar
                </button>
            </div>

            <!-- Filter Bar -->
            <div class="flex flex-wrap gap-2.5 mb-4">
                <input
                    v-model="filters.search"
                    @input="resetPageAndLoad"
                    type="text"
                    placeholder="Cari no. surat, agenda, atau perihal..."
                    class="flex-1 min-w-[200px] px-3 py-2 border border-sky-200 rounded-xl text-xs bg-white focus:outline-none focus:ring-2 focus:ring-sky-400"
                />
                <select
                    v-model="filters.status"
                    @change="resetPageAndLoad"
                    class="px-3 py-2 border border-sky-200 rounded-xl text-xs bg-white text-slate-700"
                >
                    <option value="">Semua Status</option>
                    <option value="draft">Draft</option>
                    <option value="review_atasan">Review Atasan</option>
                    <option value="paraf_tu">Paraf TU</option>
                    <option value="sign_pimpinan">TTD Pimpinan</option>
                    <option value="approved">Approved</option>
                    <option value="sent">Terkirim</option>
                    <option value="rejected">Revisi / Ditolak</option>
                    <option value="archived">Diarsipkan</option>
                </select>
            </div>

            <!-- Mobile Cards -->
            <div class="lg:hidden space-y-3">
                <div v-for="item in letters" :key="item.id" class="border border-sky-100 rounded-2xl p-4 space-y-2.5 bg-white shadow-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-mono text-xs font-bold text-sky-700">{{ item.letter_number || 'BELUM TERBIT (DRAFT)' }}</div>
                            <h4 class="font-semibold text-sm text-slate-900 mt-0.5">{{ item.subject }}</h4>
                            <p class="text-xs text-slate-500">Kepada: {{ item.contact?.organization || item.contact?.name || '-' }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase bg-sky-50 text-sky-700">{{ item.status }}</span>
                    </div>

                    <div class="flex flex-wrap gap-1.5 pt-1">
                        <button v-if="item.file_path" @click="previewPdf(item.id)" class="px-2.5 py-1 bg-slate-100 rounded-lg text-xs font-medium">📄 Lihat File</button>
                        <label class="cursor-pointer px-2.5 py-1 bg-sky-50 text-sky-700 border border-sky-200 rounded-lg text-xs font-semibold">
                            <span>📎 Upload TTD/Stempel</span>
                            <input type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="hidden" @change="(e) => uploadSignedFile(item.id, e)" />
                        </label>
                        <button v-if="item.status === 'draft' || item.status === 'rejected'" @click="submitApproval(item.id)" class="px-2.5 py-1 bg-sky-500 text-white rounded-lg text-xs font-semibold">Ajukan Approval</button>
                        <button v-if="canApprove(item)" @click="approve(item.id)" class="px-2.5 py-1 bg-emerald-600 text-white rounded-lg text-xs font-semibold">✅ Setujui</button>
                        <button v-if="canApprove(item)" @click="reject(item.id)" class="px-2.5 py-1 bg-rose-600 text-white rounded-lg text-xs font-semibold">✕ Revisi</button>
                        <button v-if="item.status === 'approved'" @click="sendExternal(item.id)" class="px-2.5 py-1 bg-slate-900 text-white rounded-lg text-xs font-semibold">📨 Kirim Eksternal</button>
                    </div>
                </div>
            </div>

            <!-- Desktop Table -->
            <div class="hidden lg:block overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 bg-sky-50/60 border-y border-sky-100">
                        <tr>
                            <th class="py-2.5 px-3">No. Surat Resmi</th>
                            <th class="py-2.5 px-3">Perihal & Penerima</th>
                            <th class="py-2.5 px-3">Alur Approval</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in letters" :key="item.id" class="hover:bg-sky-50/40">
                            <td class="py-3 px-3 font-mono text-xs font-semibold text-sky-700">
                                {{ item.letter_number || 'BELUM TERBIT (DRAFT)' }}
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-medium text-slate-900">{{ item.subject }}</div>
                                <div class="text-xs text-slate-500">
                                    Kepada: {{ item.contact?.organization || item.contact?.name || '-' }}
                                    <span v-if="item.parent_letter" class="ml-2 text-sky-600">(Balasan: {{ item.parent_letter.agenda_number }})</span>
                                </div>
                            </td>
                            <td class="py-3 px-3">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="s in item.approval_steps"
                                        :key="s.id"
                                        :class="[
                                            'px-2 py-0.5 rounded text-[11px] font-medium',
                                            s.status === 'approved' ? 'bg-emerald-50 text-emerald-700' : s.status === 'rejected' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600',
                                        ]"
                                    >
                                        {{ s.step_order }}. {{ s.step_name }}
                                    </span>
                                </div>
                            </td>
                            <td class="py-3 px-3">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold uppercase bg-sky-50 text-sky-700">{{ item.status }}</span>
                            </td>
                            <td class="py-3 px-3 text-right space-x-2 whitespace-nowrap">
                                <button v-if="item.file_path" @click="previewPdf(item.id)" class="text-xs text-slate-700 font-medium hover:underline">PDF</button>
                                <label class="cursor-pointer text-xs text-sky-600 font-semibold hover:underline">
                                    <span>📎 Upload TTD</span>
                                    <input type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="hidden" @change="(e) => uploadSignedFile(item.id, e)" />
                                </label>
                                <button
                                    v-if="item.status === 'draft' || item.status === 'rejected'"
                                    @click="submitApproval(item.id)"
                                    class="px-2.5 py-1 bg-sky-500 text-white rounded-lg text-xs font-semibold"
                                >
                                    Ajukan Approval
                                </button>
                                <button
                                    v-if="canApprove(item)"
                                    @click="approve(item.id)"
                                    class="px-2.5 py-1 bg-emerald-600 text-white rounded-lg text-xs font-semibold"
                                >
                                    ✅ Setujui
                                </button>
                                <button
                                    v-if="canApprove(item)"
                                    @click="reject(item.id)"
                                    class="px-2.5 py-1 bg-rose-600 text-white rounded-lg text-xs font-semibold"
                                >
                                    ✕ Revisi
                                </button>
                                <button
                                    v-if="item.status === 'approved'"
                                    @click="sendExternal(item.id)"
                                    class="px-2.5 py-1 bg-slate-900 text-white rounded-lg text-xs font-semibold"
                                >
                                    📨 Kirim Eksternal
                                </button>
                                <a
                                    v-if="item.verification_token"
                                    :href="`/verify/${item.verification_token}`"
                                    target="_blank"
                                    class="text-xs text-emerald-700 font-semibold hover:underline"
                                >
                                    QR Verify
                                </a>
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

        <!-- Create Modal -->
        <div v-if="showModal" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-xl w-full max-h-[92vh] overflow-y-auto p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between">
                    <h4 class="font-semibold text-slate-900">Buat / Upload Surat Keluar Baru</h4>
                    <button @click="showModal = false" class="text-xs text-slate-500">Tutup</button>
                </div>

                <!-- Mode Selector -->
                <div class="grid grid-cols-2 gap-2 p-1 bg-sky-50 rounded-xl border border-sky-100">
                    <button
                        type="button"
                        @click="mode = 'upload'"
                        :class="[
                            'py-2 px-3 rounded-lg text-xs font-semibold transition',
                            mode === 'upload' ? 'bg-sky-500 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900',
                        ]"
                    >
                        📎 Upload File Jadi (Word/PDF/TTD)
                    </button>
                    <button
                        type="button"
                        @click="mode = 'template'"
                        :class="[
                            'py-2 px-3 rounded-lg text-xs font-semibold transition',
                            mode === 'template' ? 'bg-sky-500 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900',
                        ]"
                    >
                        📝 Tulis di Aplikasi (Template)
                    </button>
                </div>

                <div class="space-y-3 text-sm">
                    <div class="grid grid-cols-2 gap-3">
                        <div v-if="mode === 'template'">
                            <label class="block text-xs font-medium text-slate-600 mb-1">Template Surat</label>
                            <select v-model="form.template_id" class="w-full px-3 py-2 border rounded-xl">
                                <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option>
                            </select>
                        </div>
                        <div v-else>
                            <label class="block text-xs font-medium text-slate-600 mb-1">No. Surat (Opsional jika sudah bernomor)</label>
                            <input v-model="form.letter_number" class="w-full px-3 py-2 border rounded-xl" placeholder="Otomatis jika dikosongkan" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Sifat Surat</label>
                            <select v-model="form.priority" class="w-full px-3 py-2 border rounded-xl">
                                <option value="biasa">Biasa</option>
                                <option value="penting">Penting</option>
                                <option value="segera">Segera</option>
                                <option value="rahasia">Rahasia</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Penerima (Kontak Eksternal)</label>
                        <select v-model="form.contact_id" class="w-full px-3 py-2 border rounded-xl">
                            <option :value="null">-- Pilih Kontak --</option>
                            <option v-for="c in contacts" :key="c.id" :value="c.id">{{ c.name }} ({{ c.organization || c.email }})</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Perihal *</label>
                        <input v-model="form.subject" class="w-full px-3 py-2 border rounded-xl" placeholder="Balasan Undangan / Surat Tugas..." />
                    </div>

                    <!-- Mode Upload: Word / PDF / Scan TTD & Stempel -->
                    <div v-if="mode === 'upload'" class="space-y-3">
                        <div class="p-3.5 rounded-xl bg-sky-50/70 border border-sky-200 space-y-2">
                            <label class="block text-xs font-semibold text-sky-900">
                                Lampirkan File Surat (PDF hasil ekspor Word, DOCX, atau Scan TTD &amp; Stempel) *
                            </label>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="showScanner = true"
                                    class="px-3 py-1.5 bg-sky-500 text-white rounded-lg text-xs font-semibold"
                                >
                                    📷 Scan Kamera HP (PDF)
                                </button>
                                <input type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" @change="(e) => form.file = e.target.files[0]" class="text-xs" />
                            </div>
                            <p v-if="form.file" class="text-xs text-emerald-700 font-semibold">
                                File terpilih: {{ form.file.name }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Ringkasan / Catatan Pengantar</label>
                            <textarea v-model="form.summary" rows="2" class="w-full px-3 py-2 border rounded-xl" placeholder="Catatan singkat untuk arsip & pengantar WA/Email..."></textarea>
                        </div>
                    </div>

                    <!-- Mode Template -->
                    <div v-else>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Isi Surat *</label>
                        <textarea v-model="form.body_content" rows="4" class="w-full px-3 py-2 border rounded-xl" placeholder="Tuliskan isi naskah surat..."></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button @click="showModal = false" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button @click="save(false)" :disabled="saving" class="px-4 py-2 text-xs font-semibold bg-slate-800 text-white rounded-xl">Simpan Draf</button>
                    <button @click="save(true)" :disabled="saving" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">Simpan & Ajukan Approval</button>
                </div>
            </div>
        </div>

        <MobileScannerModal v-if="showScanner" @close="showScanner = false" @pdf-ready="({ file }) => { form.file = file; showScanner = false; }" />
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import MobileScannerModal from '@/components/MobileScannerModal.vue';
import PaginationBar from '@/components/PaginationBar.vue';

const auth = useAuthStore();
const route = useRoute();

const letters = ref([]);
const paginationMeta = ref(null);
const filters = reactive({ search: '', status: '', page: 1, per_page: 10 });
const templates = ref([]);
const contacts = ref([]);
const showModal = ref(false);
const showScanner = ref(false);
const saving = ref(false);
const mode = ref('upload');

const form = reactive({
    template_id: null,
    contact_id: null,
    parent_letter_id: null,
    letter_number: '',
    priority: 'biasa',
    subject: '',
    summary: '',
    body_content: '',
    file: null,
});

const loadOutgoing = async () => {
    const { data } = await api.get('/outgoing', { params: filters });
    letters.value = data.data;
    paginationMeta.value = data;
};

const resetPageAndLoad = () => {
    filters.page = 1;
    return loadOutgoing();
};

const onPageChange = (page) => {
    filters.page = page;
    loadOutgoing();
};

const onPerPageChange = (perPage) => {
    filters.per_page = perPage;
    filters.page = 1;
    loadOutgoing();
};

const loadAll = async () => {
    const [o, t, c] = await Promise.all([api.get('/outgoing', { params: filters }), api.get('/templates'), api.get('/contacts')]);
    letters.value = o.data.data;
    paginationMeta.value = o.data;
    templates.value = t.data.data;
    contacts.value = c.data.data;
};

const openModal = () => {
    form.template_id = templates.value[0]?.id || null;
    form.parent_letter_id = route.query.reply_to ? Number(route.query.reply_to) : null;
    form.letter_number = '';
    form.subject = '';
    form.summary = '';
    form.body_content = '';
    form.file = null;
    showModal.value = true;
};

const save = async (submitForApproval) => {
    if (!form.subject) {
        alert('Perihal wajib diisi.');
        return;
    }
    if (mode.value === 'upload' && !form.file) {
        alert('Pilih file surat (Word/PDF/Scan) atau gunakan tab Tulis di Aplikasi.');
        return;
    }

    saving.value = true;
    try {
        const fd = new FormData();
        fd.append('subject', form.subject);
        fd.append('priority', form.priority);
        if (form.contact_id) fd.append('contact_id', form.contact_id);
        if (form.parent_letter_id) fd.append('parent_letter_id', form.parent_letter_id);
        if (form.letter_number) fd.append('letter_number', form.letter_number);
        if (form.summary) fd.append('summary', form.summary);
        if (mode.value === 'template') {
            if (form.template_id) fd.append('template_id', form.template_id);
            fd.append('body_content', form.body_content);
        } else if (form.file) {
            fd.append('file', form.file);
        }
        fd.append('submit_for_approval', submitForApproval ? '1' : '0');

        await api.post('/outgoing', fd);
        showModal.value = false;
        await loadAll();
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal menyimpan surat keluar.');
    } finally {
        saving.value = false;
    }
};

const uploadSignedFile = async (id, event) => {
    const file = event.target.files[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file);
    await api.post(`/outgoing/${id}/upload-file`, fd);
    event.target.value = '';
    alert('File surat bertanda tangan / stempel berhasil diunggah.');
    await loadAll();
};

const canApprove = (item) => {
    const pending = (item.approval_steps || []).find((s) => s.status === 'pending');
    if (!pending) return false;
    return pending.approver_id === auth.user?.id || auth.isSuperAdmin;
};

const submitApproval = async (id) => {
    await api.post(`/outgoing/${id}/submit`);
    await loadAll();
};

const approve = async (id) => {
    await api.post(`/outgoing/${id}/approve`);
    await loadAll();
};

const reject = async (id) => {
    const notes = prompt('Masukkan alasan revisi / penolakan:');
    if (!notes) return;
    await api.post(`/outgoing/${id}/reject`, { notes });
    await loadAll();
};

const sendExternal = async (id) => {
    await api.post(`/outgoing/${id}/send-external`);
    alert('Surat resmi telah dikirim ke Email/WA kontak eksternal!');
    await loadAll();
};

const previewPdf = async (id) => {
    const { data } = await api.get(`/outgoing/${id}/signed-url`);
    window.open(data.url, '_blank');
};

onMounted(async () => {
    await loadAll();
    if (route.query.reply_to) {
        openModal();
    }
});
</script>
