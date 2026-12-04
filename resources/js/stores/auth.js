import { defineStore } from 'pinia';
import api from '@/services/api';

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: JSON.parse(localStorage.getItem('ecorr_user') || 'null'),
        token: localStorage.getItem('ecorr_token') || null,
        loading: false,
    }),
    getters: {
        isAuthenticated: (state) => Boolean(state.token && state.user),
        role: (state) => state.user?.role || null,
        isSuperAdmin: (state) => state.user?.role === 'super_admin',
        isTu: (state) => state.user?.role === 'tu',
        isSekretaris: (state) => state.user?.role === 'sekretaris',
        isPimpinan: (state) => state.user?.role === 'pimpinan',
        isUnitUser: (state) => state.user?.role === 'unit_user',
    },
    actions: {
        async login(email, password) {
            this.loading = true;
            try {
                const { data } = await api.post('/auth/login', { email, password });
                this.setSession(data.token, data.user);
                return data.user;
            } finally {
                this.loading = false;
            }
        },
        setSession(token, user) {
            this.token = token;
            this.user = user;
            localStorage.setItem('ecorr_token', token);
            localStorage.setItem('ecorr_user', JSON.stringify(user));
        },
        async fetchMe() {
            if (!this.token) return null;
            try {
                const { data } = await api.get('/auth/me');
                this.user = data.user;
                localStorage.setItem('ecorr_user', JSON.stringify(data.user));
                return data.user;
            } catch {
                this.clearSession();
                return null;
            }
        },
        async updateProfile(formData) {
            const { data } = await api.post('/auth/profile', formData);
            this.user = data.user;
            localStorage.setItem('ecorr_user', JSON.stringify(data.user));
            return data.user;
        },
        async deleteAvatar() {
            const { data } = await api.delete('/auth/profile/avatar');
            this.user = data.user;
            localStorage.setItem('ecorr_user', JSON.stringify(data.user));
            return data.user;
        },
        async logout() {
            try {
                if (this.token) {
                    await api.post('/auth/logout');
                }
            } catch {
                // ignore
            } finally {
                this.clearSession();
            }
        },
        clearSession() {
            this.token = null;
            this.user = null;
            localStorage.removeItem('ecorr_token');
            localStorage.removeItem('ecorr_user');
        },
    },
});
