import { defineStore } from 'pinia';
import api from '@/services/api';

export const useBrandingStore = defineStore('branding', {
    state: () => ({
        orgName: 'E-Correspondence',
        orgTagline: 'Mudah, Cepat dan Terpercaya',
        logoUrl: null,
        showDemoLogin: false,
        loginFooterText: 'Powered By : Al Akhyarie (082323026919)',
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
        applyDocumentMeta() {
            if (typeof document === 'undefined') return;
            const name = this.orgName || 'E-Correspondence';
            const tagline = this.orgTagline || '';
            document.title = tagline ? `${name} — ${tagline}` : name;

            if (this.logoUrl) {
                let link = document.querySelector("link[rel~='icon']");
                if (!link) {
                    link = document.createElement('link');
                    link.rel = 'icon';
                    document.head.appendChild(link);
                }
                link.href = this.logoUrl;
            }
        },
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
                this.loginFooterText = data.data.login_footer_text ?? '';
                this.loaded = true;
                this.applyDocumentMeta();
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
            this.loginFooterText = data.data.login_footer_text ?? '';
            this.applyDocumentMeta();
            return data.data;
        },
        async resetLogo() {
            const { data } = await api.delete('/settings/branding/logo');
            this.logoUrl = data.data.logo_url;
            this.applyDocumentMeta();
            return data.data;
        },
    },
});
