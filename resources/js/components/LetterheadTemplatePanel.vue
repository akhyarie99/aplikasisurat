<template>
    <div class="space-y-6">
        <!-- 1. Desain Kop Surat & Footer Global + Live Preview -->
        <div class="bg-white rounded-2xl border border-sky-100 p-4 sm:p-5 shadow-sm space-y-5 min-w-0">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-slate-900">Desain Kop Surat &amp; Footer Dokumen</h3>
                    <p class="text-xs text-slate-500">
                        Atur logo, nama lembaga, alamat, serta desain footer tanda tangan. Masing-masing dapat di-hide / unhide kapan saja.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="saveLetterhead"
                        :disabled="savingHead"
                        class="px-4 py-2 bg-sky-500 hover:bg-sky-600 disabled:opacity-50 text-white rounded-xl text-xs font-semibold shadow-sm transition"
                    >
                        {{ savingHead ? 'Menyimpan...' : 'Simpan Kop & Footer' }}
                    </button>
                    <span v-if="headNotice" class="text-xs text-emerald-700 font-semibold">{{ headNotice }}</span>
                </div>
            </div>

            <div class="grid xl:grid-cols-2 gap-6 items-start">
                <!-- Left: Visual Form Controls -->
                <div class="space-y-4 min-w-0">
                    <!-- Kop Surat Box -->
                    <div class="p-4 rounded-2xl bg-sky-50/60 border border-sky-100 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wide text-sky-900">A. Kop Surat (Header)</span>
                            <div class="flex items-center gap-4 text-xs">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer font-semibold">
                                    <input type="checkbox" v-model="head.show_header" class="rounded text-sky-600" />
                                    <span :class="head.show_header ? 'text-sky-700' : 'text-slate-500'">
                                        {{ head.show_header ? 'Tampil' : 'Disembunyikan (Hide)' }}
                                    </span>
                                </label>
                                <label v-if="head.show_header" class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input type="checkbox" v-model="head.show_logo" class="rounded text-sky-600" />
                                    <span>Tampilkan Logo</span>
                                </label>
                            </div>
                        </div>

                        <div v-if="head.show_header" class="space-y-3 text-xs">
                            <!-- Mode Pilih Jenis Kop -->
                            <div class="grid grid-cols-2 gap-1.5 p-1 bg-white rounded-xl border border-sky-200">
                                <button
                                    type="button"
                                    @click="head.header_mode = 'builder'"
                                    :class="[
                                        'py-1.5 px-2.5 rounded-lg text-[11px] font-semibold transition',
                                        head.header_mode === 'builder' ? 'bg-sky-500 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Susun Kop (Logo + Teks)
                                </button>
                                <button
                                    type="button"
                                    @click="head.header_mode = 'image'"
                                    :class="[
                                        'py-1.5 px-2.5 rounded-lg text-[11px] font-semibold transition',
                                        head.header_mode === 'image' ? 'bg-sky-500 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    Upload Gambar Kop Jadi
                                </button>
                            </div>

                            <!-- Mode Upload Gambar Kop Surat Full Lebar -->
                            <div v-if="head.header_mode === 'image'" class="space-y-3 p-3 bg-white rounded-xl border border-sky-200">
                                <div class="space-y-2">
                                    <label class="block font-semibold text-slate-700">Gambar Desain Kop Surat Utuh (PNG / JPG / WEBP, maks. 4MB)</label>
                                    <div v-if="bannerPreview || head.banner_url" class="border border-slate-200 rounded-xl overflow-hidden bg-slate-50 p-1.5">
                                        <img :src="bannerPreview || head.banner_url" class="w-full h-auto max-h-36 object-contain mx-auto" alt="Preview Kop Surat" />
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <label class="cursor-pointer px-3 py-1.5 bg-sky-500 hover:bg-sky-600 text-white rounded-lg text-[11px] font-semibold">
                                            <span>{{ bannerPreview || head.banner_url ? 'Ganti Gambar Kop' : 'Upload Desain Kop Surat' }}</span>
                                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onBannerFile" />
                                        </label>
                                        <button
                                            v-if="head.banner_url || bannerPreview"
                                            type="button"
                                            @click="clearBanner"
                                            class="px-2.5 py-1.5 bg-white border border-rose-200 text-rose-600 rounded-lg text-[11px] font-semibold"
                                        >
                                            Hapus Gambar Kop
                                        </button>
                                    </div>
                                    <p class="text-[11px] text-slate-500">
                                        Cocok bila instansi sudah mempunyai file kop surat jadi (dari Canva, CorelDraw, Photoshop, atau ekspor Word). Disarankan rasio memanjang selebar kertas A4 (min. lebar 1200px).
                                    </p>
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Garis Bawah Tambahan</label>
                                    <select v-model="head.banner_bottom_border" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl">
                                        <option value="none">Tanpa Garis (Sudah ada di gambar kop)</option>
                                        <option value="double">Tambah Garis Ganda</option>
                                        <option value="solid">Tambah Garis Tunggal</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Mode Susun Kop (Logo + Teks) -->
                            <template v-else>
                                <div v-if="head.show_logo" class="flex flex-wrap items-center gap-3 p-3 bg-white rounded-xl border border-sky-100">
                                    <div class="w-14 h-14 rounded-xl bg-slate-50 border flex items-center justify-center overflow-hidden shrink-0">
                                        <img v-if="logoPreview || head.logo_url" :src="logoPreview || head.logo_url" class="w-full h-full object-contain p-1" alt="Logo Kop" />
                                        <span v-else class="text-[10px] text-slate-400">No Logo</span>
                                    </div>
                                    <div class="flex-1 min-w-[180px] space-y-1.5">
                                        <div class="flex flex-wrap gap-2">
                                            <label class="cursor-pointer px-3 py-1.5 bg-sky-500 hover:bg-sky-600 text-white rounded-lg text-[11px] font-semibold">
                                                <span>Upload Logo Kop (PNG/JPG)</span>
                                                <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onLogoFile" />
                                            </label>
                                            <button
                                                v-if="head.logo_url || logoPreview"
                                                type="button"
                                                @click="clearLogo"
                                                class="px-2.5 py-1.5 bg-white border border-rose-200 text-rose-600 rounded-lg text-[11px] font-semibold"
                                            >
                                                Hapus Logo
                                            </button>
                                        </div>
                                        <p class="text-[11px] text-slate-400">Otomatis memakai logo branding bila belum diunggah khusus.</p>
                                    </div>
                                </div>

                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Baris 1 (Lembaga / Yayasan Induk — opsional)</label>
                                    <input v-model="head.org_parent" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl" placeholder="Contoh: YAYASAN PENDIDIKAN ISLAM DAN SOSIAL (YAPIS) IBNU SINA" />
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Baris 2 (Nama Instansi / Sekolah / Unit Utama) *</label>
                                    <input v-model="head.org_name" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl font-semibold" placeholder="Contoh: KB & TK, SD, SMP ISLAM AL-AZHAR CILACAP" />
                                </div>
                                <div class="grid sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="block font-medium text-slate-600 mb-1">Baris 3 (Alamat &amp; Telepon)</label>
                                        <input v-model="head.address_line" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl" placeholder="Alamat: Jl. Galunggung No.8 Telp. (0282) 532212" />
                                    </div>
                                    <div>
                                        <label class="block font-medium text-slate-600 mb-1">Baris 4 (Email / Website)</label>
                                        <input v-model="head.contact_line" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl" placeholder="E-mail: instansi@domain.go.id" />
                                    </div>
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Garis Pembatas Bawah Kop</label>
                                    <select v-model="head.border_style" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl">
                                        <option value="double">Garis Ganda Tebal-Tipis (Resmi)</option>
                                        <option value="solid">Garis Tunggal</option>
                                        <option value="none">Tanpa Garis</option>
                                    </select>
                                </div>
                            </template>

                            <!-- Pengaturan Tanggal Pojok Kanan Atas & Garis Bawah -->
                            <div class="pt-2 border-t border-sky-100 space-y-2.5">
                                <div class="grid sm:grid-cols-2 gap-2.5 items-end">
                                    <div>
                                        <label class="block font-medium text-slate-600 mb-1">Kota Surat (Pojok Kanan Atas)</label>
                                        <input v-model="head.city" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-xl" placeholder="Contoh: Cilacap" />
                                    </div>
                                    <label class="inline-flex items-center gap-2 py-2 px-3 bg-white border border-sky-200 rounded-xl cursor-pointer">
                                        <input type="checkbox" v-model="head.show_hijri_date" class="rounded text-sky-600" />
                                        <span class="font-medium text-slate-700">Sertakan Tanggal Hijriah (H / M)</span>
                                    </label>
                                </div>
                                <div class="flex flex-wrap gap-3 pt-1">
                                    <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white border border-sky-200 rounded-lg cursor-pointer text-[11px]">
                                        <input type="checkbox" v-model="head.underline_letter_number" class="rounded text-sky-600" />
                                        <span>Garis bawah Nomor Surat</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white border border-sky-200 rounded-lg cursor-pointer text-[11px]">
                                        <input type="checkbox" v-model="head.underline_subject" class="rounded text-sky-600" />
                                        <span>Garis bawah Hal / Perihal</span>
                                    </label>
                                    <label
                                        v-if="head.show_hijri_date"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white border border-sky-200 rounded-lg cursor-pointer text-[11px]"
                                    >
                                        <input type="checkbox" v-model="head.underline_hijri_date" class="rounded text-sky-600" />
                                        <span>Garis bawah Tanggal Hijriah</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Box -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wide text-slate-800">B. Desain Footer &amp; Blok TTD</span>
                            <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-semibold">
                                <input type="checkbox" v-model="head.show_footer" class="rounded text-sky-600" />
                                <span :class="head.show_footer ? 'text-sky-700' : 'text-slate-500'">
                                    {{ head.show_footer ? 'Tampil' : 'Disembunyikan (Hide)' }}
                                </span>
                            </label>
                        </div>

                        <div v-if="head.show_footer" class="space-y-3 text-xs">
                            <div class="grid sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Tata Letak Tanda Tangan</label>
                                    <select v-model="head.footer_align" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl">
                                        <option value="right">Rata Kanan (Standar)</option>
                                        <option value="two_column">Dua Kolom (Kiri &amp; Kanan)</option>
                                        <option value="center">Rata Tengah</option>
                                        <option value="left">Rata Kiri</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Kota &amp; Tanggal</label>
                                    <input v-model="head.footer_place_date" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl" placeholder="Cilacap, {{tanggal}}" />
                                </div>
                            </div>

                            <div class="grid sm:grid-cols-3 gap-2.5">
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Teks Pembuka</label>
                                    <input v-model="head.footer_title" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl" placeholder="Hormat kami," />
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Jabatan Penandatangan</label>
                                    <input v-model="head.footer_signer_role" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl" placeholder="Direktur / Ketua" />
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Nama Penandatangan</label>
                                    <input v-model="head.footer_signer_name" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl" placeholder="(Opsional)" />
                                </div>
                            </div>

                            <div v-if="head.footer_align === 'two_column'" class="grid sm:grid-cols-3 gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200">
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Label Kiri</label>
                                    <input v-model="head.footer_left_title" class="w-full px-2.5 py-1.5 border rounded-lg" placeholder="Mengetahui," />
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Jabatan Kiri</label>
                                    <input v-model="head.footer_left_role" class="w-full px-2.5 py-1.5 border rounded-lg" placeholder="Ketua Yayasan" />
                                </div>
                                <div>
                                    <label class="block font-medium text-slate-600 mb-1">Nama Kiri</label>
                                    <input v-model="head.footer_left_name" class="w-full px-2.5 py-1.5 border rounded-lg" placeholder="(Opsional)" />
                                </div>
                            </div>

                            <div>
                                <label class="block font-medium text-slate-600 mb-1">Catatan Kaki Bawah (Opsional)</label>
                                <input v-model="head.footer_note" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl" placeholder="Contoh: Dokumen ini sah dan diterbitkan secara elektronik." />
                            </div>

                            <div>
                                <label class="block font-medium text-slate-600 mb-1">Posisi QR Verifikasi Elektronik (PDF Final)</label>
                                <select v-model="head.qr_position" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl">
                                    <option value="beside_ttd">Kiri Sejajar Blok TTD (untuk TTD Rata Kanan)</option>
                                    <option value="bottom">Kotak Penuh di Bawah Blok TTD</option>
                                </select>
                                <p class="text-[10px] text-slate-500 mt-1">
                                    Otomatis terbit saat disetujui Pimpinan. Bila TTD 2 kolom / tengah / disembunyikan, QR otomatis tampil di bagian bawah.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Live Paper Preview (XSS-safe reactive markup) -->
                <div class="bg-slate-100 rounded-2xl p-3 sm:p-4 border border-slate-200 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-1 text-[11px] text-slate-500 mb-2.5 px-1">
                        <span class="font-semibold uppercase tracking-wide">Live Preview Kertas A4</span>
                        <span>Otomatis sinkron ke PDF Surat Keluar</span>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 sm:p-8 text-slate-900 text-[11px] leading-relaxed min-h-[380px] sm:min-h-[430px] flex flex-col justify-between overflow-x-auto">
                        <div>
                            <!-- Preview Header -->
                            <template v-if="head.show_header">
                                <div
                                    v-if="head.header_mode === 'image'"
                                    :class="[
                                        'mb-3',
                                        head.banner_bottom_border === 'double' ? 'pb-1.5 border-b-4 border-double border-slate-900' : head.banner_bottom_border === 'solid' ? 'pb-1.5 border-b-2 border-slate-900' : '',
                                    ]"
                                >
                                    <img
                                        v-if="bannerPreview || head.banner_url"
                                        :src="bannerPreview || head.banner_url"
                                        class="w-full h-auto block"
                                        alt="Kop Surat"
                                    />
                                    <div v-else class="py-4 px-3 rounded-lg border border-dashed border-sky-300 bg-sky-50/40 text-center text-[10px] text-slate-500">
                                        Belum ada gambar kop surat diunggah — klik "Upload Desain Kop Surat" di sebelah kiri
                                    </div>
                                </div>
                                <div
                                    v-else
                                    :class="[
                                        'pb-3 mb-3',
                                        head.border_style === 'double' ? 'border-b-4 border-double border-slate-900' : head.border_style === 'solid' ? 'border-b-2 border-slate-900' : '',
                                    ]"
                                >
                                    <div class="flex items-center gap-3">
                                        <div v-if="head.show_logo && (logoPreview || head.logo_url)" class="w-16 h-16 shrink-0 flex items-center justify-center">
                                            <img :src="logoPreview || head.logo_url" class="w-16 h-16 object-contain" alt="Kop" />
                                        </div>
                                        <div class="flex-1 text-center">
                                            <div v-if="head.org_parent" class="text-[11px] font-bold uppercase tracking-wide">{{ head.org_parent }}</div>
                                            <div class="text-sm font-extrabold uppercase tracking-wide mt-0.5">{{ head.org_name || 'NAMA INSTANSI' }}</div>
                                            <div v-if="head.address_line" class="text-[10px] text-slate-700 mt-0.5">{{ head.address_line }}</div>
                                            <div v-if="head.contact_line" class="text-[10px] text-slate-700">{{ head.contact_line }}</div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <div v-else class="mb-4 py-2 px-3 rounded-lg border border-dashed border-slate-300 text-center text-[10px] text-slate-400">
                                Kop Surat disembunyikan (cocok untuk mencetak pada kertas berkop fisik)
                            </div>

                            <!-- Sample Body (Sesuai Format Tata Naskah Resmi) -->
                            <div class="space-y-2.5 text-[11px]">
                                <div class="flex justify-between items-start gap-3">
                                    <table class="border-collapse">
                                        <tbody>
                                            <tr><td class="pr-2">Nomor</td><td class="pr-1.5">:</td><td><span :class="{ underline: head.underline_letter_number }">184.110.800.11.2026</span></td></tr>
                                            <tr><td class="pr-2">Lampiran</td><td class="pr-1.5">:</td><td>-</td></tr>
                                            <tr><td class="pr-2">Hal</td><td class="pr-1.5">:</td><td><strong><span :class="{ underline: head.underline_subject }">Jawaban Surat Permohonan Kunjungan</span></strong></td></tr>
                                        </tbody>
                                    </table>
                                    <div class="text-right shrink-0">
                                        <template v-if="head.show_hijri_date">
                                            <div>{{ previewCityPrefix }}<span :class="{ underline: head.underline_hijri_date }">13 Jumadil Akhir 1448 H</span></div>
                                            <div>23 November 2026 M</div>
                                        </template>
                                        <div v-else>{{ previewCityPrefix }}23 November 2026</div>
                                    </div>
                                </div>
                                <div>
                                    <div>Ykh.</div>
                                    <div class="font-bold">Hj. Sri Hartanti Sachroni, S.S.</div>
                                    <div class="font-bold">Ketua Yayasan Sigma Mutiara Bunda</div>
                                    <div>Di &ndash;</div>
                                    <div class="pl-5">Tempat</div>
                                </div>
                                <p class="text-slate-600">
                                    Dengan hormat / <em>Assalamu`alaikum wr. wb.</em>, contoh naskah isi surat akan tampil di sini sesuai template yang dipilih...
                                </p>
                            </div>
                        </div>

                        <!-- Preview Footer & QR Verifikasi -->
                        <div class="mt-6 space-y-3">
                            <div v-if="head.show_footer">
                                <div v-if="head.footer_align === 'two_column'" class="grid grid-cols-2 gap-4 text-center">
                                    <div>
                                        <div>{{ head.footer_left_title }}</div>
                                        <div class="font-bold">{{ head.footer_left_role }}</div>
                                        <div class="mt-8 font-bold underline">{{ head.footer_left_name || '....................' }}</div>
                                    </div>
                                    <div>
                                        <div v-if="head.footer_place_date">{{ formatPlaceDate(head.footer_place_date) }}</div>
                                        <div>{{ head.footer_title }}</div>
                                        <div class="font-bold">{{ head.footer_signer_role }}</div>
                                        <div class="mt-8 font-bold underline">{{ head.footer_signer_name || '....................' }}</div>
                                    </div>
                                </div>
                                <div v-else-if="head.footer_align === 'right' && head.qr_position === 'beside_ttd'" class="grid grid-cols-12 items-end gap-3">
                                    <div class="col-span-7">
                                        <QrPreviewBadge />
                                    </div>
                                    <div class="col-span-5 text-center">
                                        <div v-if="head.footer_place_date">{{ formatPlaceDate(head.footer_place_date) }}</div>
                                        <div>{{ head.footer_title }}</div>
                                        <div class="font-bold">{{ head.footer_signer_role }}</div>
                                        <div v-if="head.footer_signer_name" class="mt-8 font-bold underline">{{ head.footer_signer_name }}</div>
                                    </div>
                                </div>
                                <div
                                    v-else
                                    :class="head.footer_align === 'left' ? 'text-left' : head.footer_align === 'center' ? 'text-center' : 'text-right'"
                                >
                                    <div v-if="head.footer_place_date">{{ formatPlaceDate(head.footer_place_date) }}</div>
                                    <div>{{ head.footer_title }}</div>
                                    <div class="font-bold">{{ head.footer_signer_role }}</div>
                                    <div v-if="head.footer_signer_name" class="mt-8 font-bold underline">{{ head.footer_signer_name }}</div>
                                </div>
                                <div v-if="head.footer_note" class="mt-4 pt-2 border-t border-slate-200 text-center text-[9px] text-slate-500">
                                    {{ head.footer_note }}
                                </div>
                            </div>
                            <div v-else class="py-2 px-3 rounded-lg border border-dashed border-slate-300 text-center text-[10px] text-slate-400">
                                Footer / Blok TTD disembunyikan
                            </div>

                            <div
                                v-if="!(head.show_footer && head.footer_align === 'right' && head.qr_position === 'beside_ttd')"
                                class="pt-2 border-t border-slate-200"
                            >
                                <QrPreviewBadge />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Manajemen Template Desain Surat -->
        <div class="bg-white rounded-2xl border border-sky-100 p-4 sm:p-5 shadow-sm space-y-4 min-w-0">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="font-semibold text-slate-900">Template Desain Surat (Surat Resmi, Balasan, Undangan, SK)</h3>
                    <p class="text-xs text-slate-500">Sesuaikan struktur teks surat &amp; atur tampil/sembunyi kop maupun footer per template.</p>
                </div>
                <button
                    type="button"
                    @click="openTemplateModal()"
                    class="px-3.5 py-2 bg-sky-500 hover:bg-sky-600 text-white rounded-xl text-xs font-semibold"
                >
                    + Tambah Template Baru
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="uppercase text-slate-500 bg-sky-50/60 border-y border-sky-100">
                        <tr>
                            <th class="py-2.5 px-3">Kode</th>
                            <th class="py-2.5 px-3">Nama Template</th>
                            <th class="py-2.5 px-3">Kop Surat</th>
                            <th class="py-2.5 px-3">Footer / TTD</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="tpl in templates" :key="tpl.id" class="hover:bg-sky-50/30">
                            <td class="py-2.5 px-3 font-mono font-semibold text-sky-700">{{ tpl.code }}</td>
                            <td class="py-2.5 px-3 font-medium text-slate-900">{{ tpl.name }}</td>
                            <td class="py-2.5 px-3">
                                <span :class="tpl.show_header ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'" class="px-2 py-0.5 rounded-full font-semibold">
                                    {{ tpl.show_header ? (tpl.use_global_header ? 'Tampil (Global)' : 'Tampil (Custom)') : 'Hide' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3">
                                <span :class="tpl.show_footer ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'" class="px-2 py-0.5 rounded-full font-semibold">
                                    {{ tpl.show_footer ? (tpl.use_global_footer ? 'Tampil (Global)' : 'Tampil (Custom)') : 'Hide' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3">
                                <span :class="tpl.is_active ? 'bg-sky-50 text-sky-700' : 'bg-rose-50 text-rose-600'" class="px-2 py-0.5 rounded-full font-semibold">
                                    {{ tpl.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-right space-x-2">
                                <button @click="openTemplateModal(tpl)" class="text-sky-600 font-semibold hover:underline">Edit Desain</button>
                                <button @click="deleteTemplate(tpl)" class="text-rose-600 hover:underline">Hapus</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Template Editor Modal -->
        <div v-if="showTplModal" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-3xl w-full max-h-[92vh] overflow-y-auto p-4 sm:p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between">
                    <h4 class="font-semibold text-slate-900">{{ tplForm.id ? 'Edit Template Surat' : 'Tambah Template Surat Baru' }}</h4>
                    <button @click="showTplModal = false" class="text-xs text-slate-500">Tutup</button>
                </div>

                <div class="grid sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-medium text-slate-600 mb-1">Nama Template *</label>
                        <input v-model="tplForm.name" class="w-full px-3 py-2 border rounded-xl" placeholder="Contoh: Surat Keputusan (SK)" />
                    </div>
                    <div>
                        <label class="block font-medium text-slate-600 mb-1">Kode Unik *</label>
                        <input v-model="tplForm.code" class="w-full px-3 py-2 border rounded-xl font-mono uppercase" placeholder="SURAT_KEPUTUSAN" />
                    </div>
                </div>

                <!-- Quick Presets -->
                <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                    <span class="text-slate-500 font-medium">Preset Cepat:</span>
                    <button type="button" @click="applyPreset('resmi')" class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 hover:bg-sky-100 font-semibold">Surat Resmi</button>
                    <button type="button" @click="applyPreset('islami')" class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-semibold">Surat Resmi Islami</button>
                    <button type="button" @click="applyPreset('balasan')" class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 hover:bg-sky-100 font-semibold">Surat Balasan</button>
                    <button type="button" @click="applyPreset('sk')" class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 hover:bg-sky-100 font-semibold">Surat Keputusan (SK)</button>
                </div>

                <!-- Header / Footer Toggles per Template -->
                <div class="grid sm:grid-cols-2 gap-3 p-3 rounded-xl bg-sky-50/60 border border-sky-100 text-xs">
                    <div class="space-y-1.5">
                        <label class="inline-flex items-center gap-2 font-semibold text-slate-800 cursor-pointer">
                            <input type="checkbox" v-model="tplForm.show_header" class="rounded text-sky-600" />
                            <span>Tampilkan Kop Surat</span>
                        </label>
                        <div v-if="tplForm.show_header" class="pl-5">
                            <label class="inline-flex items-center gap-1.5 text-slate-600 cursor-pointer">
                                <input type="checkbox" v-model="tplForm.use_global_header" class="rounded text-sky-600" />
                                <span>Ikuti desain Kop Global di atas</span>
                            </label>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <label class="inline-flex items-center gap-2 font-semibold text-slate-800 cursor-pointer">
                            <input type="checkbox" v-model="tplForm.show_footer" class="rounded text-sky-600" />
                            <span>Tampilkan Footer / TTD</span>
                        </label>
                        <div v-if="tplForm.show_footer" class="pl-5">
                            <label class="inline-flex items-center gap-1.5 text-slate-600 cursor-pointer">
                                <input type="checkbox" v-model="tplForm.use_global_footer" class="rounded text-sky-600" />
                                <span>Ikuti desain Footer Global di atas</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div v-if="tplForm.show_header && !tplForm.use_global_header" class="text-xs">
                    <label class="block font-medium text-slate-600 mb-1">HTML Kop Surat Custom</label>
                    <textarea v-model="tplForm.header_html" rows="3" class="w-full px-3 py-2 border rounded-xl font-mono"></textarea>
                </div>

                <div class="text-xs space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="font-medium text-slate-600">Desain Isi Surat (HTML) *</label>
                        <div class="flex flex-wrap gap-1">
                            <button
                                v-for="ph in placeholders"
                                :key="ph"
                                type="button"
                                @click="insertPlaceholder(ph)"
                                class="px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 font-mono text-[10px] text-slate-700"
                            >
                                + {{ ph }}
                            </button>
                        </div>
                    </div>
                    <RichTextEditor ref="tplEditorRef" v-model="tplForm.body_template" :height="260" />
                </div>

                <div v-if="tplForm.show_footer && !tplForm.use_global_footer" class="text-xs">
                    <label class="block font-medium text-slate-600 mb-1">HTML Footer / Blok TTD Custom</label>
                    <textarea v-model="tplForm.footer_html" rows="3" class="w-full px-3 py-2 border rounded-xl font-mono"></textarea>
                </div>

                <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                    <input type="checkbox" v-model="tplForm.is_active" class="rounded text-sky-600" />
                    <span>Template Aktif (bisa dipilih saat membuat surat keluar / balasan)</span>
                </label>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="showTplModal = false" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button type="button" @click="saveTemplate" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">Simpan Template</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import QrPreviewBadge from '@/components/QrPreviewBadge.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';

const head = reactive({
    show_header: true,
    header_mode: 'builder',
    banner_url: null,
    banner_bottom_border: 'none',
    show_logo: true,
    logo_url: null,
    org_parent: '',
    org_name: '',
    address_line: '',
    contact_line: '',
    city: '',
    show_hijri_date: false,
    underline_letter_number: false,
    underline_subject: false,
    underline_hijri_date: false,
    border_style: 'double',
    show_footer: true,
    footer_align: 'right',
    footer_place_date: '{{tanggal}}',
    footer_title: 'Hormat kami,',
    footer_signer_role: 'Pimpinan Organisasi',
    footer_signer_name: '',
    footer_left_title: 'Mengetahui,',
    footer_left_role: 'Ketua Lembaga',
    footer_left_name: '',
    footer_note: '',
    qr_position: 'beside_ttd',
});

const logoFile = ref(null);
const logoPreview = ref(null);
const removeLogoFlag = ref(false);
const bannerFile = ref(null);
const bannerPreview = ref(null);
const removeBannerFlag = ref(false);
const savingHead = ref(false);
const headNotice = ref('');

const previewCityPrefix = computed(() => {
    const c = (head.city || '').trim();
    if (c) return `${c}, `;
    const fp = (head.footer_place_date || '').trim();
    if (fp.includes(',')) {
        const before = fp.split(',')[0].trim();
        if (before && !before.includes('{{')) return `${before}, `;
    }
    return '';
});

const templates = ref([]);
const tplEditorRef = ref(null);
const showTplModal = ref(false);
const tplForm = reactive({
    id: null,
    name: '',
    code: '',
    header_html: '',
    show_header: true,
    use_global_header: true,
    body_template: '',
    footer_html: '',
    show_footer: true,
    use_global_footer: true,
    is_active: true,
});

const placeholders = [
    '{{nomor_surat}}',
    '{{lampiran}}',
    '{{kota_tanggal_kanan}}',
    '{{tanggal}}',
    '{{tanggal_hijriah}}',
    '{{penerima_blok}}',
    '{{perihal}}',
    '{{isi_surat}}',
];
const formatPlaceDate = (val) => (val || '').replace('{{tanggal}}', '05 Desember 2026');

const formalTopHeader =
    '<table style="width:100%;border-collapse:collapse;margin-bottom:14px;"><tr>' +
    '<td style="width:58%;vertical-align:top;padding:0;"><table style="border-collapse:collapse;width:100%;">' +
    '<tr><td style="width:74px;padding:1px 0;">Nomor</td><td style="width:12px;padding:1px 0;">:</td><td style="padding:1px 0;">{{nomor_surat}}</td></tr>' +
    '<tr><td style="padding:1px 0;">Lampiran</td><td style="padding:1px 0;">:</td><td style="padding:1px 0;">{{lampiran}}</td></tr>' +
    '<tr><td style="padding:1px 0;">Hal</td><td style="padding:1px 0;">:</td><td style="padding:1px 0;"><strong>{{perihal}}</strong></td></tr>' +
    '</table></td>' +
    '<td style="width:42%;vertical-align:top;text-align:right;padding:0;">{{kota_tanggal_kanan}}</td>' +
    '</tr></table>' +
    '<p style="margin:10px 0 14px 0;">Ykh.<br>{{penerima_blok}}<br>Di &ndash;<br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Tempat</p>';

const loadAll = async () => {
    const [hRes, tRes] = await Promise.all([
        api.get('/letterhead'),
        api.get('/templates', { params: { all: 1 } }),
    ]);
    Object.assign(head, hRes.data.data);
    templates.value = tRes.data.data;
};

const onLogoFile = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    logoFile.value = file;
    removeLogoFlag.value = false;
    logoPreview.value = URL.createObjectURL(file);
};

const clearLogo = () => {
    logoFile.value = null;
    logoPreview.value = null;
    head.logo_url = null;
    removeLogoFlag.value = true;
};

const onBannerFile = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    bannerFile.value = file;
    removeBannerFlag.value = false;
    bannerPreview.value = URL.createObjectURL(file);
};

const clearBanner = () => {
    bannerFile.value = null;
    bannerPreview.value = null;
    head.banner_url = null;
    removeBannerFlag.value = true;
};

const saveLetterhead = async () => {
    savingHead.value = true;
    try {
        const fd = new FormData();
        ['header_mode', 'banner_bottom_border', 'org_parent', 'org_name', 'address_line', 'contact_line', 'city', 'border_style', 'footer_align', 'footer_place_date', 'footer_title', 'footer_signer_role', 'footer_signer_name', 'footer_left_title', 'footer_left_role', 'footer_left_name', 'footer_note', 'qr_position'].forEach((k) => {
            fd.append(k, head[k] || '');
        });
        fd.append('show_header', head.show_header ? '1' : '0');
        fd.append('show_logo', head.show_logo ? '1' : '0');
        fd.append('show_hijri_date', head.show_hijri_date ? '1' : '0');
        fd.append('underline_letter_number', head.underline_letter_number ? '1' : '0');
        fd.append('underline_subject', head.underline_subject ? '1' : '0');
        fd.append('underline_hijri_date', head.underline_hijri_date ? '1' : '0');
        fd.append('show_footer', head.show_footer ? '1' : '0');
        if (removeLogoFlag.value) fd.append('remove_logo', '1');
        if (logoFile.value) fd.append('logo', logoFile.value);
        if (removeBannerFlag.value) fd.append('remove_banner', '1');
        if (bannerFile.value) fd.append('banner', bannerFile.value);

        const { data } = await api.post('/letterhead', fd);
        Object.assign(head, data.data);
        logoFile.value = null;
        logoPreview.value = null;
        removeLogoFlag.value = false;
        bannerFile.value = null;
        bannerPreview.value = null;
        removeBannerFlag.value = false;
        headNotice.value = 'Desain Kop & Footer disimpan!';
        setTimeout(() => (headNotice.value = ''), 3000);
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal menyimpan Kop Surat.');
    } finally {
        savingHead.value = false;
    }
};

const openTemplateModal = (tpl = null) => {
    if (tpl) {
        Object.assign(tplForm, {
            id: tpl.id,
            name: tpl.name,
            code: tpl.code,
            header_html: tpl.header_html || '',
            show_header: tpl.show_header ?? true,
            use_global_header: tpl.use_global_header ?? true,
            body_template: tpl.body_template || '',
            footer_html: tpl.footer_html || '',
            show_footer: tpl.show_footer ?? true,
            use_global_footer: tpl.use_global_footer ?? true,
            is_active: tpl.is_active ?? true,
        });
    } else {
        Object.assign(tplForm, {
            id: null,
            name: '',
            code: '',
            header_html: '',
            show_header: true,
            use_global_header: true,
            body_template: formalTopHeader + '<p>Dengan hormat,</p><p>{{isi_surat}}</p><p>Demikian kami sampaikan, atas perhatiannya kami ucapkan terima kasih.</p>',
            footer_html: '',
            show_footer: true,
            use_global_footer: true,
            is_active: true,
        });
    }
    showTplModal.value = true;
};

const applyPreset = (type) => {
    if (type === 'resmi') {
        tplForm.body_template = formalTopHeader + '<p>Dengan hormat,</p><p>{{isi_surat}}</p><p>Demikian surat ini kami sampaikan, atas perhatian dan kerja samanya diucapkan terima kasih.</p>';
    } else if (type === 'islami') {
        tplForm.body_template =
            formalTopHeader +
            '<p><em>Assalamu`alaikum warahmatullahi wabarakatuh.</em></p>' +
            '<p>Segala puji bagi Allah <em>subhanahu wa ta\'ala</em>, Tuhan Yang Maha Menguasai bumi beserta isinya. Semoga kita senantiasa berada dalam bimbingan dan lindungan-Nya. <em>Aamiin.</em> Sholawat dan salam senantiasa tercurah kepada junjungan kita Nabi Muhammad <em>sallallahu alaihi wasallam</em>.</p>' +
            '<p>{{isi_surat}}</p>' +
            '<p>Demikian surat ini kami sampaikan. Atas perhatian dan kerja samanya kami ucapkan terima kasih.</p>' +
            '<p><em>Wassalamu`alaikum warahmatullahi wabarakatuh.</em></p>';
    } else if (type === 'balasan') {
        tplForm.body_template = formalTopHeader + '<p>Dengan hormat,</p><p>{{isi_surat}}</p><p>Demikian surat balasan ini kami sampaikan sebagai tindak lanjut. Terima kasih.</p>';
    } else if (type === 'sk') {
        tplForm.body_template = '<div style="text-align:center;margin-bottom:14px;"><div style="font-size:14px;font-weight:bold;text-decoration:underline;letter-spacing:2px;">SURAT KEPUTUSAN</div><div>Nomor: {{nomor_surat}}</div><p style="margin-top:10px;"><strong>Tentang :</strong><br>{{perihal}}</p></div><div>{{isi_surat}}</div>';
    }
};

const insertPlaceholder = (ph) => {
    tplEditorRef.value?.insertHtml(ph);
};

const saveTemplate = async () => {
    try {
        if (tplForm.id) {
            await api.put(`/templates/${tplForm.id}`, tplForm);
        } else {
            await api.post('/templates', tplForm);
        }
        showTplModal.value = false;
        await loadAll();
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal menyimpan template.');
    }
};

const deleteTemplate = async (tpl) => {
    if (!confirm(`Hapus template "${tpl.name}"?`)) return;
    await api.delete(`/templates/${tpl.id}`);
    await loadAll();
};

onMounted(loadAll);
</script>
