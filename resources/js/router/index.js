import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import AppLayout from '@/layouts/AppLayout.vue';
import LoginView from '@/views/LoginView.vue';
import ContactsView from '@/views/ContactsView.vue';
import AdminSettingsView from '@/views/AdminSettingsView.vue';
import DashboardView from '@/views/DashboardView.vue';
import IncomingView from '@/views/IncomingView.vue';
import UnitTrackingView from '@/views/UnitTrackingView.vue';
import DispositionsView from '@/views/DispositionsView.vue';
import OutgoingView from '@/views/OutgoingView.vue';
import ArchiveView from '@/views/ArchiveView.vue';
import ReportsView from '@/views/ReportsView.vue';
import MagicActionView from '@/views/MagicActionView.vue';
import VerifyQrView from '@/views/VerifyQrView.vue';
import ComposeWizardView from '@/views/ComposeWizardView.vue';
import NotificationsView from '@/views/NotificationsView.vue';
import ProfileView from '@/views/ProfileView.vue';

const routes = [
    { path: '/login', name: 'login', component: LoginView, meta: { guest: true } },
    { path: '/m/:purpose/:token', name: 'magic-link', component: MagicActionView, meta: { public: true } },
    { path: '/verify/:token', name: 'verify-qr', component: VerifyQrView, meta: { public: true } },
    {
        path: '/',
        component: AppLayout,
        meta: { requiresAuth: true },
        children: [
            { path: '', name: 'dashboard', component: DashboardView, meta: { title: 'Dashboard Eksekutif', mobileTitle: 'Beranda' } },
            { path: 'compose', name: 'compose', component: ComposeWizardView, meta: { title: 'Buat Surat Baru', mobileTitle: 'Buat Surat Baru' } },
            { path: 'notifications', name: 'notifications', component: NotificationsView, meta: { title: 'Notifikasi', mobileTitle: 'Notifikasi' } },
            { path: 'profile', name: 'profile', component: ProfileView, meta: { title: 'Profil Pengguna', mobileTitle: 'Profil' } },
            { path: 'incoming', name: 'incoming', component: IncomingView, meta: { title: 'Surat Masuk & Web-to-PDF Scan', mobileTitle: 'Surat Masuk' } },
            { path: 'tracking', name: 'tracking', component: UnitTrackingView, meta: { title: 'Pantau Surat Unit (Tracking Timeline)', mobileTitle: 'Tracking Surat' } },
            { path: 'dispositions', name: 'dispositions', component: DispositionsView, meta: { title: 'Disposisi & Follow-Up', mobileTitle: 'Disposisi' } },
            { path: 'outgoing', name: 'outgoing', component: OutgoingView, meta: { title: 'Surat Keluar & Approval Berjenjang', mobileTitle: 'Surat Keluar' } },
            { path: 'archive', name: 'archive', component: ArchiveView, meta: { title: 'Arsip Digital & Retensi', mobileTitle: 'Arsip Surat' } },
            { path: 'contacts', name: 'contacts', component: ContactsView, meta: { title: 'Master Kontak Eksternal', mobileTitle: 'Kontak' } },
            { path: 'reports', name: 'reports', component: ReportsView, meta: { title: 'Laporan & Ekspor', mobileTitle: 'Laporan' } },
            { path: 'admin', name: 'admin', component: AdminSettingsView, meta: { title: 'Pengaturan Logo, Sistem & Audit', mobileTitle: 'Pengaturan' } },
        ],
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach((to) => {
    const auth = useAuthStore();
    if (to.meta.public) {
        return true;
    }
    if (to.meta.requiresAuth && !auth.isAuthenticated) {
        return '/login';
    }
    if (to.meta.guest && auth.isAuthenticated) {
        return auth.isUnitUser ? '/tracking' : '/';
    }
    return true;
});

export default router;
