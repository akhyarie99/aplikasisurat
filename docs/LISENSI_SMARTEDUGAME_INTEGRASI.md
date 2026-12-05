# Panduan Integrasi Lisensi Online (`lisensi.smartedugame.com` <-> `aplikasisurat`)

Sistem lisensi di `aplikasisurat` mendukung dua driver (`LICENSE_DRIVER` di `.env`):
- `online`: Terhubung ke server terpusat `https://lisensi.smartedugame.com` (Ed25519 + sinkronisasi berkala + *offline grace period*).
- `offline`: File `storage/app/license.key` RSA-2048 lokal.

---

## Langkah 1 — Update Server Lisensi (`lisensi_renderloopnlive`)

Patch multi-produk tersedia di `docs/lisensi_renderloopnlive-multiproduct.patch`. Patch ini **tidak mengganggu** aplikasi LoopRender yang sudah berjalan (semua paket lama otomatis ber-produk `looprender`, landing `/`, `/beli`, `/trial`, dan upgrade/downgrade LoopRender tetap terpisah).

Jalankan di folder repo `lisensi_renderloopnlive`:

```bash
git apply path/to/lisensi_renderloopnlive-multiproduct.patch
php artisan migrate
npm run build
php artisan license:public-key
```

Catat output Base64 dari `php artisan license:public-key` untuk dimasukkan ke `.env` aplikasi klien.

---

## Langkah 2 — Buat Paket & Terbitkan Key untuk Klien Instansi

1. Login ke panel admin `https://lisensi.smartedugame.com/admin/plans`.
2. Klik **+ Paket Baru**, pilih **Produk**: `aplikasisurat (E-Correspondence)` (misalnya kode `surat-instansi-yearly`, durasi `365` hari, `Jumlah PC: 1` untuk 1 domain/server). Paket ini otomatis **tidak muncul** di landing page LoopRender.
3. Buka menu **Lisensi** (`/admin/licenses`) -> klik **+ Buat Lisensi Manual** -> pilih paket `[aplikasisurat]` tersebut, isi nama instansi & WhatsApp -> klik **Terbitkan**.
4. Catat key yang muncul (`LR-XXXX-XXXX-XXXX-XXXX`).

---

## Langkah 3 — Konfigurasi di Server Klien (`aplikasisurat`)

Isi `.env` di server klien:

```env
APP_ENV=production
APP_URL=https://surat.instansi.go.id

LICENSE_DRIVER=online
LICENSE_ENFORCED=true
LICENSE_ALLOW_LOCALHOST=false
LICENSE_SERVER_URL=https://lisensi.smartedugame.com
LICENSE_PRODUCT=aplikasisurat
LICENSE_ONLINE_PUBLIC_KEY=niJaAt5w/xZ+qaUMwleeqrwe1/+9zkkoVEzDsucqcTI=
LICENSE_REVALIDATE_HOURS=6
```

---

## Langkah 4 — Aktivasi di Aplikasi Klien

1. Login sebagai **Super Admin** di aplikasi surat klien (`https://surat.instansi.go.id`).
2. Buka **Pengaturan Sistem -> Tab Lisensi Server**.
3. Masukkan **License Key** (`LR-XXXX-XXXX-XXXX-XXXX`) -> klik **Aktifkan Lisensi Online**.
4. Aplikasi mengunci aktivasi ke **Machine ID (32-hex)** yang terikat pada kombinasi fingerprint server + domain aktif + IP server. Jika folder/database disalin ke domain atau server lain, token otomatis ditolak (`403`) karena `machine_id` berbeda, dan batas aktivasi di `lisensi.smartedugame.com` mencegah pemakaian ganda.
5. Dari `https://lisensi.smartedugame.com/admin/licenses`, Anda bisa **Extend** (perpanjang), **Revoke** (cabut akses langsung), atau **Reset/Release** jika klien pindah server resmi.
