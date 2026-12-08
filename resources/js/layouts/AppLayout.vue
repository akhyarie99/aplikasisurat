<template>
    <div :class="isMobilePreview ? 'min-h-screen bg-slate-200 flex justify-center' : 'min-h-screen flex bg-[#F4F8FC]'">
        <!-- Desktop Sidebar (hidden on mobile or when Mobile Preview mode is active) -->
        <aside
            v-if="!isMobilePreview"
            class="hidden lg:flex w-64 bg-white border-r border-sky-100 flex-col shrink-0 shadow-sm lg:sticky lg:top-0 lg:self-start lg:max-h-screen"
        >
            <div class="h-16 px-5 flex items-center gap-3 border-b border-sky-100 bg-gradient-to-r from-sky-500 to-cyan-500 text-white">
                <div class="w-9 h-9 rounded-xl bg-white/95 flex items-center justify-center overflow-hidden shrink-0 shadow-sm">
                    <img v-if="branding.logoUrl" :src="branding.logoUrl" alt="Logo" class="w-full h-full object-contain p-0.5" />
                    <span v-else class="font-bold text-sky-600 text-sm">EC</span>
                </div>
                <div class="min-w-0">
                    <div class="font-semibold text-sm leading-tight truncate">{{ branding.orgName }}</div>
                    <div class="text-[11px] text-sky-100 truncate">{{ branding.orgTagline }}</div>
                </div>
            </div>

            <nav class="p-3 space-y-1 overflow-y-auto">
                <router-link
                    v-for="item in visibleMenu"
                    :key="item.to"
                    :to="item.to"
                    class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-medium transition"
                    :class="isActive(item.to) ? 'bg-sky-500 text-white shadow-sm shadow-sky-500/20' : 'text-slate-600 hover:bg-sky-50 hover:text-sky-700'"
                >
                    <component :is="item.icon" class="w-4 h-4 shrink-0" />
                    <span class="truncate">{{ item.label }}</span>
                </router-link>
            </nav>

            <div class="p-4 border-t border-sky-100 bg-sky-50/40 space-y-2.5">
                <button
                    @click="branding.setUiMode('mobile')"
                    class="w-full py-1.5 px-3 rounded-lg bg-sky-100 hover:bg-sky-200 text-sky-800 text-xs font-semibold flex items-center justify-center gap-1.5 transition"
                >
                    <Smartphone class="w-3.5 h-3.5" />
                    <span>Preview Mode Mobile</span>
                </button>
                <router-link
                    to="/profile"
                    title="Edit Profil, Foto & Password"
                    class="pt-1 flex items-center gap-2.5 p-1.5 -mx-1.5 rounded-xl hover:bg-sky-100/70 transition group"
                >
                    <div class="w-8 h-8 rounded-full bg-sky-100 border border-sky-200 flex items-center justify-center text-sky-700 font-bold text-xs overflow-hidden shrink-0">
                        <img v-if="auth.user?.avatar_url" :src="auth.user.avatar_url" alt="Avatar" class="w-full h-full object-cover" />
                        <span v-else>{{ (auth.user?.name || 'U').slice(0, 2).toUpperCase() }}</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-semibold text-slate-900 truncate group-hover:text-sky-700">{{ auth.user?.name }}</div>
                        <div class="text-[11px] text-slate-500 flex items-center justify-between mt-0.5">
                            <span class="truncate">{{ roleLabel }}</span>
                            <span class="text-[10px] text-sky-600 font-semibold ml-1">Edit Profil</span>
                        </div>
                    </div>
                </router-link>
                <button
                    @click="handleLogout"
                    class="w-full py-1.5 px-3 rounded-lg bg-white border border-slate-200 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200 text-xs font-medium text-slate-700 transition"
                >
                    Keluar
                </button>
            </div>
        </aside>

        <!-- Main Column (Constrained to Phone Shell in Mobile Preview mode, full width on desktop) -->
        <div
            :class="[
                'flex-1 flex flex-col min-w-0 overflow-x-hidden bg-[#F4F8FC]',
                isMobilePreview ? 'mobile-preview-shell max-w-[430px] w-full min-h-screen shadow-2xl relative pb-24 border-x border-sky-100' : 'pb-24 lg:pb-0',
            ]"
        >
            <!-- Desktop Topbar -->
            <header
                v-if="!isMobilePreview"
                class="hidden lg:flex h-16 bg-white border-b border-sky-100 px-6 items-center justify-between"
            >
                <h2 class="text-base font-semibold text-slate-800">{{ pageTitle }}</h2>
                <div class="flex items-center gap-3">
                    <router-link
                        to="/notifications"
                        class="relative p-2 rounded-xl bg-sky-50 text-sky-600 hover:bg-sky-100 transition"
                    >
                        <Bell class="w-4 h-4" />
                        <span
                            v-if="branding.counts.unread_notifications > 0"
                            class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-rose-500 text-white text-[10px] font-bold flex items-center justify-center"
                        >
                            {{ branding.counts.unread_notifications }}
                        </span>
                    </router-link>
                    <router-link
                        to="/profile"
                        title="Edit Profil, Foto & Password"
                        class="flex items-center gap-2 pl-1.5 pr-3 py-1 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-xs font-semibold hover:bg-sky-100 transition"
                    >
                        <span class="w-6 h-6 rounded-full bg-white border border-sky-200 overflow-hidden flex items-center justify-center text-[10px] font-bold">
                            <img v-if="auth.user?.avatar_url" :src="auth.user.avatar_url" alt="Avatar" class="w-full h-full object-cover" />
                            <span v-else>{{ (auth.user?.name || 'U').slice(0, 2).toUpperCase() }}</span>
                        </span>
                        <span>{{ auth.user?.name || roleLabel }}</span>
                    </router-link>
                    <button
                        @click="handleLogout"
                        title="Keluar"
                        aria-label="Keluar"
                        class="p-2 rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-100 border border-rose-200 transition"
                    >
                        <LogOut class="w-4 h-4" />
                    </button>
                </div>
            </header>

            <!-- Mobile Home Hero Header -->
            <div v-if="isHomeRoute" :class="isMobilePreview ? 'block' : 'lg:hidden'">
                <div class="bg-gradient-to-br from-sky-500 via-sky-400 to-cyan-500 text-white px-5 pt-4 pb-16 rounded-b-[28px] relative overflow-hidden">
                    <div class="absolute -right-8 -top-8 w-36 h-36 rounded-full bg-white/10"></div>
                    <div class="absolute right-10 bottom-2 w-24 h-24 rounded-full bg-white/10"></div>

                    <div class="relative flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-10 h-10 rounded-full bg-white flex items-center justify-center overflow-hidden shadow-sm shrink-0">
                                <img v-if="branding.logoUrl" :src="branding.logoUrl" alt="Logo" class="w-full h-full object-contain p-1" />
                                <span v-else class="font-bold text-sky-600 text-sm">EC</span>
                            </div>
                            <div class="min-w-0">
                                <div class="font-bold text-sm leading-tight truncate">{{ branding.orgName }}</div>
                                <div class="text-[11px] text-sky-50/90 truncate">{{ auth.user?.unit?.name || roleLabel }}</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                v-if="isMobilePreview"
                                @click="branding.setUiMode('auto')"
                                class="px-2.5 py-1 rounded-full bg-white/20 text-[11px] font-semibold hover:bg-white/30"
                            >
                                Desktop
                            </button>
                            <router-link to="/notifications" class="relative p-2 rounded-full bg-white/15 hover:bg-white/25">
                                <Bell class="w-5 h-5" />
                                <span
                                    v-if="branding.counts.unread_notifications > 0"
                                    class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold flex items-center justify-center"
                                >
                                    {{ branding.counts.unread_notifications }}
                                </span>
                            </router-link>
                        </div>
                    </div>

                    <div class="relative">
                        <div class="text-xs text-sky-50">Assalamu'alaikum,</div>
                        <div class="text-lg font-bold leading-snug">{{ auth.user?.name }} 👋</div>
                        <div class="text-xs text-sky-50/90 mt-0.5">Semoga selalu dalam kebaikan</div>
                    </div>
                </div>

                <!-- Overlapping White Card CTA -->
                <div class="px-4 -mt-10 relative z-10">
                    <div class="bg-white rounded-2xl shadow-lg shadow-sky-900/5 border border-sky-100 p-4 space-y-3">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-sky-50 border border-sky-100 flex items-center justify-center text-sky-500 shrink-0">
                                <MailCheck class="w-5 h-5" />
                            </div>
                            <div>
                                <div class="font-bold text-sm text-slate-900">Surat Menyurat</div>
                                <div class="text-xs text-slate-500">{{ branding.orgTagline }}</div>
                            </div>
                        </div>
                        <router-link
                            to="/compose"
                            class="w-full py-2.5 px-4 rounded-xl bg-sky-500 hover:bg-sky-600 text-white font-semibold text-sm flex items-center justify-between shadow-sm shadow-sky-500/20 transition"
                        >
                            <span class="flex items-center gap-2">
                                <SquarePen class="w-4 h-4" />
                                <span>Buat Surat Baru</span>
                            </span>
                            <ChevronRight class="w-4 h-4" />
                        </router-link>
                    </div>
                </div>
            </div>

            <!-- Mobile Sub-Page App Bar -->
            <header
                v-else
                :class="[
                    'bg-gradient-to-r from-sky-500 to-cyan-500 text-white px-4 h-14 flex items-center justify-between rounded-b-2xl shadow-sm sticky top-0 z-20',
                    isMobilePreview ? 'flex' : 'lg:hidden',
                ]"
            >
                <div class="flex items-center gap-2.5 min-w-0">
                    <button @click="goBack" class="p-1.5 rounded-lg hover:bg-white/15">
                        <ArrowLeft class="w-5 h-5" />
                    </button>
                    <h2 class="font-semibold text-base truncate">{{ mobileTitle }}</h2>
                </div>
                <div class="flex items-center gap-1.5">
                    <button
                        v-if="isMobilePreview"
                        @click="branding.setUiMode('auto')"
                        class="px-2 py-1 rounded-lg bg-white/20 text-[11px] font-semibold"
                    >
                        Desktop
                    </button>
                    <router-link to="/notifications" class="p-1.5 rounded-lg hover:bg-white/15 relative">
                        <Bell class="w-5 h-5" />
                        <span
                            v-if="branding.counts.unread_notifications > 0"
                            class="absolute top-0.5 right-0.5 w-2 h-2 rounded-full bg-rose-500"
                        ></span>
                    </router-link>
                    <router-link to="/" class="p-1.5 rounded-lg hover:bg-white/15">
                        <Home class="w-5 h-5" />
                    </router-link>
                </div>
            </header>

            <!-- Page Body -->
            <main :class="isMobilePreview ? 'flex-1 p-4 overflow-y-auto' : 'flex-1 p-4 lg:p-6 overflow-y-auto'">
                <router-view />
            </main>

            <!-- Mobile Bottom Navigation Bar with Central Sky-Blue FAB -->
            <nav
                :class="[
                    'bg-white border-t border-sky-100 px-2 h-16 flex items-center justify-around z-30 shadow-[0_-4px_20px_rgba(14,165,233,0.08)]',
                    isMobilePreview ? 'fixed bottom-0 w-full max-w-[430px]' : 'fixed bottom-0 inset-x-0 lg:hidden',
                ]"
            >
                <router-link
                    to="/"
                    class="flex flex-col items-center gap-0.5 px-2 py-1 text-[11px] font-medium"
                    :class="route.path === '/' ? 'text-sky-600 font-semibold' : 'text-slate-400'"
                >
                    <Home class="w-5 h-5" />
                    <span>Beranda</span>
                </router-link>

                <router-link
                    to="/incoming"
                    class="flex flex-col items-center gap-0.5 px-2 py-1 text-[11px] font-medium"
                    :class="route.path.startsWith('/incoming') || route.path.startsWith('/outgoing') ? 'text-sky-600 font-semibold' : 'text-slate-400'"
                >
                    <Mail class="w-5 h-5" />
                    <span>Surat</span>
                </router-link>

                <!-- Central FAB -->
                <router-link
                    to="/compose"
                    class="-mt-6 w-14 h-14 rounded-full bg-gradient-to-br from-sky-400 to-sky-600 text-white flex items-center justify-center shadow-lg shadow-sky-500/35 ring-4 ring-white active:scale-95 transition"
                    title="Buat Surat Baru"
                >
                    <Plus class="w-7 h-7" />
                </router-link>

                <router-link
                    to="/notifications"
                    class="relative flex flex-col items-center gap-0.5 px-2 py-1 text-[11px] font-medium"
                    :class="route.path.startsWith('/notifications') ? 'text-sky-600 font-semibold' : 'text-slate-400'"
                >
                    <div class="relative">
                        <Bell class="w-5 h-5" />
                        <span
                            v-if="branding.counts.unread_notifications > 0"
                            class="absolute -top-1 -right-2 min-w-[15px] h-3.5 px-1 rounded-full bg-rose-500 text-white text-[9px] font-bold flex items-center justify-center"
                        >
                            {{ branding.counts.unread_notifications }}
                        </span>
                    </div>
                    <span>Notifikasi</span>
                </router-link>

                <router-link
                    to="/profile"
                    class="flex flex-col items-center gap-0.5 px-2 py-1 text-[11px] font-medium"
                    :class="route.path.startsWith('/profile') ? 'text-sky-600 font-semibold' : 'text-slate-400'"
                >
                    <User class="w-5 h-5" />
                    <span>Profil</span>
                </router-link>
            </nav>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useBrandingStore } from '@/stores/branding';
import {
    LayoutDashboard,
    Inbox,
    Radar,
    Send,
    GitBranch,
    Archive,
    BarChart3,
    Settings,
    BookUser,
    Bell,
    Home,
    Mail,
    Plus,
    User,
    ArrowLeft,
    Smartphone,
    MailCheck,
    SquarePen,
    ChevronRight,
    LogOut,
} from 'lucide-vue-next';

const auth = useAuthStore();
const branding = useBrandingStore();
const route = useRoute();
const router = useRouter();

const isMobilePreview = computed(() => branding.uiMode === 'mobile');
const isHomeRoute = computed(() => route.path === '/');

const menuItems = [
    { to: '/', label: 'Beranda & Analitik', icon: LayoutDashboard, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan', 'unit_user'] },
    { to: '/incoming', label: 'Surat Masuk & Scan', icon: Inbox, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan'] },
    { to: '/tracking', label: 'Tracking Surat Unit', icon: Radar, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan', 'unit_user'] },
    { to: '/dispositions', label: 'Disposisi & Follow-Up', icon: GitBranch, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan', 'unit_user'] },
    { to: '/outgoing', label: 'Surat Keluar & Approval', icon: Send, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan', 'unit_user'] },
    { to: '/archive', label: 'Arsip Digital', icon: Archive, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan', 'unit_user'] },
    { to: '/contacts', label: 'Kontak Eksternal', icon: BookUser, roles: ['super_admin', 'tu', 'sekretaris', 'unit_user'] },
    { to: '/reports', label: 'Laporan & Ekspor', icon: BarChart3, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan'] },
    { to: '/admin', label: 'Pengaturan & Logo', icon: Settings, roles: ['super_admin', 'pimpinan'] },
    { to: '/profile', label: 'Profil & Ganti Password', icon: User, roles: ['super_admin', 'tu', 'sekretaris', 'pimpinan', 'unit_user'] },
];

const visibleMenu = computed(() =>
    menuItems.filter((item) => item.roles.includes(auth.role))
);

const roleMap = {
    super_admin: 'Super Admin',
    tu: 'Tata Usaha',
    sekretaris: 'Sekretaris Pimpinan',
    pimpinan: 'Pimpinan / Approver',
    unit_user: 'User Unit / PIC',
};

const roleLabel = computed(() => roleMap[auth.role] || auth.role);
const pageTitle = computed(() => route.meta?.title || 'E-Correspondence');
const mobileTitle = computed(() => route.meta?.mobileTitle || route.meta?.title || 'E-Correspondence');

const isActive = (path) => (path === '/' ? route.path === '/' : route.path.startsWith(path));

const goBack = () => {
    if (window.history.length > 1) {
        router.back();
    } else {
        router.push('/');
    }
};

const handleLogout = async () => {
    await auth.logout();
    router.push('/login');
};

onMounted(() => {
    branding.fetchBranding();
    if (auth.isAuthenticated) {
        branding.fetchMobileSummary();
    }
});
</script>
