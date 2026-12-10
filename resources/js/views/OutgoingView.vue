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

            <!-- Outgoing Sequence Tracker Strip -->
            <div
                v-if="outgoingSequence"
                class="mb-4 p-3 rounded-xl bg-sky-50/70 border border-sky-100 flex flex-wrap items-center justify-between gap-2 text-xs"
            >
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <div>
                        <span class="text-slate-500">Nomor Terakhir:</span>
                        <span class="ml-1 font-mono font-bold text-slate-900">
                            {{ outgoingSequence.latest_letter?.number || outgoingSequence.last_formatted || 'Belum terbit bulan ini' }}
                        </span>
                    </div>
                    <div>
                        <span class="text-slate-500">Nomor Otomatis Berikutnya:</span>
                        <span class="ml-1 font-mono font-bold text-sky-700">{{ outgoingSequence.next_preview }}</span>
                    </div>
                </div>
                <router-link
                    v-if="auth.isSuperAdmin || auth.isTu"
                    to="/admin"
                    class="text-sky-700 font-semibold hover:underline"
                >
                    Atur Format &amp; Counter Nomor →
                </router-link>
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
                        <button v-if="canEditOrDelete(item)" @click="openEditModal(item)" class="px-2.5 py-1 bg-amber-50 text-amber-800 border border-amber-200 rounded-lg text-xs font-semibold">✏️ Edit</button>
                        <button v-if="canEditOrDelete(item)" @click="deleteOutgoing(item)" class="px-2.5 py-1 bg-rose-50 text-rose-700 border border-rose-200 rounded-lg text-xs font-semibold">🗑 Hapus</button>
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
                                <span
                                    v-if="item.send_wa_notification === false"
                                    class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-500"
                                >
                                    Tanpa WA
                                </span>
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
                                <button v-if="canEditOrDelete(item)" @click="openEditModal(item)" class="text-xs text-amber-700 font-semibold hover:underline">✏️ Edit</button>
                                <button v-if="canEditOrDelete(item)" @click="deleteOutgoing(item)" class="text-xs text-rose-600 font-semibold hover:underline">🗑 Hapus</button>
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
            <div :class="['bg-white rounded-2xl w-full max-h-[92vh] overflow-y-auto p-6 space-y-4 shadow-xl transition-all', mode === 'template' ? 'max-w-3xl' : 'max-w-xl']">
                <div class="flex items-center justify-between">
                    <h4 class="font-semibold text-slate-900">
                        {{ editingId ? 'Edit Surat Keluar' : 'Buat / Upload Surat Keluar Baru' }}
                    </h4>
                    <button @click="showModal = false" class="text-xs text-slate-500">Tutup</button>
                </div>

                <!-- Live Last & Next Outgoing Number Reminder inside Modal -->
                <div v-if="outgoingSequence" class="p-3 rounded-xl bg-sky-50/70 border border-sky-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                isManualOutgoingMode ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800',
                            ]"
                        >
                            {{ isManualOutgoingMode ? 'Mode Manual' : 'Mode Otomatis' }}
                        </span>
                        <span>
                            <span class="text-slate-600">No. Terakhir:</span>
                            <span class="ml-1 font-mono font-bold text-slate-900">
                                {{ outgoingSequence.latest_letter?.number || outgoingSequence.last_formatted || 'Belum terbit bulan ini' }}
                            </span>
                        </span>
                    </div>
                    <div>
                        <span class="text-slate-600">{{ isManualOutgoingMode ? 'Penomoran:' : 'Otomatis Berikutnya (saat Approved):' }}</span>
                        <span v-if="isManualOutgoingMode" class="ml-1 font-semibold text-amber-800">Sesuai input user (cocok arsip offline)</span>
                        <span v-else class="ml-1 font-mono font-bold text-sky-700">{{ outgoingSequence.next_preview }}</span>
                    </div>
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
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div v-if="mode === 'template'">
                            <label class="block text-xs font-medium text-slate-600 mb-1">Template Surat</label>
                            <select v-model="form.template_id" class="w-full px-3 py-2 border rounded-xl">
                                <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option>
                            </select>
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
                        <label class="block text-xs font-medium text-slate-600 mb-1">
                            {{ isManualOutgoingMode ? 'Nomor Surat (Mode Manual — Wajib diisi sesuai dokumen offline) *' : 'Nomor Surat (Kosongkan agar otomatis saat disetujui, atau isi manual)' }}
                        </label>
                        <input
                            v-model="form.letter_number"
                            class="w-full px-3 py-2 border rounded-xl font-mono"
                            :placeholder="isManualOutgoingMode ? 'Contoh: 184.110.800.11.2026' : (outgoingSequence ? `Otomatis: ${outgoingSequence.next_preview}` : 'Otomatis jika dikosongkan')"
                        />
                        <p v-if="isManualOutgoingMode" class="text-[11px] text-amber-700 mt-1">
                            Nomor yang Anda masukkan akan langsung dicetak pada naskah surat &amp; disinkronkan dengan file offline.
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Penerima (Kontak Eksternal)</label>
                        <select v-model="form.contact_id" class="w-full px-3 py-2 border rounded-xl">
                            <option :value="null">-- Pilih Kontak --</option>
                            <option v-for="c in contacts" :key="c.id" :value="c.id">{{ c.name }} ({{ c.organization || c.email }})</option>
                        </select>
                    </div>

                    <div v-if="mode === 'template'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Tanggal Surat</label>
                            <input v-model="form.letter_date" type="date" class="w-full px-3 py-2 border rounded-xl" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Lampiran</label>
                            <input v-model="form.attachment_note" class="w-full px-3 py-2 border rounded-xl" placeholder="Contoh: 1 Berkas (kosongkan untuk '-')" />
                        </div>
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
                    <div v-else class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl bg-sky-50/70 border border-sky-100 text-xs">
                            <div class="flex flex-wrap gap-4">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer font-medium text-slate-700">
                                    <input type="checkbox" v-model="form.show_header" class="rounded text-sky-600" />
                                    <span>Tampilkan Kop Surat</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer font-medium text-slate-700">
                                    <input type="checkbox" v-model="form.show_footer" class="rounded text-sky-600" />
                                    <span>Tampilkan Footer / TTD</span>
                                </label>
                            </div>
                            <button
                                type="button"
                                @click="showDraftPreview = !showDraftPreview"
                                class="text-sky-700 font-semibold hover:underline"
                            >
                                {{ showDraftPreview ? 'Sembunyikan Preview' : '👁 Preview Desain' }}
                            </button>
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="block text-xs font-medium text-slate-600">Isi Surat (Editor Visual Ala Word) *</label>
                                <div class="flex flex-wrap gap-1.5 text-[11px]">
                                    <button
                                        type="button"
                                        @click="insertColonTable"
                                        class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium"
                                    >
                                        + Tabel Titik Dua (:)
                                    </button>
                                    <button
                                        type="button"
                                        @click="insertSkStructure"
                                        class="px-2 py-0.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 font-semibold"
                                    >
                                        + Struktur Surat Keputusan (SK)
                                    </button>
                                </div>
                            </div>
                            <RichTextEditor
                                ref="bodyEditorRef"
                                v-model="form.body_content"
                                :height="320"
                                placeholder="Ketik naskah surat, atur spasi paragraf, rata kanan-kiri, atau sisipkan tabel tanpa garis..."
                            />
                        </div>

                        <!-- Live Mini Preview (XSS-safe reactive) -->
                        <div v-if="showDraftPreview && letterheadCfg" class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-[11px] space-y-3">
                            <template v-if="form.show_header">
                                <div v-if="letterheadCfg.header_mode === 'image' && letterheadCfg.banner_url" class="pb-1">
                                    <img :src="letterheadCfg.banner_url" class="w-full h-auto block" alt="Kop Surat" />
                                </div>
                                <div v-else class="border-b-2 border-slate-800 pb-2 flex items-center gap-3">
                                    <img v-if="letterheadCfg.show_logo && letterheadCfg.logo_url" :src="letterheadCfg.logo_url" class="w-10 h-10 object-contain" alt="Kop" />
                                    <div class="flex-1 text-center">
                                        <div v-if="letterheadCfg.org_parent" class="font-bold uppercase text-[10px]">{{ letterheadCfg.org_parent }}</div>
                                        <div class="font-extrabold uppercase text-xs">{{ letterheadCfg.org_name }}</div>
                                        <div v-if="letterheadCfg.address_line" class="text-[9px] text-slate-600">{{ letterheadCfg.address_line }}</div>
                                    </div>
                                </div>
                            </template>
                            <div class="space-y-1.5">
                                <div class="flex justify-between items-start gap-3">
                                    <div>
                                        <div><strong>Nomor:</strong> {{ form.letter_number || '[Otomatis saat disetujui]' }}</div>
                                        <div><strong>Lampiran:</strong> {{ form.attachment_note || '-' }}</div>
                                        <div><strong>Hal:</strong> {{ form.subject || '-' }}</div>
                                    </div>
                                    <div class="text-right shrink-0 text-slate-700">{{ previewTopDate }}</div>
                                </div>
                                <div>Yth. <strong>{{ selectedContactLabel }}</strong></div>
                                <p class="pt-1 text-slate-600 italic">[Naskah isi diformat sesuai editor visual Word di atas]</p>
                            </div>
                            <div
                                v-if="form.show_footer && (letterheadCfg.footer_align || 'right') === 'right' && (letterheadCfg.qr_position || 'beside_ttd') === 'beside_ttd'"
                                class="pt-3 grid grid-cols-12 items-end gap-2"
                            >
                                <div class="col-span-7">
                                    <QrPreviewBadge compact :letter-number="form.letter_number" />
                                </div>
                                <div class="col-span-5 text-center">
                                    <div>{{ letterheadCfg.footer_title || 'Hormat kami,' }}</div>
                                    <div class="font-bold">{{ letterheadCfg.footer_signer_role }}</div>
                                    <div v-if="letterheadCfg.footer_signer_name" class="mt-4 font-bold underline">{{ letterheadCfg.footer_signer_name }}</div>
                                </div>
                            </div>
                            <template v-else>
                                <div v-if="form.show_footer" class="pt-2 text-right">
                                    <div>{{ letterheadCfg.footer_title || 'Hormat kami,' }}</div>
                                    <div class="font-bold">{{ letterheadCfg.footer_signer_role }}</div>
                                    <div v-if="letterheadCfg.footer_signer_name" class="mt-4 font-bold underline">{{ letterheadCfg.footer_signer_name }}</div>
                                </div>
                                <div class="pt-2 border-t border-slate-200">
                                    <QrPreviewBadge compact :letter-number="form.letter_number" />
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-3 border-t border-slate-100">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-xs font-medium text-slate-600 mr-1">Notif WA:</span>
                        <button
                            type="button"
                            @click="form.send_wa_notification = true"
                            :class="[
                                'px-3 py-1.5 rounded-xl text-xs font-semibold border transition',
                                form.send_wa_notification
                                    ? 'bg-emerald-50 border-emerald-400 text-emerald-800 shadow-sm'
                                    : 'bg-white border-slate-200 text-slate-500 hover:text-slate-700',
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
                                    ? 'bg-slate-800 border-slate-800 text-white shadow-sm'
                                    : 'bg-white border-slate-200 text-slate-500 hover:text-slate-700',
                            ]"
                        >
                            🔕 Tidak Kirim WA
                        </button>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button @click="showModal = false" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                        <button @click="save(false)" :disabled="saving" class="px-4 py-2 text-xs font-semibold bg-slate-800 text-white rounded-xl">
                            {{ editingId ? 'Simpan Perubahan' : 'Simpan Draf' }}
                        </button>
                        <button
                            v-if="!editingId || ['draft', 'rejected'].includes(editingStatus)"
                            @click="save(true)"
                            :disabled="saving"
                            class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl"
                        >
                            {{ editingId ? 'Simpan & Ajukan Ulang Approval' : 'Simpan & Ajukan Approval' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <MobileScannerModal v-if="showScanner" @close="showScanner = false" @pdf-ready="({ file }) => { form.file = file; showScanner = false; }" />
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import MobileScannerModal from '@/components/MobileScannerModal.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import QrPreviewBadge from '@/components/QrPreviewBadge.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';

const auth = useAuthStore();
const route = useRoute();

const letters = ref([]);
const paginationMeta = ref(null);
const filters = reactive({ search: '', status: '', page: 1, per_page: 10 });
const templates = ref([]);
const contacts = ref([]);
const letterheadCfg = ref(null);
const outgoingSequence = ref(null);
const bodyEditorRef = ref(null);
const showModal = ref(false);
const editingId = ref(null);
const editingStatus = ref('draft');
const hydratingEdit = ref(false);
const showDraftPreview = ref(false);
const showScanner = ref(false);
const saving = ref(false);
const mode = ref('upload');

const todayIso = () => new Date().toISOString().slice(0, 10);

const form = reactive({
    template_id: null,
    contact_id: null,
    parent_letter_id: null,
    letter_number: '',
    letter_date: todayIso(),
    attachment_note: '',
    priority: 'biasa',
    subject: '',
    summary: '',
    body_content: '',
    show_header: true,
    show_footer: true,
    send_wa_notification: true,
    file: null,
});

const previewTopDate = computed(() => {
    const dt = form.letter_date ? new Date(`${form.letter_date}T00:00:00`) : new Date();
    const formatted = Number.isNaN(dt.getTime())
        ? ''
        : dt.toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' });
    const city = (letterheadCfg.value?.city || '').trim();
    return city ? `${city}, ${formatted}` : formatted;
});

const isManualOutgoingMode = computed(() => outgoingSequence.value?.mode === 'manual');

const selectedContactLabel = computed(() => {
    const c = contacts.value.find((item) => item.id === form.contact_id);
    return c ? (c.organization || c.name) : 'Pihak Terkait';
});

watch(
    () => form.template_id,
    (newId) => {
        if (hydratingEdit.value) return;
        const tpl = templates.value.find((t) => t.id === newId);
        if (tpl && letterheadCfg.value) {
            form.show_header = Boolean(letterheadCfg.value.show_header) && Boolean(tpl.show_header ?? true);
            form.show_footer = Boolean(letterheadCfg.value.show_footer) && Boolean(tpl.show_footer ?? true);
        }
    }
);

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
    const [o, t, c, lh, seqRes] = await Promise.all([
        api.get('/outgoing', { params: filters }),
        api.get('/templates'),
        api.get('/contacts'),
        api.get('/letterhead'),
        api.get('/agenda-numbers/status').catch(() => ({ data: { data: null } })),
    ]);
    letters.value = o.data.data;
    paginationMeta.value = o.data;
    templates.value = t.data.data;
    contacts.value = c.data.data;
    letterheadCfg.value = lh.data.data;
    outgoingSequence.value = seqRes.data?.data?.outgoing || null;
};

const canEditOrDelete = (item) => {
    const canManage = ['super_admin', 'tu', 'sekretaris', 'pimpinan'].includes(auth.role) || item.created_by === auth.user?.id;
    if (!canManage) return false;
    const finalized = ['approved', 'sent', 'archived'].includes(item.status);
    return !finalized || auth.isSuperAdmin;
};

const openModal = async (replyToId = null) => {
    editingId.value = null;
    editingStatus.value = 'draft';
    const replyTpl = templates.value.find((t) => t.code === 'SURAT_BALASAN') || templates.value[0];
    const defaultTpl = templates.value[0];

    form.template_id = (replyToId ? replyTpl?.id : defaultTpl?.id) || null;
    form.parent_letter_id = replyToId ? Number(replyToId) : null;
    form.letter_number = '';
    form.letter_date = todayIso();
    form.attachment_note = '';
    form.subject = '';
    form.summary = '';
    form.body_content = '';
    form.contact_id = null;
    form.send_wa_notification = true;
    form.file = null;
    showDraftPreview.value = false;

    const chosenTpl = templates.value.find((t) => t.id === form.template_id);
    form.show_header = (letterheadCfg.value?.show_header ?? true) && (chosenTpl?.show_header ?? true);
    form.show_footer = (letterheadCfg.value?.show_footer ?? true) && (chosenTpl?.show_footer ?? true);

    if (replyToId) {
        mode.value = 'template';
        showDraftPreview.value = true;
        try {
            const { data } = await api.get(`/incoming/${replyToId}`);
            const parent = data.data;
            if (parent) {
                form.contact_id = parent.contact_id || null;
                form.subject = `Balasan: ${parent.subject}`;
                const refNo = parent.letter_number || parent.agenda_number || '-';
                const escapeHtml = (str) => String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                form.body_content = `<p>Menindaklanjuti surat nomor <strong>${escapeHtml(refNo)}</strong> perihal &ldquo;<em>${escapeHtml(parent.subject)}</em>&rdquo;, bersama ini kami sampaikan bahwa ...</p>`;
            }
        } catch {
            // fallback to blank reply fields if parent fetch fails
        }
    }

    showModal.value = true;
};

const openEditModal = async (item) => {
    hydratingEdit.value = true;
    try {
        const { data } = await api.get(`/outgoing/${item.id}`);
        const letter = data.data;
        editingId.value = letter.id;
        editingStatus.value = letter.status;
        mode.value = letter.file_path && letter.file_path.includes('/uploaded-') && !letter.body_content ? 'upload' : 'template';

        form.template_id = letter.template_id || templates.value[0]?.id || null;
        form.contact_id = letter.contact_id || null;
        form.parent_letter_id = letter.parent_letter_id || null;
        form.letter_number = letter.letter_number || '';
        form.letter_date = letter.letter_date ? String(letter.letter_date).slice(0, 10) : todayIso();
        form.attachment_note = '';
        form.priority = letter.priority || 'biasa';
        form.subject = letter.subject || '';
        form.summary = letter.summary || '';
        form.body_content = letter.body_content || letter.summary || '';
        form.show_header = letter.show_header !== null && letter.show_header !== undefined
            ? Boolean(letter.show_header)
            : Boolean(letterheadCfg.value?.show_header ?? true);
        form.show_footer = letter.show_footer !== null && letter.show_footer !== undefined
            ? Boolean(letter.show_footer)
            : Boolean(letterheadCfg.value?.show_footer ?? true);
        form.send_wa_notification = letter.send_wa_notification !== undefined ? Boolean(letter.send_wa_notification) : true;
        form.file = null;
        showDraftPreview.value = false;
        showModal.value = true;
    } finally {
        setTimeout(() => {
            hydratingEdit.value = false;
        }, 0);
    }
};

const deleteOutgoing = async (item) => {
    if (!confirm(`Yakin hapus surat keluar "${item.subject}"?\nDraf file dan langkah approval akan dihapus permanen.`)) return;
    try {
        await api.delete(`/outgoing/${item.id}`);
        await loadAll();
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal menghapus surat keluar.');
    }
};

const save = async (submitForApproval) => {
    if (!form.subject) {
        alert('Perihal wajib diisi.');
        return;
    }
    if (submitForApproval && isManualOutgoingMode.value && !String(form.letter_number || '').trim()) {
        alert('Mode penomoran surat keluar diset Manual. Silakan isi Nomor Surat sesuai arsip/file offline terlebih dahulu.');
        return;
    }
    if (!editingId.value && mode.value === 'upload' && !form.file) {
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
        if (form.letter_date) fd.append('letter_date', form.letter_date);
        if (form.attachment_note) fd.append('attachment_note', form.attachment_note);
        if (form.summary) fd.append('summary', form.summary);
        if (mode.value === 'template') {
            if (form.template_id) fd.append('template_id', form.template_id);
            fd.append('body_content', form.body_content);
            fd.append('body_is_html', '1');
            fd.append('show_header', form.show_header ? '1' : '0');
            fd.append('show_footer', form.show_footer ? '1' : '0');
        } else if (form.file) {
            fd.append('file', form.file);
        }
        fd.append('send_wa_notification', form.send_wa_notification ? '1' : '0');
        fd.append('submit_for_approval', submitForApproval ? '1' : '0');

        if (editingId.value) {
            fd.append('_method', 'PUT');
            await api.post(`/outgoing/${editingId.value}`, fd);
        } else {
            await api.post('/outgoing', fd);
        }
        showModal.value = false;
        editingId.value = null;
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

const insertColonTable = () => {
    const snippet =
        '<table border="0" style="width:100%;border-collapse:collapse;"><tbody>' +
        '<tr><td style="width:155px;">Nama</td><td style="width:14px;">:</td><td>...</td></tr>' +
        '<tr><td style="width:155px;">Jabatan</td><td style="width:14px;">:</td><td>...</td></tr>' +
        '</tbody></table><p></p>';
    bodyEditorRef.value?.insertHtml(snippet);
};

const insertSkStructure = () => {
    const skTpl = templates.value.find((t) => t.code === 'SURAT_KEPUTUSAN');
    if (skTpl) {
        form.template_id = skTpl.id;
    }
    form.body_content =
        '<table border="0" style="width:100%;border-collapse:collapse;"><tbody>' +
        '<tr><td style="width:120px;">Menimbang</td><td style="width:14px;">:</td><td><ol style="margin:0;padding-left:18px;"><li>Demi tercapainya visi dan misi lembaga;</li><li>Demi kelancaran operasional dan tata kelola organisasi.</li></ol></td></tr>' +
        '<tr><td style="padding-top:6px;">Mengingat</td><td style="padding-top:6px;">:</td><td style="padding-top:6px;">Anggaran Dasar dan Peraturan Kepegawaian yang berlaku.</td></tr>' +
        '<tr><td style="padding-top:6px;">Memperhatikan</td><td style="padding-top:6px;">:</td><td style="padding-top:6px;">Hasil rapat pimpinan tanggal ...</td></tr>' +
        '</tbody></table>' +
        '<p style="text-align:center;margin:14px 0 8px 0;"><strong>MEMUTUSKAN :</strong></p>' +
        '<table border="0" style="width:100%;border-collapse:collapse;"><tbody>' +
        '<tr><td style="width:120px;"><strong>MENETAPKAN</strong></td><td style="width:14px;">:</td><td></td></tr>' +
        '<tr><td style="padding-top:6px;">PERTAMA</td><td style="padding-top:6px;">:</td><td style="padding-top:6px;">Mengangkat Pegawai Tetap atas nama:' +
        '<table border="0" style="width:100%;border-collapse:collapse;margin-top:6px;"><tbody>' +
        '<tr><td style="width:170px;">1. Nama</td><td style="width:14px;">:</td><td><strong>...</strong></td></tr>' +
        '<tr><td>2. Tempat, Tgl Lahir</td><td>:</td><td>...</td></tr>' +
        '<tr><td>3. NIP / NIY</td><td>:</td><td>...</td></tr>' +
        '<tr><td>4. Jabatan / Unit</td><td>:</td><td>...</td></tr>' +
        '</tbody></table></td></tr>' +
        '<tr><td style="padding-top:8px;">KEDUA</td><td style="padding-top:8px;">:</td><td style="padding-top:8px;">Surat Keputusan ini berlaku terhitung mulai tanggal <strong>...</strong> dengan ketentuan apabila di kemudian hari terdapat kekeliruan akan diperbaiki sebagaimana mestinya.</td></tr>' +
        '</tbody></table>';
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
        await openModal(route.query.reply_to);
    }
});
</script>
