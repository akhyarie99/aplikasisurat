import { defineStore } from 'pinia';
import api from '@/services/api';

export const useBrandingStore = defineStore('branding', {
    state: () => ({
        orgName: 'E-Correspondence',
        orgTagline: 'Mudah, Cepat dan Terpercaya',
        logoUrl: null,
        showDemoLogin: false,
        uiMode: localStorage.getItem('ecorr_ui_mode') || 'auto', // auto | mobile
        counts: {
            incoming: 0,
            outgoing: 0,
            archive: 0,
            unread_incoming: 0,
            pending_dispositions: 0,
            unread_notifications: 0,
            activity_count: 0,
        },
        notifications: [],
        loaded: false,
    }),
    actions: {
        setUiMode(mode) {
            this.uiMode = mode;
            localStorage.setItem('ecorr_ui_mode', mode);
        },
        async fetchBranding() {
            try {
                const { data } = await api.get('/branding');
                this.orgName = data.data.org_name || 'E-Correspondence';
                this.orgTagline = data.data.org_tagline || 'Mudah, Cepat dan Terpercaya';
                this.logoUrl = data.data.logo_url || null;
                this.showDemoLogin = Boolean(data.data.show_demo_login);
                this.loaded = true;
            } catch {
                // ignore
            }
        },
        async fetchMobileSummary() {
            try {
                const { data } = await api.get('/mobile/summary');
                this.counts = data.counts;
                this.notifications = data.notifications || [];
            } catch {
                // ignore
            }
        },
        async updateBranding(formData) {
            const { data } = await api.post('/settings/branding', formData);
            this.orgName = data.data.org_name;
            this.orgTagline = data.data.org_tagline;
            this.logoUrl = data.data.logo_url;
            this.showDemoLogin = Boolean(data.data.show_demo_login);
            return data.data;
        },
        async resetLogo() {
            const { data } = await api.delete('/settings/branding/logo');
            this.logoUrl = data.data.logo_url;
            return data.data;
        },
    },
});
