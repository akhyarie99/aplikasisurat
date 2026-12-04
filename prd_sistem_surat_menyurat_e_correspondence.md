# Product Requirements Document (PRD)
## Sistem Manajemen Surat Menyurat, Disposisi, Follow-Up & Analitik (E-Correspondence)

**Versi:** 2.0 (Antigravity Execution-Ready)  
**Tanggal:** 4 Desember 2026  
**Integrasi Kanal:** Email (SMTP/API) & WhatsApp CRM (`https://crm.waresponder.com/api/v1`)  
**Rekomendasi Tech Stack:** Laravel 11+ (Backend API & Queue), Vue 3 + Tailwind CSS (Frontend SPA), MySQL 8 / PostgreSQL 15, Redis (Queue & Cache), S3-Compatible Private Storage (MinIO/R2/S3).

---

## 1. Ringkasan Eksekutif & Tujuan Produk

Aplikasi ini mendigitalisasi seluruh siklus hidup tata naskah dinas/korespondensi organisasi—mulai dari penerimaan & *scan* surat masuk, pengajuan ke pimpinan, disposisi berjenjang, pemantauan status secara *real-time* oleh unit terkait, pelacakan *follow-up*, penerbitan surat keluar ber-QR, hingga analitik kepatuhan SLA (*Service Level Agreement*).

### Target Keberhasilan (KPI)
* **SLA Compliance Rate:** Minimal 90% surat berkategori *Segera* dan *Penting* ditindaklanjuti sebelum tenggat waktu.
* **Zero Bottleneck di Meja Pimpinan:** 100% surat *Segera* mendapat disposisi dalam waktu maksimal 4 jam kerja berkat notifikasi WA interaktif & *Magic Link*.
* **Transparansi Unit:** Menurunkan pertanyaan manual ke TU/Sekretaris sebesar 80% melalui fitur *Tracking Timeline* (ala cek resi) untuk User Unit.
* **Zero Missed Follow-Up:** 100% disposisi aktif dan jadwal *follow-up* terpantau oleh mesin *reminder* otomatis Dual-Channel (WA + Email).
* **Auditability:** 100% perpindahan status, pembacaan (*read receipt*), dan unduhan dokumen tercatat dalam *immutable audit log*.

---

## 2. Aktor, RBAC & Aturan Visibilitas

| Role | Wewenang Utama | Batasan Akses & Visibilitas |
| :--- | :--- | :--- |
| **Super Admin** | Konfigurasi sistem, manajemen user/unit/divisi, pengaturan API WA/Email, aturan SLA, kode klasifikasi, pemantauan *Dead Letter Queue*. | Tidak dapat menghapus atau memodifikasi *audit log*. |
| **Tata Usaha (TU) / Arsiparis** | Registrasi surat masuk, *scan* dokumen (desktop/kamera HP), penentuan **Unit Pemantau**, pengajuan surat ke Pimpinan, penerbitan nomor surat keluar, manajemen kontak eksternal, ekspor buku agenda. | Tidak dapat membuka isi lampiran surat berstatus **Rahasia** setelah diajukan, kecuali diberi izin eksplisit. |
| **Sekretaris Pimpinan** | Membantu memverifikasi kelengkapan surat yang diajukan TU ke Pimpinan, menerima tembusan *reminder* surat yang mengendap di meja Pimpinan, membantu menjadwalkan agenda. | Tidak dapat menandatangani/menyetujui surat keluar atas nama Pimpinan. |
| **Pimpinan / Approver** | Menerima notifikasi pengajuan surat (WA + Email), membaca dokumen via web/WA/Magic Link, membuat disposisi berjenjang, menyetujui (*approve/paraf*) surat keluar, melihat dashboard analitik lintas divisi. | Hanya dapat menyetujui surat sesuai hierarki kewenangannya. |
| **User Unit / PIC Disposisi** | **1) Sebelum Disposisi:** Memantau status surat yang ditujukan/terkait dengan unitnya melalui tampilan *Tracking Timeline*.<br>**2) Setelah Disposisi:** Menerima tugas, memperbarui progres *follow-up*, mengunggah bukti penyelesaian, dan membuat draf surat keluar. | Untuk surat berstatus **Rahasia**, User Unit **tidak** dapat melihatnya di daftar pantauan sebelum disposisi resmi ditujukan langsung kepadanya. |
| **Pihak Eksternal** | Menerima surat keluar resmi (PDF) via Email/WA dan memberikan balasan/konfirmasi. | Tidak memiliki akun login (interaksi via Email/WA). |

---

## 3. Alur Kerja End-to-End (State Machine)

### 3.1. Siklus Hidup Surat Masuk
1. **`draft`**: Petugas TU menginput metadata surat, mengunggah/memfoto hasil *scan* (PDF), dan menandai **Unit Terkait / Pemantau**. Notifikasi ke Pimpinan **belum** dikirim pada tahap ini agar TU bisa memastikan hasil *scan* jelas dan lengkap.
2. **`submitted_to_leader` (Diajukan ke Pimpinan)**: Petugas TU mengklik tombol **"Ajukan ke Pimpinan"**. Sistem otomatis:
   * Mengunci metadata dasar & menerbitkan Nomor Agenda.
   * Mengirim paket notifikasi WA (`document` PDF + `buttons`/Magic Link) dan Email ke Pimpinan.
   * Memunculkan status surat di dashboard pantauan **User Unit Terkait** (kecuali sifat **Rahasia**).
3. **`read_by_leader` (Dibaca Pimpinan)**: Tercatat otomatis (*Read Receipt*) saat Pimpinan membuka tautan Magic Link/halaman detail surat atau menekan tombol konfirmasi di WA.
4. **`disposed` (Didisposisikan)**: Pimpinan mengirim instruksi disposisi ke satu atau beberapa Unit/PIC beserta tenggat waktu (SLA). Sistem langsung mengirim notifikasi WA + Email ke PIC tujuan dan memperbarui *timeline* User Unit.
5. **`in_progress` (Dalam Tindak Lanjut)**: PIC menerima disposisi dan mencatat progres *follow-up* (catatan, persentase, lampiran bukti).
6. **`waiting_verification` (Menunggu Verifikasi)**: PIC menandai tugas selesai dan mengunggah bukti tindak lanjut (opsional jika surat butuh verifikasi Pimpinan/TU).
7. **`completed` (Selesai)**: Tindak lanjut dinyatakan tuntas.
8. **`archived` (Diarsipkan)**: Surat masuk ke repositori arsip statis sesuai jadwal retensi.

---

## 4. Spesifikasi Modul Fungsional

### 4.1. Modul Surat Masuk & Mobile Web-to-PDF Scan
* **Metadata Surat:** Nomor surat asal, tanggal surat, tanggal terima, pengirim (terhubung ke master Kontak), perihal, ringkasan isi, kode klasifikasi, sifat surat (*Biasa, Penting, Segera, Rahasia*), **Unit Terkait / Pemantau** (multi-select), dan target Pimpinan.
* **Penomoran Agenda Otomatis:** Format dapat dikonfigurasi (contoh: `AG-SM/2026/12/0001`), *thread-safe* menggunakan *database transaction/locking*.
* **Fitur Scan Kamera HP (Web-to-PDF):**
  * Petugas TU dapat mengambil foto beberapa halaman surat langsung dari browser HP.
  * Sistem menyediakan *auto-crop/rotate* ringan di sisi klien, menggabungkan banyak foto menjadi 1 file PDF, dan mengompres ukuran file (target < 3 MB) agar cepat terkirim melalui API `crm.waresponder.com`.
* **Aksi Simpan Terpisah:** Tombol **"Simpan Draf"** vs **"Ajukan ke Pimpinan"** (memicu notifikasi instan).

### 4.2. Modul Pantauan Status Surat (Ala Cek Resi untuk User Unit)
* User Unit memiliki menu **"Pantau Surat Unit"** yang menampilkan seluruh surat masuk di mana unitnya ditandai sebagai *Unit Terkait / Pemantau* atau *Penerima Disposisi*.
* **Visual Progress Bar / Tracking Timeline:**
  1. `Diterima & Di-scan TU` — [Tanggal & Jam, Nama Petugas TU]
  2. `Diajukan ke Pimpinan` — [Tanggal & Jam]
  3. `Dibaca Pimpinan` — [Tanggal & Jam *Read Receipt*]
  4. `Didisposisikan ke [Unit/PIC]` — [Tanggal & Jam, Instruksi Ringkas]
  5. `Dalam Tindak Lanjut` — [Persentase Progres Terakhir]
  6. `Selesai` — [Tanggal & Jam Penyelesaian]
* **Aturan Privasi:** Surat dengan sifat **Rahasia** otomatis disembunyikan dari daftar pantauan unit sebelum disposisi resmi turun ke PIC tersebut.

### 4.3. Modul Disposisi Cepat (Web, Magic Link & WhatsApp)
* **Magic Link Pimpinan:** Setiap notifikasi pengajuan surat ke Pimpinan menyertakan *Signed Magic Link* (berlaku 24 jam, *single-purpose* untuk surat terkait). Saat diklik dari HP, Pimpinan langsung masuk ke halaman *preview* PDF + formulir disposisi cepat tanpa perlu login ulang.
* **Disposisi Multi-Penerima & Berjenjang:** Mendukung disposisi paralel (ke beberapa unit sekaligus) maupun berjenjang (*nested disposition*, misal: Direktur → Manajer → Staf).
* **Parameter Disposisi:** Instruksi baku (*Tindak Lanjuti, Telaah & Laporkan, Hadiri/Wakili, Koordinasikan, Arsipkan*), catatan khusus, prioritas, dan **Tenggat Waktu (Due Date / SLA)**.
* **Disposisi Cepat via WA:** Pimpinan dapat merespons tombol/menu WA untuk instruksi standar (misal: *"Teruskan ke Unit Terkait"* atau *"Minta Ringkasan"*).

### 4.4. Modul Manajemen Surat Keluar & Approval Berjenjang
* **Template Dinamis:** Pembuatan surat keluar dari template baku (Kop surat, variabel `{{nomor_surat}}`, `{{tanggal}}`, `{{penerima}}`, `{{perihal}}`) yang otomatis di-render ke PDF.
* **Approval Workflow:** Alur paraf berjenjang (`Draf` → `Review Atasan` → `Paraf TU/Sekretaris` → `Tanda Tangan Pimpinan`). Jika ditolak/revisi, status kembali ke pembuat draf beserta catatan revisi.
* **Penomoran Terkunci & QR Verifikasi:** Nomor surat keluar hanya diterbitkan setelah status *Approved* final agar tidak ada nomor lompat. Setiap PDF final menyematkan **QR Code** ke halaman verifikasi keaslian dokumen publik.
* **Distribusi Langsung:** Kirim PDF final langsung ke Email dan/atau WhatsApp kontak eksternal dari aplikasi.

### 4.5. Modul Follow-Up & Threading Korespondensi
* **Timeline Progres:** Catatan progres kronologis, persentase kemajuan (0–100%), lampiran bukti kerja (notulen, foto, PDF balasan), dan sumber pembaruan (`Web`, `WA Webhook`, `Email`).
* **Penjadwalan Follow-Up:** PIC dapat menetapkan `next_followup_at` (contoh: *"Konfirmasi ulang ke Dinas X tanggal 10 Desember"*).
* **Thread Linking:** Menghubungkan Surat Keluar sebagai balasan dari Surat Masuk tertentu (`parent_letter_id`) agar riwayat korespondensi terbaca utuh dalam satu utas.

### 4.6. Modul Arsip Digital & Pencarian Cepat
* **Pencarian Multi-Kriteria:** Pencarian *full-text* berdasarkan nomor surat, nomor agenda, perihal, pengirim/penerima, catatan disposisi, rentang tanggal, unit, sifat surat, dan status SLA.
* **Manajemen Retensi:** Penandaan masa simpan arsip (Aktif / Inaktif) sesuai kode klasifikasi.

---

## 5. Sistem Notifikasi, Reminder SLA & Integrasi `crm.waresponder.com`

Seluruh pengiriman notifikasi berjalan asinkron melalui **Redis Queue Worker** dan dipicu oleh **Cron Scheduler** (berjalan setiap 15 menit).

### 5.1. Matriks Trigger Notifikasi & Reminder (Dual-Channel)

| Event / Trigger | Penerima | Kanal | Tipe Pesan WA (`crm.waresponder.com`) | Jadwal / Aturan SLA |
| :--- | :--- | :--- | :--- | :--- |
| **Surat Diajukan TU** | Pimpinan | WA + Email | `document` (PDF scan) + `buttons` (Magic Link & Aksi Cepat) | Instan saat klik "Ajukan" |
| **Reminder Meja Pimpinan (Segera)** | Pimpinan + Tembusan Sekretaris | WA + Email | `text` (Pengingat Halus + Magic Link) | Jika belum didisposisi > **4 jam kerja** |
| **Reminder Meja Pimpinan (Biasa)** | Pimpinan + Sekretaris | WA | `text` (Rekap Surat Menunggu Disposisi) | Jika > **1x24 jam** (kirim pukul 08:00 WIB) |
| **Disposisi Baru Turun** | PIC Disposisi + User Unit | WA + Email | `buttons` (maks 3 aksi) + `document` (kecuali Rahasia) | Instan saat Pimpinan simpan disposisi |
| **Reminder SLA PIC (H-3 & H-1)** | PIC Disposisi | WA + Email | `template` / `text` | Pukul 08:30 WIB |
| **Reminder Hari-H (Due Today)** | PIC Disposisi | WA + Email | `buttons` (*Update Progres / Selesai*) | Pukul 08:00 WIB |
| **Overdue & Eskalasi** | PIC + Atasan Pemberi Disposisi | WA + Email | `text` (High Priority Alert) | H+1 & berulang tiap 24 jam kerja |
| **Reminder Follow-Up Terjadwal** | PIC terkait | WA + Email | `text` | Sesuai `next_followup_at` (08:30 WIB) |
| **Permintaan Approval Surat Keluar** | Approver | WA + Email | `document` (draf PDF) + `buttons` (Magic Link Approval) | Instan |
| **Distribusi Surat Keluar Resmi** | Kontak Eksternal | Email + WA | `document` (PDF final ber-QR) | Saat klik "Kirim Surat" |
| **Rekap Harian Pagi** | Grup WA Manajemen / TU | WA Grup | `text` ke JID `@g.us` | Senin–Jumat, 07:30 WIB |

### 5.2. Spesifikasi Teknis API `crm.waresponder.com`

* **Base URL:** `https://crm.waresponder.com/api/v1`
* **Header Wajib:** `X-API-Key: wacrm_xxxx...` & `Content-Type: application/json`
* **Normalisasi Nomor:** Wajib diformat ke awalan `628xxx` (hapus `+`, spasi, strip, ganti awalan `08` menjadi `628`).

#### A. Pengajuan Surat ke Pimpinan (`POST /v1/messages/send`)
Dikirim dalam 2 langkah berurutan (jeda 2 detik):
1. **Kirim PDF Hasil Scan (`type: "document"`):** *(Dilewati jika surat bersifat **Rahasia**)*
   ```json
   {
     "phone": "628111222333",
     "type": "document",
     "url": "https://app.domain.com/files/signed/eyJ0eXAi...?expires=1764860000",
     "filename": "AG-SM-2026-12-014-Undangan.pdf",
     "mimetype": "application/pdf",
     "caption": "📄 Lampiran Surat Masuk: Undangan Rapat Koordinasi (Sifat: Segera)"
   }
   ```
2. **Kirim Ringkasan & Tombol Aksi Cepat (`type: "buttons"`):**
   ```json
   {
     "phone": "628111222333",
     "type": "buttons",
     "body": "📥 *SURAT MASUK MENUNGGU DISPOSISI*\nNo. Agenda: AG-SM/2026/12/014\nPengirim: Dinas Sosial\nPerihal: Undangan Rapat Koordinasi\nUnit Terkait: Bagian Program\n\n👉 Buka & Disposisi Cepat (Magic Link):\nhttps://app.domain.com/m/disp/abc123xyz",
     "footer": "E-Correspondence System",
     "buttons": [
       { "id": "lead_ack_1042", "text": "👀 Sudah Dibaca" },
       { "id": "lead_fwd_1042", "text": "➡️ Teruskan ke Unit" },
       { "id": "lead_arch_1042", "text": "🗄️ Cukup Arsipkan" }
     ]
   }
   ```
   > **Aturan Keamanan Kritis:** File PDF **wajib** disimpan di *private storage* dan dikirim menggunakan *Temporary Signed URL* (masa berlaku 15 menit). Untuk surat berkategori **Rahasia**, sistem **dilarang** mengirim `type: "document"` via WA/Email; kirim hanya `type: "text"` berisi tautan login aplikasi.

#### B. Notifikasi Disposisi ke PIC (`POST /v1/messages/send` — `type: "buttons"`)
```json
{
  "phone": "628123456789",
  "type": "buttons",
  "body": "📌 *DISPOSISI BARU*\nNo. Agenda: AG-SM/2026/12/014\nDari: Direktur Utama\nInstruksi: Hadiri & buat notulen\nTenggat: 07 Des 2026 (15:00 WIB)",
  "footer": "E-Correspondence System",
  "buttons": [
    { "id": "disp_ack_205", "text": "✅ Terima Disposisi" },
    { "id": "disp_done_205", "text": "🏁 Tandai Selesai" },
    { "id": "disp_pdf_205", "text": "📄 Minta File PDF" }
  ]
}
```

#### C. Template Reminder SLA (`POST /v1/messages/send` — `type: "template"`)
```json
{
  "phone": "628123456789",
  "type": "template",
  "template_name": "reminder_sla_surat",
  "template_vars": {
    "nama": "Budi Santoso",
    "no_agenda": "AG-SM/2026/12/014",
    "tenggat": "07 Des 2026"
  }
}
```

#### D. Manajemen Grup WA & Rekap Harian (`GET /v1/groups` & `POST /v1/messages/send`)
* Halaman Pengaturan Admin memanggil `GET /v1/groups` untuk memilih JID grup target (`120363xxxxxxxxxx@g.us`).
* Scheduler mengirim rekap pagi berisi: jumlah surat masuk kemarin, surat menunggu disposisi pimpinan, disposisi jatuh tempo hari ini, dan total *overdue*.

#### E. Sinkronisasi Kontak Eksternal (`GET /v1/contacts` & `POST /v1/contacts`)
* Saat TU menambahkan instansi/kontak baru, sistem mengecek nomor via `GET /v1/contacts?phone=628xxx`.
* Jika belum terdaftar, panggil `POST /v1/contacts` dengan `source: "e-correspondence"` dan simpan `id` balasan ke kolom `wa_crm_contact_id`.

#### F. Webhook Dua Arah (`POST /api/webhooks/waresponder`)
Menerima *event* `message.received`:
```json
{
  "event": "message.received",
  "timestamp": "2026-12-04T10:30:00.000Z",
  "tenant_id": 3,
  "data": {
    "contact": { "id": 42, "name": "Budi", "phone": "628123456789" },
    "message": { "type": "text", "content": "SELESAI #AG-SM/2026/12/014 Sudah dikonfirmasi hadir" },
    "session": "tenant_3_CiUFsuTP"
  }
}
```
**Alur Pemrosesan Webhook:**
1. Simpan *raw payload* ke `wa_webhook_events`, lakukan cek idempotensi (`tenant_id + phone + timestamp + sha256(content)`), lalu kembalikan HTTP `200 OK` instan.
2. Proses bisnis dijalankan di *Queue Worker*:
   * **Aksi Pimpinan:** `lead_ack_{id}` mencatat *read receipt*; `lead_fwd_{id}` otomatis membuat disposisi standar ke Unit Terkait; `lead_arch_{id}` mengubah status ke `archived`.
   * **Aksi PIC:** `disp_ack_{id}` mencatat penerimaan; `disp_done_{id}` atau teks `SELESAI #<no_agenda> <catatan>` menyelesaikan disposisi & mencatat *follow-up*; `disp_pdf_{id}` mengirim ulang PDF (jika bukan Rahasia).
   * **Balasan Eksternal:** Jika nomor pengirim cocok dengan tabel `contacts`, catat pesan ke *timeline follow-up* surat keluar terakhir dan kirim notifikasi ke PIC/TU.
   * **Konfirmasi Visual:** Kirim reaksi `type: "reaction"` (`emoji: "✅"`) jika `message_id` tersedia, atau balasan teks konfirmasi singkat.

### 5.3. Keandalan, Rate Limiting & Quiet Hours
* **Rate Limiting:** Maksimal 15–20 pesan WA/menit per sesi dengan jeda acak (*jitter*) 2–5 detik.
* **Quiet Hours:** Reminder terjadwal non-darurat ditahan antara pukul 18:00–07:00 WIB dan dikirim pukul 07:30 WIB keesokan harinya.
* **Retry & Fallback:** Error `5xx`/timeout di-retry 3x (*exponential backoff*: 1m, 5m, 15m). Jika gagal permanen, catat di *Dead Letter Queue* (`failed`) dan pastikan **Email** tetap terkirim sebagai kanal *fallback*.

---

## 6. Modul Laporan & Analitik

### 6.1. Dashboard Eksekutif
* **KPI Cards:** Total Surat Masuk (bulan ini vs bulan lalu), Total Surat Keluar, Surat Menunggu Disposisi Pimpinan, Disposisi Aktif, Jatuh Tempo Hari Ini, dan Total *Overdue*.
* **SLA Compliance Trend (Line/Bar Chart):** Persentase surat selesai tepat waktu vs terlambat per bulan.
* **Average Turnaround Time (ATT):** Rata-rata durasi (jam kerja) dari `submitted_to_leader` → `disposed` (kecepatan meja pimpinan) dan `disposed` → `completed` (kecepatan eksekusi unit).
* **Bottleneck & Workload per Unit/PIC:** Grafik tumpukan disposisi aktif dan tingkat keterlambatan tertinggi.
* **Distribusi Klasifikasi & Sifat Surat:** Proporsi *Biasa, Penting, Segera, Rahasia*.
* **Log Pengiriman Notifikasi:** Rasio sukses WA & Email serta daftar pesan gagal kirim dengan tombol *Retry*.

### 6.2. Laporan Standar (Ekspor PDF & Excel/CSV)
1. **Buku Agenda Surat Masuk & Surat Keluar** (filter tanggal, unit, klasifikasi, status).
2. **Laporan Kinerja SLA & Disposisi** (per unit/PIC: total tugas, rata-rata waktu respons, rata-rata waktu selesai, jumlah eskalasi).
3. **Aging Report (Follow-Up Terbuka):** Pengelompokan usia surat belum selesai (0–3 hari, 4–7 hari, >7 hari).
4. **Laporan Audit Trail:** Riwayat akses dan unduhan dokumen berkategori *Rahasia*.

---

## 7. Skema Database Inti

| Tabel | Kolom Utama & Indeks |
| :--- | :--- |
| `units` | `id`, `name`, `code` (unique), `parent_id`, `head_user_id`. |
| `users` | `id`, `name`, `email` (unique), `phone` (normalized `628xxx`, index), `password`, `role`, `unit_id`, `is_active`. |
| `contacts` | `id`, `name`, `organization`, `phone` (index), `email`, `wa_crm_contact_id`, `type` (`government`/`vendor`/`partner`/`internal`). |
| `correspondences` | `id`, `type` (`incoming`/`outgoing`), `agenda_number` (unique), `letter_number` (index), `subject` (fulltext), `summary`, `letter_date`, `received_date`, `classification_code`, `priority` (`biasa`/`penting`/`segera`/`rahasia`), `status` (index), `contact_id`, `target_leader_id`, `parent_letter_id`, `file_path`, `submitted_at`, `leader_read_at`, `sla_due_at` (index), `completed_at`, `created_by`. |
| `correspondence_watchers` | `id`, `correspondence_id` (index), `unit_id` (index). *(Menentukan User Unit mana yang berhak memantau status surat sebelum disposisi turun).* |
| `dispositions` | `id`, `correspondence_id` (index), `parent_disposition_id`, `from_user_id`, `to_user_id` (index), `to_unit_id` (index), `instruction_type`, `notes`, `due_at` (index), `read_at`, `acknowledged_at`, `completed_at`, `status` (index), `escalation_level`. |
| `follow_ups` | `id`, `correspondence_id` (index), `disposition_id`, `user_id`, `action_note`, `progress_percent`, `attachment_path`, `next_followup_at` (index), `source` (`web`/`wa_webhook`/`email`), `created_at`. |
| `approval_steps` | `id`, `correspondence_id` (index), `step_order`, `approver_id`, `status` (`pending`/`approved`/`rejected`), `notes`, `acted_at`. |
| `magic_links` | `id`, `token_hash` (unique), `user_id`, `correspondence_id`, `purpose` (`disposition`/`approval`), `expires_at`, `used_at`. |
| `notification_logs` | `id`, `idempotency_key` (unique), `channel` (`wa`/`email`), `recipient`, `event_type`, `correspondence_id`, `payload_json`, `provider_message_id`, `status` (`queued`/`sent`/`failed`), `error_message`, `sent_at`. |
| `wa_webhook_events` | `id`, `event_name`, `tenant_id`, `sender_phone`, `payload_hash` (unique), `raw_payload`, `processed_at`, `processing_status`. |
| `audit_logs` | `id`, `user_id`, `action`, `auditable_type`, `auditable_id`, `old_values`, `new_values`, `ip_address`, `created_at`. |

---

## 8. Spesifikasi REST API Endpoints Inti

* **Auth & Magic Link:** `POST /api/auth/login`, `GET /api/magic/{token}` (auto-login terbatas ke detail surat).
* **Surat Masuk:**
  * `GET /api/incoming` (mendukung filter status, unit, pencarian, dan mode `watching` untuk User Unit).
  * `POST /api/incoming` (simpan draf + upload/merge PDF).
  * `POST /api/incoming/{id}/submit` (ubah ke `submitted_to_leader` & picu notif WA/Email ke Pimpinan).
  * `GET /api/incoming/{id}/timeline` (data *tracking* ala resi).
  * `GET /api/incoming/{id}/signed-url` (buat *temporary signed URL* setelah validasi RBAC).
* **Disposisi & Follow-Up:**
  * `POST /api/incoming/{id}/dispositions` (buat disposisi baru & picu notif ke PIC).
  * `PATCH /api/dispositions/{id}/acknowledge` (tandai diterima).
  * `POST /api/dispositions/{id}/follow-ups` (tambah progres & jadwal *next follow-up*).
* **Surat Keluar & Approval:**
  * `POST /api/outgoing`, `POST /api/outgoing/{id}/approve`, `POST /api/outgoing/{id}/reject`, `POST /api/outgoing/{id}/send-external`.
* **Analitik & Integrasi:**
  * `GET /api/analytics/dashboard`, `GET /api/reports/agenda/export`, `GET /api/integrations/wa/groups`, `POST /api/webhooks/waresponder`.

---

## 9. Kebutuhan Non-Fungsional (NFR)

* **Keamanan:** Enkripsi TLS 1.3; *private bucket* untuk semua dokumen; RBAC ketat sebelum menghasilkan *Signed URL*; proteksi CSRF/XSS/SQLi; validasi token/IP pada endpoint webhook.
* **Performa:** Waktu muat daftar surat < 1,5 detik untuk 100.000+ arsip (*indexed pagination* & *caching* metrik dashboard). Ekspor laporan besar (>5.000 baris) berjalan di *background job*.
* **Reliabilitas:** *Dead Letter Queue* dengan tombol *Manual Retry* di panel Admin; *automated daily backup* database & storage (retensi 30 hari).

---

## 10. Panduan Eksekusi Antigravity (Urutan Build)

1. **Tahap 1 — Fondasi & Database:** Inisialisasi proyek (Laravel + Vue 3 + Tailwind), buat seluruh *migrations*, *models*, *relationships*, *seeders* (Role, Unit, User contoh), dan middleware RBAC.
2. **Tahap 2 — Inti Surat Masuk, Scan & Tracking Unit:** Bangun CRUD Surat Masuk, fitur *mobile multi-photo to PDF*, tombol *Ajukan ke Pimpinan*, `correspondence_watchers`, dan halaman *Tracking Timeline* ala resi.
3. **Tahap 3 — Service WA (`WaResponderService`) & Email:** Implementasikan integrasi `crm.waresponder.com/api/v1` (`sendText`, `sendDocument`, `sendButtons`, `sendTemplate`, `sendReaction`, `getGroups`, `syncContact`), generator *Signed URL*, *Magic Link*, dan Queue Worker dengan *rate limiting*.
4. **Tahap 4 — Disposisi, Follow-Up & Webhook 2 Arah:** Bangun modul Disposisi berjenjang, *Follow-Up*, dan `WaWebhookController` yang idempoten untuk memproses aksi tombol WA & balasan teks.
5. **Tahap 5 — Mesin Scheduler Reminder & Eskalasi:** Buat *scheduled commands* untuk Reminder Meja Pimpinan (4 jam kerja & 24 jam), Reminder SLA PIC (H-3, H-1, Hari-H), Eskalasi *Overdue*, Reminder *Follow-Up*, dan Rekap Harian Grup WA.
6. **Tahap 6 — Surat Keluar, QR Verifikasi & Analitik:** Bangun *Approval Workflow* surat keluar, generator PDF ber-QR, Dashboard Eksekutif, dan ekspor Buku Agenda/Laporan SLA (PDF & Excel).