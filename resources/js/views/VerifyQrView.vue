<template>
    <div class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
        <div class="max-w-lg w-full bg-white rounded-2xl shadow-lg border border-slate-200 p-6 space-y-4">
            <div v-if="loading" class="text-center py-8 text-sm text-slate-500">Memverifikasi keaslian dokumen...</div>
            <div v-else-if="!result?.valid" class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                ❌ Dokumen tidak valid atau tidak terdaftar dalam sistem.
            </div>
            <template v-else>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold">✓</div>
                    <div>
                        <h1 class="font-bold text-slate-900">Dokumen Terverifikasi Resmi</h1>
                        <p class="text-xs text-slate-500">E-Correspondence Digital Signature Verification</p>
                    </div>
                </div>
                <div class="bg-slate-50 rounded-xl p-4 text-sm space-y-1.5 border">
                    <div><strong>Nomor Resmi:</strong> <span class="font-mono">{{ result.data.letter_number }}</span></div>
                    <div><strong>Perihal:</strong> {{ result.data.subject }}</div>
                    <div><strong>Tujuan:</strong> {{ result.data.recipient || '-' }}</div>
                    <div><strong>Tanggal Surat:</strong> {{ result.data.letter_date || '-' }}</div>
                </div>
                <div>
                    <h2 class="text-xs font-semibold text-slate-600 uppercase mb-2">Rantai Pengesahan</h2>
                    <div v-for="(a, idx) in result.data.approvals" :key="idx" class="text-xs py-1.5 border-b last:border-0 flex justify-between">
                        <span>{{ a.step_name }} ({{ a.approver }})</span>
                        <span class="font-semibold text-emerald-700 uppercase">{{ a.status }}</span>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '@/services/api';

const route = useRoute();
const loading = ref(true);
const result = ref(null);

onMounted(async () => {
    try {
        const { data } = await api.get(`/verify/${route.params.token}`);
        result.value = data;
    } catch {
        result.value = { valid: false };
    } finally {
        loading.value = false;
    }
});
</script>
