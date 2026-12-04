<template>
    <div class="max-w-lg mx-auto space-y-5">
        <!-- Profile Card -->
        <div class="bg-white rounded-3xl border border-sky-100 shadow-sm overflow-hidden">
            <div class="h-24 bg-gradient-to-r from-sky-500 to-cyan-500 relative">
                <router-link
                    v-if="auth.isSuperAdmin || auth.isPimpinan"
                    to="/admin"
                    class="absolute top-3 right-3 p-2 rounded-full bg-white/20 text-white hover:bg-white/30"
                >
                    <Settings class="w-4 h-4" />
                </router-link>
            </div>
            <div class="px-5 pb-5 -mt-10 text-center relative z-10">
                <div class="relative w-20 h-20 mx-auto">
                    <div class="w-20 h-20 rounded-full bg-sky-100 border-4 border-white shadow-md flex items-center justify-center text-sky-700 font-bold text-2xl overflow-hidden">
                        <img v-if="auth.user?.avatar_url" :src="auth.user.avatar_url" alt="Avatar" class="w-full h-full object-cover" />
                        <span v-else>{{ initials }}</span>
                    </div>
                    <label
                        title="Ganti Foto Profil"
                        class="absolute -bottom-1 -right-1 w-7 h-7 rounded-full bg-sky-500 hover:bg-sky-600 text-white border-2 border-white shadow flex items-center justify-center cursor-pointer transition"
                    >
                        <Camera class="w-3.5 h-3.5" />
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="quickUploadAvatar" />
                    </label>
                </div>

                <div v-if="uploadingAvatar" class="text-[11px] text-sky-600 font-medium mt-1">Mengunggah foto...</div>

                <h3 class="font-bold text-lg text-slate-900 mt-2">{{ auth.user?.name }}</h3>
                <p class="text-xs text-slate-500">{{ roleLabel }} · {{ auth.user?.unit?.name || 'Pusat' }}</p>
                <p class="text-[11px] font-mono text-sky-600 mt-0.5">{{ auth.user?.phone || auth.user?.email }}</p>

                <!-- 3 Stat Counters -->
                <div class="grid grid-cols-3 gap-2.5 mt-4">
                    <router-link to="/incoming" class="p-3 rounded-2xl bg-sky-50/70 border border-sky-100">
                        <div class="text-[11px] text-slate-500">Surat Masuk</div>
                        <div class="text-lg font-bold text-slate-900">{{ branding.counts.incoming }}</div>
                    </router-link>
                    <router-link to="/outgoing" class="p-3 rounded-2xl bg-cyan-50/70 border border-cyan-100">
                        <div class="text-[11px] text-slate-500">Surat Keluar</div>
                        <div class="text-lg font-bold text-slate-900">{{ branding.counts.outgoing }}</div>
                    </router-link>
                    <router-link to="/archive" class="p-3 rounded-2xl bg-indigo-50/70 border border-indigo-100">
                        <div class="text-[11px] text-slate-500">Arsip</div>
                        <div class="text-lg font-bold text-slate-900">{{ branding.counts.archive }}</div>
                    </router-link>
                </div>
            </div>
        </div>

        <!-- Menu List -->
        <div class="bg-white rounded-2xl border border-sky-100 divide-y divide-slate-100 shadow-sm overflow-hidden text-sm">
            <button
                @click="openEditModal"
                class="w-full px-4 py-3.5 flex items-center justify-between hover:bg-sky-50/60 transition"
            >
                <span class="flex items-center gap-3 text-slate-700 font-medium">
                    <UserCog class="w-4 h-4 text-sky-500" />
                    <span>Edit Profil, Foto &amp; Ganti Password</span>
                </span>
                <ChevronRight class="w-4 h-4 text-slate-400" />
            </button>

            <button
                @click="toggleUiMode"
                class="w-full px-4 py-3.5 flex items-center justify-between hover:bg-sky-50/60 transition"
            >
                <span class="flex items-center gap-3 text-slate-700 font-medium">
                    <Smartphone class="w-4 h-4 text-sky-500" />
                    <span>Mode Tampilan: {{ branding.uiMode === 'mobile' ? 'Mobile Preview' : 'Responsif Otomatis' }}</span>
                </span>
                <ChevronRight class="w-4 h-4 text-slate-400" />
            </button>

            <router-link
                v-if="auth.isSuperAdmin || auth.isPimpinan"
                to="/admin"
                class="px-4 py-3.5 flex items-center justify-between hover:bg-sky-50/60 transition"
            >
                <span class="flex items-center gap-3 text-slate-700 font-medium">
                    <Image class="w-4 h-4 text-sky-500" />
                    <span>Pengaturan Logo, WA &amp; Sistem</span>
                </span>
                <ChevronRight class="w-4 h-4 text-slate-400" />
            </router-link>

            <router-link
                to="/tracking"
                class="px-4 py-3.5 flex items-center justify-between hover:bg-sky-50/60 transition"
            >
                <span class="flex items-center gap-3 text-slate-700 font-medium">
                    <Radar class="w-4 h-4 text-sky-500" />
                    <span>Tracking Surat Unit</span>
                </span>
                <ChevronRight class="w-4 h-4 text-slate-400" />
            </router-link>

            <router-link
                to="/dispositions"
                class="px-4 py-3.5 flex items-center justify-between hover:bg-sky-50/60 transition"
            >
                <span class="flex items-center gap-3 text-slate-700 font-medium">
                    <GitBranch class="w-4 h-4 text-sky-500" />
                    <span>Disposisi &amp; Follow-Up ({{ branding.counts.pending_dispositions }} pending)</span>
                </span>
                <ChevronRight class="w-4 h-4 text-slate-400" />
            </router-link>
        </div>

        <button
            @click="logout"
            class="w-full py-3 rounded-2xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 font-semibold text-sm flex items-center justify-center gap-2 transition"
        >
            <LogOut class="w-4 h-4" />
            <span>Keluar</span>
        </button>

        <!-- Edit Profile Modal -->
        <div v-if="showEdit" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-md w-full p-6 space-y-4 shadow-2xl">
                <div class="flex items-center justify-between">
                    <h4 class="font-semibold text-slate-900">Edit Profil Saya</h4>
                    <button @click="showEdit = false" class="text-xs text-slate-500">Tutup</button>
                </div>

                <div class="flex items-center gap-3 p-3 rounded-2xl bg-sky-50/60 border border-sky-100">
                    <div class="w-14 h-14 rounded-full bg-sky-100 border border-sky-200 overflow-hidden flex items-center justify-center font-bold text-sky-700 shrink-0">
                        <img v-if="avatarPreview || auth.user?.avatar_url" :src="avatarPreview || auth.user.avatar_url" class="w-full h-full object-cover" />
                        <span v-else>{{ initials }}</span>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap gap-2">
                            <label class="cursor-pointer px-3 py-1.5 bg-sky-500 text-white rounded-xl text-xs font-semibold">
                                <span>Pilih Foto</span>
                                <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onSelectFile" />
                            </label>
                            <button
                                v-if="auth.user?.avatar_url"
                                type="button"
                                @click="removeAvatar"
                                class="px-3 py-1.5 bg-white border border-rose-200 text-rose-600 rounded-xl text-xs font-semibold"
                            >
                                Hapus Foto
                            </button>
                        </div>
                        <p class="text-[11px] text-slate-500">PNG, JPG, WEBP maksimal 2 MB.</p>
                    </div>
                </div>

                <div class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Nama Lengkap *</label>
                        <input v-model="form.name" class="w-full px-3.5 py-2 border rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">No. WhatsApp (628xxx)</label>
                        <input v-model="form.phone" class="w-full px-3.5 py-2 border rounded-xl" placeholder="08xxx / 628xxx" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Password Baru (opsional)</label>
                        <input v-model="form.password" type="password" class="w-full px-3.5 py-2 border rounded-xl" placeholder="Min. 8 karakter" />
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button @click="showEdit = false" class="px-4 py-2 text-xs text-slate-600">Batal</button>
                    <button @click="saveProfile" :disabled="saving" class="px-4 py-2 text-xs font-semibold bg-sky-500 text-white rounded-xl">
                        {{ saving ? 'Menyimpan...' : 'Simpan Profil' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useBrandingStore } from '@/stores/branding';
import { Settings, Smartphone, Image, Radar, GitBranch, ChevronRight, LogOut, Camera, UserCog } from 'lucide-vue-next';

const auth = useAuthStore();
const branding = useBrandingStore();
const router = useRouter();

const uploadingAvatar = ref(false);
const showEdit = ref(false);
const saving = ref(false);
const avatarPreview = ref(null);
const form = reactive({ name: '', phone: '', password: '', avatar: null });

const initials = computed(() => (auth.user?.name || 'U').split(' ').slice(0, 2).map((s) => s[0]).join('').toUpperCase());
const roleLabel = computed(() => ({
    super_admin: 'Super Admin',
    tu: 'Tata Usaha',
    sekretaris: 'Sekretaris Pimpinan',
    pimpinan: 'Pimpinan / Approver',
    unit_user: 'User Unit / PIC',
}[auth.role] || auth.role));

const quickUploadAvatar = async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    uploadingAvatar.value = true;
    try {
        const fd = new FormData();
        fd.append('avatar', file);
        await auth.updateProfile(fd);
    } catch (err) {
        alert(err.response?.data?.message || 'Gagal mengunggah foto.');
    } finally {
        uploadingAvatar.value = false;
        e.target.value = '';
    }
};

const openEditModal = () => {
    form.name = auth.user?.name || '';
    form.phone = auth.user?.phone || '';
    form.password = '';
    form.avatar = null;
    avatarPreview.value = null;
    showEdit.value = true;
};

const onSelectFile = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    form.avatar = file;
    avatarPreview.value = URL.createObjectURL(file);
};

const saveProfile = async () => {
    saving.value = true;
    try {
        const fd = new FormData();
        fd.append('name', form.name);
        fd.append('phone', form.phone || '');
        if (form.password) fd.append('password', form.password);
        if (form.avatar) fd.append('avatar', form.avatar);
        await auth.updateProfile(fd);
        showEdit.value = false;
    } catch (err) {
        alert(err.response?.data?.message || 'Gagal menyimpan profil.');
    } finally {
        saving.value = false;
    }
};

const removeAvatar = async () => {
    await auth.deleteAvatar();
    avatarPreview.value = null;
};

const toggleUiMode = () => {
    branding.setUiMode(branding.uiMode === 'mobile' ? 'auto' : 'mobile');
};

const logout = async () => {
    await auth.logout();
    router.push('/login');
};

onMounted(() => branding.fetchMobileSummary());
</script>
