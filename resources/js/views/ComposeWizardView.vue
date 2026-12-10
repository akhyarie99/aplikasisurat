<template>
    <div class="max-w-lg mx-auto space-y-5">
        <!-- 3-Step Stepper -->
        <div class="bg-white rounded-2xl border border-sky-100 p-4 shadow-sm">
            <div class="flex items-center justify-between px-4">
                <template v-for="(s, idx) in steps" :key="s.num">
                    <div class="flex flex-col items-center gap-1">
                        <div
                            :class="[
                                'w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold transition',
                                step >= s.num ? 'bg-sky-500 text-white shadow-sm shadow-sky-500/30' : 'bg-slate-200 text-slate-500',
                            ]"
                        >
                            {{ s.num }}
                        </div>
                        <span :class="['text-[11px] font-semibold', step >= s.num ? 'text-sky-700' : 'text-slate-400']">{{ s.label }}</span>
                    </div>
                    <div v-if="idx < steps.length - 1" :class="['flex-1 h-0.5 mx-2 -mt-4', step > s.num ? 'bg-sky-400' : 'bg-slate-200']"></div>
                </template>
            </div>
        </div>

        <!-- Step 1: Pilih Jenis Surat -->
        <div v-if="step === 1" class="space-y-3">
            <h3 class="font-bold text-slate-900 text-sm px-1">Pilih Jenis Surat</h3>
            <div class="space-y-2.5">
                <button
                    v-for="opt in letterTypes"
                    :key="opt.id"
                    type="button"
                    @click="selectedType = opt.id"
                    :class="[
                        'w-full flex items-center gap-3.5 p-3.5 rounded-2xl bg-white border text-left transition shadow-sm',
                        selectedType === opt.id ? 'border-sky-500 ring-2 ring-sky-200' : 'border-slate-200 hover:border-sky-300',
                    ]"
                >
                    <div :class="['w-10 h-10 rounded-xl flex items-center justify-center shrink-0', opt.bg]">
                        <component :is="opt.icon" class="w-5 h-5" :class="opt.fg" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="font-semibold text-sm text-slate-900">{{ opt.title }}</div>
                        <div class="text-xs text-slate-500 truncate">{{ opt.desc }}</div>
                    </div>
                    <div
                        :class="[
                            'w-5 h-5 rounded-full border-2 flex items-center justify-center',
                            selectedType === opt.id ? 'border-sky-500' : 'border-slate-300',
                        ]"
                    >
                        <div v-if="selectedType === opt.id" class="w-2.5 h-2.5 rounded-full bg-sky-500"></div>
                    </div>
                </button>
            </div>
            <button
                @click="step = 2"
                class="w-full py-3 rounded-xl bg-sky-500 hover:bg-sky-600 text-white font-semibold text-sm shadow-md shadow-sky-500/20 transition"
            >
                Lanjutkan →
            </button>
        </div>

        <!-- Step 2: Isi Surat -->
        <div v-if="step === 2" class="bg-white rounded-2xl border border-sky-100 p-5 space-y-4 shadow-sm">
            <h3 class="font-bold text-slate-900 text-sm">
                {{ selectedType === 'incoming_scan' ? 'Isi Metadata & Scan Surat Masuk' : 'Isi Naskah Surat Keluar' }}
            </h3>

            <div class="space-y-3 text-sm">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Perihal *</label>
                    <input v-model="form.subject" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl" placeholder="Contoh: Permohonan Koordinasi / Undangan..." />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Sifat Surat</label>
                        <select v-model="form.priority" class="w-full px-3 py-2.5 border border-slate-300 rounded-xl">
                            <option value="biasa">Biasa</option>
                            <option value="penting">Penting</option>
                            <option value="segera">Segera</option>
                            <option value="rahasia">Rahasia</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">{{ selectedType === 'incoming_scan' ? 'Pengirim' : 'Penerima' }}</label>
                        <select v-model="form.contact_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-xl">
                            <option :value="null">-- Pilih Kontak --</option>
                            <option v-for="c in contacts" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        {{
                            selectedType === 'incoming_scan'
                                ? 'No. Surat Asal'
                                : (outgoingMode === 'manual' ? 'Nomor Surat Keluar (Mode Manual) *' : 'Nomor Surat Keluar (Opsional — Otomatis bila kosong)')
                        }}
                    </label>
                    <input
                        v-model="form.letter_number"
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl font-mono"
                        :placeholder="selectedType === 'incoming_scan' ? '005/INSTANSI/XII/2026' : (outgoingMode === 'manual' ? 'Contoh: 184.110.800.11.2026' : 'Kosongkan untuk nomor otomatis')"
                    />
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        {{ selectedType === 'incoming_scan' ? 'Ringkasan Isi' : 'Isi Surat *' }}
                    </label>
                    <textarea v-model="form.content" rows="4" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl" placeholder="Tuliskan ringkasan atau isi lengkap surat..."></textarea>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-medium text-slate-600">
                        {{ selectedType === 'incoming_scan' ? 'Lampiran Scan PDF' : 'Upload File Jadi (Word/PDF/Scan TTD) — Opsional' }}
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            @click="showScanner = true"
                            class="px-3.5 py-2 bg-sky-50 text-sky-700 border border-sky-200 rounded-xl text-xs font-semibold"
                        >
                            📷 Scan Kamera HP
                        </button>
                        <input type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" @change="(e) => form.file = e.target.files[0]" class="text-xs" />
                    </div>
                    <p v-if="form.file" class="text-xs text-emerald-700 font-medium">File: {{ form.file.name }}</p>
                </div>

                <div v-if="selectedType !== 'incoming_scan'" class="flex flex-wrap items-center gap-1.5 pt-1">
                    <span class="text-xs font-medium text-slate-600 mr-1">Notif WA:</span>
                    <button
                        type="button"
                        @click="form.send_wa_notification = true"
                        :class="[
                            'px-3 py-1.5 rounded-xl text-xs font-semibold border transition',
                            form.send_wa_notification
                                ? 'bg-emerald-50 border-emerald-400 text-emerald-800'
                                : 'bg-white border-slate-200 text-slate-500',
                        ]"
                    >
                        🔔 Kirim Notif WA
                    </button>
                    <button
                        type="button"
                        @click="form.send_wa_notification = false"
                        :class="[
                            'px-3 py-1.5 rounded-xl text-xs font-semibold border transition',
                            !form.send_wa_notification
                                ? 'bg-slate-800 border-slate-800 text-white'
                                : 'bg-white border-slate-200 text-slate-500',
                        ]"
                    >
                        🔕 Tidak Kirim WA
                    </button>
                </div>
            </div>

            <div class="flex gap-2 pt-2">
                <button @click="step = 1" class="px-4 py-2.5 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold">← Kembali</button>
                <button @click="step = 3" :disabled="!form.subject" class="flex-1 py-2.5 rounded-xl bg-sky-500 text-white text-sm font-semibold disabled:opacity-50">
                    Lanjut ke Kirim →
                </button>
            </div>
        </div>

        <!-- Step 3: Kirim / Simpan -->
        <div v-if="step === 3" class="bg-white rounded-2xl border border-sky-100 p-5 space-y-4 shadow-sm">
            <h3 class="font-bold text-slate-900 text-sm">Konfirmasi & Kirim</h3>
            <div class="p-4 rounded-xl bg-sky-50/60 border border-sky-100 text-xs space-y-1.5">
                <div><strong>Jenis:</strong> {{ letterTypes.find((t) => t.id === selectedType)?.title }}</div>
                <div><strong>Perihal:</strong> {{ form.subject }}</div>
                <div><strong>Sifat:</strong> <span class="uppercase font-semibold">{{ form.priority }}</span></div>
                <div><strong>Catatan/Isi:</strong> {{ form.content || '-' }}</div>
            </div>

            <div class="flex flex-col gap-2">
                <button
                    @click="submitLetter(true)"
                    :disabled="saving"
                    class="w-full py-3 rounded-xl bg-sky-500 hover:bg-sky-600 text-white font-semibold text-sm shadow-md shadow-sky-500/20"
                >
                    {{ saving ? 'Memproses...' : (selectedType === 'incoming_scan' ? 'Ajukan ke Pimpinan' : 'Simpan & Ajukan Approval') }}
                </button>
                <button
                    @click="submitLetter(false)"
                    :disabled="saving"
                    class="w-full py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs"
                >
                    Simpan sebagai Draf
                </button>
                <button @click="step = 2" class="text-xs text-slate-500 py-1">← Ubah Isi Surat</button>
            </div>
        </div>

        <MobileScannerModal v-if="showScanner" @close="showScanner = false" @pdf-ready="({ file }) => { form.file = file; showScanner = false; }" />
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import MobileScannerModal from '@/components/MobileScannerModal.vue';
import { Camera, FileText, Mail, CalendarCheck2, BarChart2 } from 'lucide-vue-next';

const auth = useAuthStore();
const router = useRouter();

const step = ref(1);
const contacts = ref([]);
const templates = ref([]);
const outgoingMode = ref('auto');
const showScanner = ref(false);
const saving = ref(false);

const canIncoming = computed(() => ['super_admin', 'tu', 'sekretaris'].includes(auth.role));
const selectedType = ref(canIncoming.value ? 'incoming_scan' : 'permohonan');

const steps = [
    { num: 1, label: 'Jenis' },
    { num: 2, label: 'Isi' },
    { num: 3, label: 'Kirim' },
];

const letterTypes = computed(() => {
    const list = [];
    if (canIncoming.value) {
        list.push({ id: 'incoming_scan', title: 'Registrasi / Scan Surat Masuk', desc: 'Foto kamera HP atau upload PDF surat masuk', icon: Camera, bg: 'bg-sky-100', fg: 'text-sky-600' });
    }
    list.push(
        { id: 'permohonan', title: 'Surat Permohonan', desc: 'Izin, pengajuan, permohonan resmi', icon: FileText, bg: 'bg-blue-100', fg: 'text-blue-600' },
        { id: 'informasi', title: 'Surat Informasi', desc: 'Pemberitahuan, pengumuman, edaran', icon: Mail, bg: 'bg-emerald-100', fg: 'text-emerald-600' },
        { id: 'undangan', title: 'Surat Undangan', desc: 'Rapat koordinasi, kegiatan resmi', icon: CalendarCheck2, bg: 'bg-amber-100', fg: 'text-amber-600' },
        { id: 'laporan', title: 'Surat Laporan', desc: 'Laporan kegiatan, pertanggungjawaban', icon: BarChart2, bg: 'bg-purple-100', fg: 'text-purple-600' }
    );
    return list;
});

const form = reactive({
    subject: '',
    letter_number: '',
    priority: 'biasa',
    contact_id: null,
    content: '',
    send_wa_notification: true,
    file: null,
});

const submitLetter = async (submitNow) => {
    saving.value = true;
    try {
        if (selectedType.value === 'incoming_scan') {
            const fd = new FormData();
            fd.append('subject', form.subject);
            fd.append('priority', form.priority);
            if (form.letter_number) fd.append('letter_number', form.letter_number);
            if (form.contact_id) fd.append('contact_id', form.contact_id);
            if (form.content) fd.append('summary', form.content);
            if (form.file) fd.append('file', form.file);

            const { data } = await api.post('/incoming', fd);
            if (submitNow) {
                await api.post(`/incoming/${data.data.id}/submit`);
            }
            router.push('/incoming');
        } else {
            if (submitNow && outgoingMode.value === 'manual' && !String(form.letter_number || '').trim()) {
                alert('Mode penomoran surat keluar diset Manual. Silakan isi Nomor Surat terlebih dahulu.');
                saving.value = false;
                return;
            }
            const tpl = selectedType.value === 'undangan'
                ? templates.value.find((t) => t.code === 'SURAT_UNDANGAN')
                : templates.value[0];

            const fd = new FormData();
            fd.append('subject', form.subject);
            fd.append('priority', form.priority);
            if (form.letter_number) fd.append('letter_number', form.letter_number);
            if (form.contact_id) fd.append('contact_id', form.contact_id);
            if (form.file) {
                fd.append('file', form.file);
                if (form.content) fd.append('summary', form.content);
            } else {
                if (tpl?.id) fd.append('template_id', tpl.id);
                fd.append('body_content', form.content || form.subject);
            }
            fd.append('send_wa_notification', form.send_wa_notification ? '1' : '0');
            fd.append('submit_for_approval', submitNow ? '1' : '0');

            await api.post('/outgoing', fd);
            router.push('/outgoing');
        }
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal menyimpan surat.');
    } finally {
        saving.value = false;
    }
};

onMounted(async () => {
    const [c, t, seqRes] = await Promise.all([
        api.get('/contacts'),
        api.get('/templates'),
        api.get('/agenda-numbers/status').catch(() => ({ data: { data: null } })),
    ]);
    contacts.value = c.data.data;
    templates.value = t.data.data;
    outgoingMode.value = seqRes.data?.data?.outgoing?.mode || 'auto';
});
</script>
