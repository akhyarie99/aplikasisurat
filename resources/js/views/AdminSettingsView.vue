<template>
    <div class="space-y-6">
        <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                @click="activeTab = tab.id"
                :class="[
                    'px-3.5 py-2 rounded-lg text-xs font-semibold transition',
                    activeTab === tab.id ? 'bg-sky-500 text-white shadow-sm' : 'bg-white border border-slate-200 text-slate-700 hover:bg-sky-50',
                ]"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- Branding & Logo Settings (Super Admin) -->
        <div v-if="activeTab === 'branding' && auth.isSuperAdmin" class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm space-y-5">
            <div>
                <h3 class="font-semibold text-slate-900">Pengaturan Logo & Identitas Instansi</h3>
                <p class="text-xs text-slate-500">Logo, nama instansi, dan tagline akan tampil otomatis di header mobile, sidebar desktop, dan halaman login.</p>
            </div>

            <div class="flex flex-wrap items-center gap-4 p-4 rounded-2xl bg-sky-50/70 border border-sky-100">
                <div class="w-16 h-16 rounded-2xl bg-white border border-sky-200 flex items-center justify-center overflow-hidden shadow-sm">
                    <img v-if="logoPreview || branding.logoUrl" :src="logoPreview || branding.logoUrl" alt="Logo Preview" class="w-full h-full object-contain p-1.5" />
                    <span v-else class="font-bold text-sky-600 text-xl">EC</span>
                </div>
                <div class="space-y-2 flex-1 min-w-[200px]">
                    <div class="flex flex-wrap gap-2">
                        <label class="cursor-pointer px-3.5 py-2 bg-sky-500 hover:bg-sky-600 text-white rounded-xl text-xs font-semibold">
                            <span>Upload Logo Baru (PNG/JPG/WEBP)</span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onLogoSelect" />
                        </label>
                        <button
                            v-if="branding.logoUrl"
                            type="button"
                            @click="removeLogo"
                            class="px-3.5 py-2 bg-white border border-rose-200 text-rose-600 rounded-xl text-xs font-semibold hover:bg-rose-50"
                        >
                            Reset Default
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-500">Rekomendasi: rasio 1:1 (persegi), maksimal 2 MB.</p>
                </div>
            </div>

            <div class="grid sm:grid-cols-2 gap-4 text-sm">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Nama Instansi / Aplikasi *</label>
                    <input v-model="brandForm.org_name" class="w-full px-3.5 py-2 border rounded-xl" placeholder="Contoh: Sekretariat Daerah / PT Maju" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Tagline</label>
                    <input v-model="brandForm.org_tagline" class="w-full px-3.5 py-2 border rounded-xl" placeholder="Mudah, Cepat dan Terpercaya" />
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button @click="saveBranding" class="px-4 py-2 bg-sky-500 hover:bg-sky-600 text-white rounded-xl text-xs font-semibold">
                    Simpan Logo & Identitas
                </button>
                <span v-if="brandNotice" class="text-xs text-emerald-600 font-medium">{{ brandNotice }}</span>
            </div>
        </div>

        <!-- Units & Users (Super Admin) -->
        <div v-if="activeTab === 'users' && auth.isSuperAdmin" class="grid lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm space-y-4">
                <h3 class="font-semibold text-slate-900">Manajemen Unit / Divisi</h3>
                <div class="flex gap-2">
                    <input v-model="newUnit.code" placeholder="Kode (cth: HUMAS)" class="w-28 px-3 py-1.5 border rounded-xl text-xs" />
                    <input v-model="newUnit.name" placeholder="Nama Unit" class="flex-1 px-3 py-1.5 border rounded-xl text-xs" />
                    <button @click="createUnit" class="px-3 py-1.5 bg-sky-500 hover:bg-sky-600 text-white rounded-xl text-xs font-semibold">Tambah</button>
                </div>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="u in units" :key="u.id" class="py-2.5 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="font-mono text-xs bg-sky-50 text-sky-700 px-1.5 py-0.5 rounded mr-2">{{ u.code }}</span>
                            <span class="font-medium text-slate-800">{{ u.name }}</span>
                            <div class="text-[11px] text-slate-500 mt-0.5">Kepala: {{ u.head_user?.name || '-' }}</div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button @click="openEditUnit(u)" class="px-2 py-1 text-xs font-medium text-sky-600 hover:bg-sky-50 rounded-lg">Edit</button>
                            <button @click="deleteUnit(u)" class="px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">Hapus</button>
                        </div>
                    </li>
                </ul>
            </div>

            <div class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm space-y-4">
                <h3 class="font-semibold text-slate-900">Manajemen Pengguna & RBAC</h3>
                <form @submit.prevent="createUser" autocomplete="off" class="space-y-2.5">
                    <div class="grid grid-cols-2 gap-2">
                        <input v-model="newUser.name" autocomplete="off" placeholder="Nama Lengkap" class="px-3 py-1.5 border rounded-xl text-xs" />
                        <input v-model="newUser.email" autocomplete="new-email" type="email" placeholder="Email" class="px-3 py-1.5 border rounded-xl text-xs" />
                        <input v-model="newUser.phone" autocomplete="off" name="wa_phone" placeholder="No. WA (08xxx / 628xxx)" class="px-3 py-1.5 border rounded-xl text-xs" />
                        <input v-model="newUser.password" autocomplete="new-password" type="password" placeholder="Password min 8" class="px-3 py-1.5 border rounded-xl text-xs" />
                        <select v-model="newUser.role" class="px-3 py-1.5 border rounded-xl text-xs">
                            <option value="tu">Tata Usaha</option>
                            <option value="sekretaris">Sekretaris</option>
                            <option value="pimpinan">Pimpinan</option>
                            <option value="unit_user">User Unit</option>
                            <option value="super_admin">Super Admin</option>
                        </select>
                        <select v-model="newUser.unit_id" class="px-3 py-1.5 border rounded-xl text-xs">
                            <option :value="null">-- Pilih Unit --</option>
                            <option v-for="u in units" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select>
                    </div>
                    <button type="submit" class="px-3 py-1.5 bg-sky-500 hover:bg-sky-600 text-white rounded-xl text-xs font-semibold">Tambah User</button>
                </form>
                <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 text-xs">
                    <div v-for="usr in users" :key="usr.id" class="py-2.5 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold text-slate-800 flex items-center gap-1.5">
                                <span class="truncate">{{ usr.name }}</span>
                                <span v-if="!usr.is_active" class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px]">Nonaktif</span>
                            </div>
                            <div class="text-slate-500 truncate">{{ usr.email }} · {{ usr.phone || '-' }}</div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 font-medium">{{ usr.role }}</span>
                            <button @click="openEditUser(usr)" class="px-2 py-1 text-xs font-medium text-sky-600 hover:bg-sky-50 rounded-lg">Edit</button>
                            <button
                                v-if="usr.id !== auth.user?.id"
                                @click="deleteUser(usr)"
                                class="px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Settings & WA CRM -->
        <div v-if="activeTab === 'settings' && auth.isSuperAdmin" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <h3 class="font-semibold text-slate-900">Konfigurasi Integrasi WA CRM & Sistem</h3>
            <div class="grid md:grid-cols-2 gap-4 text-sm">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Base URL WA CRM</label>
                    <input v-model="settings.wa_crm_base_url" class="w-full px-3 py-2 border rounded-lg text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">X-API-Key WA CRM</label>
                    <input v-model="settings.wa_crm_api_key" placeholder="wacrm_xxxx..." class="w-full px-3 py-2 border rounded-lg text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Format Penomoran Agenda Masuk</label>
                    <input v-model="settings.agenda_format_incoming" class="w-full px-3 py-2 border rounded-lg text-sm font-mono" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Format Penomoran Surat Keluar</label>
                    <input v-model="settings.agenda_format_outgoing" class="w-full px-3 py-2 border rounded-lg text-sm font-mono" />
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 mb-1">Grup WA Rekap Harian (@g.us)</label>
                    <div class="flex gap-2">
                        <input v-model="settings.wa_crm_daily_group_jid" placeholder="120363xxxxxxxxxx@g.us" class="flex-1 px-3 py-2 border rounded-lg text-sm font-mono" />
                        <button @click="fetchWaGroups" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 rounded-lg text-xs font-semibold">Ambil Daftar Grup WA</button>
                    </div>
                    <div v-if="waGroups.length" class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="g in waGroups"
                            :key="g.jid || g.id"
                            @click="settings.wa_crm_daily_group_jid = g.jid || g.id"
                            class="px-2 py-1 rounded bg-emerald-50 text-emerald-700 text-xs border border-emerald-200"
                        >
                            {{ g.name || g.subject }} ({{ g.jid || g.id }})
                        </button>
                    </div>
                </div>
            </div>
            <button @click="saveSettings" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-xs font-semibold">Simpan Pengaturan</button>
            <span v-if="savedNotice" class="ml-3 text-xs text-emerald-600 font-medium">{{ savedNotice }}</span>
        </div>

        <!-- Classification Codes -->
        <div v-if="activeTab === 'classifications'" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <h3 class="font-semibold text-slate-900">Kode Klasifikasi & Jadwal Retensi</h3>
            <div v-if="auth.isSuperAdmin" class="flex flex-wrap gap-2">
                <input v-model="newClass.code" placeholder="Kode (cth: 005)" class="w-24 px-3 py-1.5 border rounded-lg text-xs" />
                <input v-model="newClass.name" placeholder="Nama Klasifikasi" class="flex-1 px-3 py-1.5 border rounded-lg text-xs" />
                <input v-model.number="newClass.retention_active_years" type="number" placeholder="Aktif (thn)" class="w-24 px-3 py-1.5 border rounded-lg text-xs" />
                <input v-model.number="newClass.retention_inactive_years" type="number" placeholder="Inaktif (thn)" class="w-24 px-3 py-1.5 border rounded-lg text-xs" />
                <button @click="createClassification" class="px-3 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-semibold">Tambah</button>
            </div>
            <div class="flex flex-wrap gap-2 items-center">
                <input
                    v-model="classFilters.search"
                    @input="classFilters.page = 1; loadClassifications()"
                    placeholder="Cari kode / nama klasifikasi..."
                    class="flex-1 min-w-[200px] px-3 py-1.5 border border-sky-200 rounded-lg text-xs"
                />
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 bg-slate-50 border-y">
                        <tr>
                            <th class="py-2 px-3">Kode</th>
                            <th class="py-2 px-3">Klasifikasi</th>
                            <th class="py-2 px-3">Retensi Aktif</th>
                            <th class="py-2 px-3">Retensi Inaktif</th>
                            <th v-if="auth.isSuperAdmin" class="py-2 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="c in classifications" :key="c.id">
                            <td class="py-2 px-3 font-mono font-semibold">{{ c.code }}</td>
                            <td class="py-2 px-3">{{ c.name }}</td>
                            <td class="py-2 px-3">{{ c.retention_active_years }} tahun</td>
                            <td class="py-2 px-3">{{ c.retention_inactive_years }} tahun</td>
                            <td v-if="auth.isSuperAdmin" class="py-2 px-3 text-right space-x-2">
                                <button @click="openEditClass(c)" class="text-xs text-sky-600 hover:underline">Edit</button>
                                <button @click="deleteClassification(c)" class="text-xs text-rose-600 hover:underline">Hapus</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationBar
                :meta="classMeta"
                :per-page-options="[10, 15, 25, 50]"
                @update:page="(p) => { classFilters.page = p; loadClassifications(); }"
                @update:per-page="(pp) => { classFilters.per_page = pp; classFilters.page = 1; loadClassifications(); }"
            />
        </div>

        <!-- Dead Letter Queue & Notification Logs -->
        <div v-if="activeTab === 'notifications' && auth.isSuperAdmin" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold text-slate-900">Log Notifikasi & Dead Letter Queue (DLQ)</h3>
                <button @click="loadNotifications" class="px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium">Muat Ulang</button>
            </div>
            <div class="flex flex-wrap gap-2">
                <input
                    v-model="notifFilters.search"
                    @input="notifFilters.page = 1; loadNotifications()"
                    placeholder="Cari tujuan, event, atau pesan error..."
                    class="flex-1 min-w-[200px] px-3 py-1.5 border border-sky-200 rounded-lg text-xs"
                />
                <select v-model="notifFilters.channel" @change="notifFilters.page = 1; loadNotifications()" class="px-3 py-1.5 border border-sky-200 rounded-lg text-xs">
                    <option value="">Semua Kanal</option>
                    <option value="wa">WhatsApp</option>
                    <option value="email">Email</option>
                </select>
                <select v-model="notifFilters.status" @change="notifFilters.page = 1; loadNotifications()" class="px-3 py-1.5 border border-sky-200 rounded-lg text-xs">
                    <option value="">Semua Status</option>
                    <option value="sent">Sent</option>
                    <option value="queued">Queued</option>
                    <option value="failed">Failed</option>
                </select>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="uppercase text-slate-500 bg-slate-50 border-y">
                        <tr>
                            <th class="py-2 px-3">Waktu</th>
                            <th class="py-2 px-3">Kanal</th>
                            <th class="py-2 px-3">Tujuan</th>
                            <th class="py-2 px-3">Event</th>
                            <th class="py-2 px-3">Status</th>
                            <th class="py-2 px-3">Error</th>
                            <th class="py-2 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="n in notifications" :key="n.id">
                            <td class="py-2 px-3">{{ formatDate(n.created_at) }}</td>
                            <td class="py-2 px-3 uppercase font-semibold">{{ n.channel }}</td>
                            <td class="py-2 px-3 font-mono">{{ n.recipient }}</td>
                            <td class="py-2 px-3">{{ n.event_type }}</td>
                            <td class="py-2 px-3">
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full font-semibold',
                                        n.status === 'sent' ? 'bg-emerald-50 text-emerald-700' : n.status === 'failed' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700',
                                    ]"
                                >
                                    {{ n.status }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-rose-600 max-w-xs truncate">{{ n.error_message || '-' }}</td>
                            <td class="py-2 px-3 text-right">
                                <button
                                    v-if="n.status === 'failed'"
                                    @click="retryNotification(n.id)"
                                    class="px-2.5 py-1 bg-indigo-600 text-white rounded text-xs"
                                >
                                    Retry
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationBar
                :meta="notifMeta"
                :per-page-options="[10, 15, 25, 50]"
                @update:page="(p) => { notifFilters.page = p; loadNotifications(); }"
                @update:per-page="(pp) => { notifFilters.per_page = pp; notifFilters.page = 1; loadNotifications(); }"
            />
        </div>

        <!-- License & Server Lock (Super Admin) -->
        <div v-if="activeTab === 'license' && auth.isSuperAdmin" class="bg-white rounded-2xl border border-sky-100 p-5 shadow-sm space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="font-semibold text-slate-900">Lisensi Domain &amp; Penguncian Server</h3>
                    <p class="text-xs text-slate-500">
                        <template v-if="licenseInfo?.driver === 'online'">
                            Terhubung ke Server Lisensi Terpusat (<span class="font-mono text-sky-700">{{ licenseInfo.server_url }}</span>) dengan tanda tangan Ed25519.
                        </template>
                        <template v-else>
                            Aplikasi dikunci dengan tanda tangan kriptografi RSA-2048 terhadap domain, IP, dan fingerprint server.
                        </template>
                    </p>
                </div>
                <span
                    v-if="licenseInfo"
                    :class="licenseInfo.valid ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
                    class="px-3 py-1 rounded-full text-xs font-bold uppercase"
                >
                    {{ licenseInfo.valid ? 'LISENSI VALID' : 'LISENSI TIDAK VALID' }}
                </span>
            </div>

            <div v-if="licenseInfo" class="grid sm:grid-cols-2 gap-3 text-xs bg-sky-50/70 border border-sky-100 rounded-2xl p-4">
                <div><strong>Driver Lisensi:</strong> <span class="font-mono uppercase">{{ licenseInfo.driver || 'offline' }}</span> <span v-if="licenseInfo.product" class="text-slate-500">({{ licenseInfo.product }})</span></div>
                <div><strong>Mode Penegakan:</strong> {{ licenseInfo.enforced ? 'Ketat (Production)' : 'Dev / Lokal' }}</div>
                <div><strong>Domain Aktif:</strong> <span class="font-mono">{{ licenseInfo.current_host }}</span></div>
                <div><strong>Hostname / IP Server:</strong> <span class="font-mono">{{ licenseInfo.server?.hostname }} ({{ licenseInfo.server?.server_ip }})</span></div>
                <div class="sm:col-span-2"><strong>Keterangan:</strong> {{ licenseInfo.reason }}</div>
                <div v-if="licenseInfo.server?.machine_id" class="sm:col-span-2">
                    <strong>Machine ID (32-hex untuk Server Lisensi Online):</strong>
                    <div class="mt-1 p-2 rounded-lg bg-white border border-sky-200 font-mono text-[11px] text-sky-700 break-all">
                        {{ licenseInfo.server.machine_id }}
                    </div>
                </div>
                <div class="sm:col-span-2">
                    <strong>Server Fingerprint ID:</strong>
                    <div class="mt-1 p-2 rounded-lg bg-white border border-sky-200 font-mono text-[11px] text-sky-700 break-all">
                        {{ licenseInfo.server?.fingerprint }}
                    </div>
                </div>
                <template v-if="licenseInfo.payload">
                    <div><strong>Klien Terdaftar:</strong> {{ licenseInfo.payload.client }} <span v-if="licenseInfo.payload.public_id" class="font-mono text-slate-500">({{ licenseInfo.payload.public_id }})</span></div>
                    <div><strong>Berlaku Hingga:</strong> {{ licenseInfo.payload.expires_at }} <span v-if="licenseInfo.payload.plan" class="uppercase text-sky-700 font-semibold">[{{ licenseInfo.payload.plan }}]</span></div>
                    <div v-if="licenseInfo.payload.last_validated_at"><strong>Sinkron Terakhir:</strong> {{ licenseInfo.payload.last_validated_at }}</div>
                    <div v-if="licenseInfo.payload.grace_until"><strong>Batas Grace Offline:</strong> {{ licenseInfo.payload.grace_until }}</div>
                    <div class="sm:col-span-2"><strong>Domain Terdaftar:</strong> <span class="font-mono">{{ (licenseInfo.payload.allowed_domains || []).join(', ') || '*' }}</span></div>
                </template>
            </div>

            <!-- Online Activation Form -->
            <div v-if="licenseInfo?.driver === 'online'" class="space-y-3 text-sm border border-sky-100 rounded-2xl p-4 bg-slate-50/50">
                <label class="block text-xs font-semibold text-slate-700">Aktivasi Online via License Key (<code>lisensi.smartedugame.com</code>)</label>
                <input
                    v-model="licenseKeyInput"
                    type="text"
                    placeholder="Contoh: LR-ABCD-EFGH-JKLM-NPQR"
                    class="w-full px-3 py-2 border border-slate-200 rounded-xl font-mono text-xs uppercase bg-white"
                />
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        @click="activateOnlineLicense"
                        :disabled="licenseBusy || !licenseKeyInput.trim()"
                        class="px-4 py-2 bg-sky-500 hover:bg-sky-600 disabled:opacity-50 text-white rounded-xl text-xs font-semibold"
                    >
                        {{ licenseBusy ? 'Memproses...' : 'Aktifkan Lisensi Online' }}
                    </button>
                    <button
                        @click="syncOnlineLicense"
                        :disabled="licenseBusy"
                        class="px-3 py-2 bg-white hover:bg-sky-50 border border-sky-200 text-sky-700 rounded-xl text-xs font-semibold"
                    >
                        Sinkronkan Sekarang
                    </button>
                    <button
                        v-if="licenseInfo?.payload"
                        @click="deactivateOnlineLicense"
                        :disabled="licenseBusy"
                        class="px-3 py-2 bg-white hover:bg-rose-50 border border-rose-200 text-rose-600 rounded-xl text-xs font-semibold"
                    >
                        Lepas Aktivasi
                    </button>
                    <span v-if="licenseNotice" class="text-xs text-emerald-700 font-medium">{{ licenseNotice }}</span>
                </div>
            </div>

            <!-- Offline License File Form -->
            <div v-else class="space-y-2 text-sm">
                <label class="block text-xs font-medium text-slate-600">Aktivasi / Perbarui File Lisensi (<code>license.key</code>)</label>
                <div class="flex flex-wrap gap-2 items-center">
                    <input type="file" accept=".key,.json,.txt" @change="onLicenseFile" class="text-xs" />
                </div>
                <textarea v-model="licenseText" rows="3" placeholder="Atau tempel isi file license.key JSON di sini..." class="w-full px-3 py-2 border rounded-xl font-mono text-xs"></textarea>
                <div class="flex items-center gap-3">
                    <button @click="activateLicense" class="px-4 py-2 bg-sky-500 hover:bg-sky-600 text-white rounded-xl text-xs font-semibold">
                        Aktifkan Lisensi
                    </button>
                    <span v-if="licenseNotice" class="text-xs text-emerald-700 font-medium">{{ licenseNotice }}</span>
                </div>
            </div>
        </div>

        <!-- Immutable Audit Logs -->
        <div v-if="activeTab === 'audit'" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="font-semibold text-slate-900">Immutable Audit Trail</h3>
                    <p class="text-xs text-slate-500">Log bersifat append-only (tidak dapat diubah atau dihapus oleh siapa pun termasuk Super Admin).</p>
                </div>
                <div class="flex items-center gap-2">
                    <input
                        v-model="auditFilters.search"
                        @input="auditFilters.page = 1; loadAuditLogs()"
                        placeholder="Cari aktor, aksi, atau IP..."
                        class="px-3 py-1.5 border border-sky-200 rounded-lg text-xs"
                    />
                    <button @click="loadAuditLogs" class="px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium">Refresh</button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="uppercase text-slate-500 bg-slate-50 border-y">
                        <tr>
                            <th class="py-2 px-3">Waktu</th>
                            <th class="py-2 px-3">Aktor</th>
                            <th class="py-2 px-3">Aksi</th>
                            <th class="py-2 px-3">Entitas</th>
                            <th class="py-2 px-3">IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="log in auditLogs" :key="log.id">
                            <td class="py-2 px-3 whitespace-nowrap">{{ formatDate(log.created_at) }}</td>
                            <td class="py-2 px-3">{{ log.user?.name || 'System/Webhook' }}</td>
                            <td class="py-2 px-3 font-mono text-indigo-700">{{ log.action }}</td>
                            <td class="py-2 px-3">{{ log.auditable_type.split('\\').pop() }} #{{ log.auditable_id }}</td>
                            <td class="py-2 px-3 font-mono">{{ log.ip_address || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationBar
                :meta="auditMeta"
                :per-page-options="[10, 15, 25, 50]"
                @update:page="(p) => { auditFilters.page = p; loadAuditLogs(); }"
                @update:per-page="(pp) => { auditFilters.per_page = pp; auditFilters.page = 1; loadAuditLogs(); }"
            />
        </div>
        <!-- Edit Unit Modal -->
        <div v-if="editingUnit" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-xl">
                <h4 class="font-semibold text-slate-900">Edit Unit / Divisi</h4>
                <div class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Kode Unit *</label>
                        <input v-model="editingUnit.code" class="w-full px-3 py-2 border rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Nama Unit *</label>
                        <input v-model="editingUnit.name" class="w-full px-3 py-2 border rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Kepala Unit / PIC Utama</label>
                        <select v-model="editingUnit.head_user_id" class="w-full px-3 py-2 border rounded-xl">
                            <option :value="null">-- Pilih Kepala Unit --</option>
                            <option v-for="usr in users" :key="usr.id" :value="usr.id">{{ usr.name }} ({{ usr.role }})</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button @click="editingUnit = null" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button @click="saveEditUnit" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">Simpan Perubahan</button>
                </div>
            </div>
        </div>

        <!-- Edit User Modal -->
        <div v-if="editingUser" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-xl">
                <h4 class="font-semibold text-slate-900">Edit Pengguna & RBAC</h4>
                <div class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Nama Lengkap *</label>
                        <input v-model="editingUser.name" class="w-full px-3 py-2 border rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Email *</label>
                        <input v-model="editingUser.email" type="email" class="w-full px-3 py-2 border rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">No. WhatsApp (628xxx)</label>
                        <input v-model="editingUser.phone" class="w-full px-3 py-2 border rounded-xl" placeholder="08xxx / 628xxx" />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Role</label>
                            <select v-model="editingUser.role" class="w-full px-3 py-2 border rounded-xl">
                                <option value="tu">Tata Usaha</option>
                                <option value="sekretaris">Sekretaris</option>
                                <option value="pimpinan">Pimpinan</option>
                                <option value="unit_user">User Unit</option>
                                <option value="super_admin">Super Admin</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Unit</label>
                            <select v-model="editingUser.unit_id" class="w-full px-3 py-2 border rounded-xl">
                                <option :value="null">-- Pilih Unit --</option>
                                <option v-for="u in units" :key="u.id" :value="u.id">{{ u.name }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Password Baru (kosongkan jika tidak diubah)</label>
                        <input v-model="editingUser.password" type="password" class="w-full px-3 py-2 border rounded-xl" placeholder="Min. 8 karakter" />
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input type="checkbox" v-model="editingUser.is_active" class="rounded" />
                        <span>Akun Aktif</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2">
                    <button @click="editingUser = null" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button @click="saveEditUser" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">Simpan Perubahan</button>
                </div>
            </div>
        </div>

        <!-- Edit Classification Modal -->
        <div v-if="editingClass" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-xl">
                <h4 class="font-semibold text-slate-900">Edit Kode Klasifikasi</h4>
                <div class="space-y-3 text-sm">
                    <input v-model="editingClass.code" placeholder="Kode" class="w-full px-3 py-2 border rounded-xl" />
                    <input v-model="editingClass.name" placeholder="Nama Klasifikasi" class="w-full px-3 py-2 border rounded-xl" />
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs text-slate-600 mb-1">Retensi Aktif (thn)</label>
                            <input v-model.number="editingClass.retention_active_years" type="number" class="w-full px-3 py-2 border rounded-xl" />
                        </div>
                        <div>
                            <label class="block text-xs text-slate-600 mb-1">Retensi Inaktif (thn)</label>
                            <input v-model.number="editingClass.retention_inactive_years" type="number" class="w-full px-3 py-2 border rounded-xl" />
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button @click="editingClass = null" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button @click="saveEditClass" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">Simpan</button>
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

const auth = useAuthStore();
const branding = useBrandingStore();
const activeTab = ref(auth.isSuperAdmin ? 'branding' : 'audit');

const brandForm = reactive({ org_name: '', org_tagline: '', logo: null });
const logoPreview = ref(null);
const brandNotice = ref('');

const onLogoSelect = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    brandForm.logo = file;
    logoPreview.value = URL.createObjectURL(file);
};

const saveBranding = async () => {
    const fd = new FormData();
    fd.append('org_name', brandForm.org_name || 'E-Correspondence');
    fd.append('org_tagline', brandForm.org_tagline || '');
    if (brandForm.logo) fd.append('logo', brandForm.logo);

    await branding.updateBranding(fd);
    brandForm.logo = null;
    logoPreview.value = null;
    brandNotice.value = 'Logo & Identitas tersimpan!';
    setTimeout(() => (brandNotice.value = ''), 2500);
};

const removeLogo = async () => {
    await branding.resetLogo();
    logoPreview.value = null;
    brandNotice.value = 'Logo dikembalikan ke default.';
    setTimeout(() => (brandNotice.value = ''), 2500);
};

const tabs = computed(() => {
    const list = [];
    if (auth.isSuperAdmin) {
        list.push({ id: 'branding', label: 'Logo & Identitas' });
        list.push({ id: 'users', label: 'Unit & Pengguna' });
        list.push({ id: 'settings', label: 'API WA & Sistem' });
        list.push({ id: 'notifications', label: 'DLQ & Log Notifikasi' });
        list.push({ id: 'license', label: 'Lisensi Server' });
    }
    list.push({ id: 'classifications', label: 'Kode Klasifikasi' });
    list.push({ id: 'audit', label: 'Audit Trail' });
    return list;
});

const units = ref([]);
const users = ref([]);
const classifications = ref([]);
const classMeta = ref(null);
const classFilters = reactive({ search: '', page: 1, per_page: 10 });
const auditLogs = ref([]);
const auditMeta = ref(null);
const auditFilters = reactive({ search: '', page: 1, per_page: 15 });
const notifications = ref([]);
const notifMeta = ref(null);
const notifFilters = reactive({ search: '', channel: '', status: '', page: 1, per_page: 15 });
const waGroups = ref([]);
const settings = reactive({});
const savedNotice = ref('');
const licenseInfo = ref(null);
const licenseText = ref('');
const licenseKeyInput = ref('');
const licenseNotice = ref('');
const licenseBusy = ref(false);

const newUnit = reactive({ code: '', name: '' });
const newUser = reactive({ name: '', email: '', phone: '', password: '', role: 'unit_user', unit_id: null });
const newClass = reactive({ code: '', name: '', retention_active_years: 2, retention_inactive_years: 5 });

const editingUnit = ref(null);
const editingUser = ref(null);
const editingClass = ref(null);

const openEditUnit = (u) => {
    editingUnit.value = { id: u.id, code: u.code, name: u.name, head_user_id: u.head_user_id, parent_id: u.parent_id };
};
const saveEditUnit = async () => {
    await api.put(`/units/${editingUnit.value.id}`, editingUnit.value);
    editingUnit.value = null;
    await loadBase();
};
const deleteUnit = async (u) => {
    if (!confirm(`Hapus unit "${u.name}" (${u.code})?`)) return;
    await api.delete(`/units/${u.id}`);
    await loadBase();
};

const openEditUser = (usr) => {
    editingUser.value = {
        id: usr.id,
        name: usr.name,
        email: usr.email,
        phone: usr.phone || '',
        role: usr.role,
        unit_id: usr.unit_id,
        is_active: Boolean(usr.is_active),
        password: '',
    };
};
const saveEditUser = async () => {
    try {
        await api.put(`/users/${editingUser.value.id}`, editingUser.value);
        editingUser.value = null;
        await loadBase();
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal memperbarui user.');
    }
};
const deleteUser = async (usr) => {
    if (!confirm(`Hapus pengguna "${usr.name}" (${usr.email})?`)) return;
    try {
        await api.delete(`/users/${usr.id}`);
        await loadBase();
    } catch (e) {
        alert(e.response?.data?.message || 'Pengguna tidak dapat dihapus.');
    }
};

const openEditClass = (c) => {
    editingClass.value = { ...c };
};
const saveEditClass = async () => {
    await api.put(`/classifications/${editingClass.value.id}`, editingClass.value);
    editingClass.value = null;
    await loadBase();
};
const deleteClassification = async (c) => {
    if (!confirm(`Hapus kode klasifikasi "${c.code} - ${c.name}"?`)) return;
    await api.delete(`/classifications/${c.id}`);
    await loadBase();
};

const formatDate = (val) => (val ? new Date(val).toLocaleString('id-ID') : '-');

const loadClassifications = async () => {
    const { data } = await api.get('/classifications', {
        params: { paginate: 1, ...classFilters },
    });
    classifications.value = data.data;
    classMeta.value = data;
};

const loadBase = async () => {
    const [uRes] = await Promise.all([
        api.get('/units'),
        loadClassifications(),
        loadAuditLogs(),
    ]);
    units.value = uRes.data.data;

    if (auth.isSuperAdmin) {
        await branding.fetchBranding();
        brandForm.org_name = branding.orgName;
        brandForm.org_tagline = branding.orgTagline;
        const [usrRes, setRes, licRes] = await Promise.all([
            api.get('/users'),
            api.get('/settings'),
            api.get('/license/status'),
        ]);
        users.value = usrRes.data.data;
        Object.assign(settings, setRes.data.data);
        licenseInfo.value = licRes.data.data;
        await loadNotifications();
    }
};

const onLicenseFile = async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    licenseText.value = await file.text();
};

const activateLicense = async () => {
    try {
        const { data } = await api.post('/license/activate', { license_content: licenseText.value });
        licenseNotice.value = data.message;
        const licRes = await api.get('/license/status');
        licenseInfo.value = licRes.data.data;
        setTimeout(() => (licenseNotice.value = ''), 3000);
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal mengaktifkan lisensi.');
    }
};

const activateOnlineLicense = async () => {
    licenseBusy.value = true;
    try {
        const { data } = await api.post('/license/activate', { license_key: licenseKeyInput.value.trim() });
        licenseNotice.value = data.message;
        licenseKeyInput.value = '';
        const licRes = await api.get('/license/status');
        licenseInfo.value = licRes.data.data;
        setTimeout(() => (licenseNotice.value = ''), 4000);
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal mengaktifkan lisensi online.');
    } finally {
        licenseBusy.value = false;
    }
};

const syncOnlineLicense = async () => {
    licenseBusy.value = true;
    try {
        const { data } = await api.post('/license/sync');
        licenseNotice.value = data.message;
        const licRes = await api.get('/license/status');
        licenseInfo.value = licRes.data.data;
        setTimeout(() => (licenseNotice.value = ''), 4000);
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal sinkronisasi lisensi.');
        const licRes = await api.get('/license/status');
        licenseInfo.value = licRes.data.data;
    } finally {
        licenseBusy.value = false;
    }
};

const deactivateOnlineLicense = async () => {
    if (!confirm('Lepas aktivasi lisensi dari domain/server ini? Setelah dilepas, aplikasi tidak bisa dipakai di domain ini sebelum diaktivasi ulang.')) return;
    licenseBusy.value = true;
    try {
        const { data } = await api.post('/license/deactivate');
        licenseNotice.value = data.message;
        const licRes = await api.get('/license/status');
        licenseInfo.value = licRes.data.data;
        setTimeout(() => (licenseNotice.value = ''), 4000);
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal melepas aktivasi lisensi.');
    } finally {
        licenseBusy.value = false;
    }
};

const loadAuditLogs = async () => {
    const { data } = await api.get('/audit-logs', { params: auditFilters });
    auditLogs.value = data.data;
    auditMeta.value = data;
};

const loadNotifications = async () => {
    try {
        const { data } = await api.get('/notifications/logs', { params: notifFilters });
        notifications.value = data.data;
        notifMeta.value = data;
    } catch {
        notifications.value = [];
        notifMeta.value = null;
    }
};

const retryNotification = async (id) => {
    await api.post(`/notifications/logs/${id}/retry`);
    await loadNotifications();
};

const fetchWaGroups = async () => {
    try {
        const { data } = await api.get('/integrations/wa/groups');
        waGroups.value = data.data || [];
    } catch (e) {
        alert(e.response?.data?.message || 'Gagal mengambil grup WA. Pastikan API Key WA CRM sudah diisi.');
    }
};

const createUnit = async () => {
    await api.post('/units', newUnit);
    newUnit.code = '';
    newUnit.name = '';
    await loadBase();
};

const createUser = async () => {
    await api.post('/users', newUser);
    Object.assign(newUser, { name: '', email: '', phone: '', password: '', role: 'unit_user', unit_id: null });
    await loadBase();
};

const createClassification = async () => {
    await api.post('/classifications', newClass);
    Object.assign(newClass, { code: '', name: '', retention_active_years: 2, retention_inactive_years: 5 });
    await loadBase();
};

const saveSettings = async () => {
    await api.put('/settings', { settings });
    savedNotice.value = 'Tersimpan!';
    setTimeout(() => (savedNotice.value = ''), 2500);
};

onMounted(loadBase);
</script>
