<template>
    <div class="min-h-screen bg-gradient-to-br from-sky-500 via-sky-400 to-cyan-500 flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-3xl shadow-2xl p-7 sm:p-8">
            <div class="flex items-center gap-3.5 mb-6">
                <div class="w-12 h-12 rounded-2xl bg-sky-100 border border-sky-200 flex items-center justify-center overflow-hidden shrink-0">
                    <img v-if="branding.logoUrl" :src="branding.logoUrl" alt="Logo" class="w-full h-full object-contain p-1" />
                    <span v-else class="font-bold text-lg text-sky-600">EC</span>
                </div>
                <div class="min-w-0">
                    <h1 class="text-xl font-bold text-slate-900 truncate">{{ branding.orgName }}</h1>
                    <p class="text-xs text-slate-500 truncate">{{ branding.orgTagline }}</p>
                </div>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
                    <input
                        v-model="email"
                        type="email"
                        required
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-sky-400 focus:border-sky-400 outline-none"
                        placeholder="nama@surat.local"
                    />
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Kata Sandi</label>
                    <input
                        v-model="password"
                        type="password"
                        required
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-sky-400 focus:border-sky-400 outline-none"
                        placeholder="••••••••"
                    />
                </div>

                <div v-if="error" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs">
                    {{ error }}
                </div>

                <button
                    type="submit"
                    :disabled="auth.loading"
                    class="w-full py-3 px-4 bg-sky-500 hover:bg-sky-600 text-white font-semibold rounded-xl text-sm shadow-md shadow-sky-500/20 transition disabled:opacity-50"
                >
                    {{ auth.loading ? 'Memproses...' : 'Masuk ke Sistem' }}
                </button>
            </form>

            <div v-if="branding.showDemoLogin" class="mt-6 pt-5 border-t border-slate-200">
                <p class="text-xs font-medium text-slate-500 mb-2">Akun Demo Cepat (password: <code class="text-slate-700">password123</code>):</p>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="demo in demos"
                        :key="demo.email"
                        type="button"
                        @click="fillDemo(demo.email)"
                        class="px-2.5 py-1 text-xs rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 font-medium transition"
                    >
                        {{ demo.label }}
                    </button>
                </div>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-100 text-center space-y-1">
                <p class="text-[11px] text-slate-500 flex items-center justify-center gap-1">
                    <span>Made with</span>
                    <Heart class="w-3.5 h-3.5 text-rose-500 fill-rose-500 inline-block" />
                </p>
                <p class="text-[11px] font-semibold text-slate-600">
                    Powered By : Al Akhyarie (<a
                        href="https://wa.me/6282323026919"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-sky-600 hover:text-sky-700 hover:underline transition"
                    >082323026919</a>)
                </p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { Heart } from 'lucide-vue-next';
import { useAuthStore } from '@/stores/auth';
import { useBrandingStore } from '@/stores/branding';

const auth = useAuthStore();
const branding = useBrandingStore();
const router = useRouter();

const email = ref('');
const password = ref('');
const error = ref('');

const demos = [
    { label: 'Super Admin', email: 'admin@surat.local' },
    { label: 'Tata Usaha', email: 'tu@surat.local' },
    { label: 'Sekretaris', email: 'sekretaris@surat.local' },
    { label: 'Pimpinan', email: 'pimpinan@surat.local' },
    { label: 'Unit Program', email: 'program@surat.local' },
];

const fillDemo = (demoEmail) => {
    email.value = demoEmail;
    password.value = 'password123';
};

const submit = async () => {
    error.value = '';
    try {
        await auth.login(email.value, password.value);
        router.push('/');
    } catch (e) {
        error.value = e.response?.data?.message || 'Gagal login. Periksa kredensial Anda.';
    }
};
</script>
