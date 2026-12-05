<template>
    <div
        :class="[
            'inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50/90 text-left',
            compact ? 'p-1.5' : 'p-2',
        ]"
    >
        <div
            :class="[
                'shrink-0 rounded border border-slate-200 bg-white flex items-center justify-center',
                compact ? 'w-9 h-9 p-0.5' : 'w-12 h-12 p-1',
            ]"
        >
            <svg viewBox="0 0 25 25" class="w-full h-full text-slate-900" fill="currentColor" aria-hidden="true">
                <!-- Top-left finder -->
                <path d="M1 1h7v7H1V1zm1 1v5h5V2H2zm1 1h3v3H3V3z" />
                <!-- Top-right finder -->
                <path d="M17 1h7v7h-7V1zm1 1v5h5V2h-5zm1 1h3v3h-3V3z" />
                <!-- Bottom-left finder -->
                <path d="M1 17h7v7H1v-7zm1 1v5h5v-5H2zm1 1h3v3H3v-3z" />
                <!-- Alignment & data pattern -->
                <rect x="10" y="2" width="2" height="2" />
                <rect x="13" y="1" width="2" height="2" />
                <rect x="10" y="5" width="3" height="2" />
                <rect x="14" y="4" width="1" height="3" />
                <rect x="2" y="10" width="2" height="2" />
                <rect x="5" y="11" width="3" height="2" />
                <rect x="10" y="9" width="2" height="3" />
                <rect x="13" y="10" width="3" height="2" />
                <rect x="17" y="10" width="2" height="3" />
                <rect x="21" y="10" width="3" height="2" />
                <rect x="2" y="14" width="3" height="1" />
                <rect x="7" y="14" width="2" height="2" />
                <rect x="11" y="14" width="2" height="2" />
                <rect x="15" y="14" width="4" height="2" />
                <rect x="21" y="14" width="2" height="2" />
                <rect x="10" y="18" width="2" height="2" />
                <rect x="14" y="17" width="3" height="2" />
                <rect x="19" y="18" width="2" height="2" />
                <rect x="12" y="21" width="2" height="3" />
                <rect x="16" y="21" width="3" height="2" />
                <rect x="21" y="21" width="3" height="3" />
            </svg>
        </div>
        <div :class="compact ? 'text-[8.5px] leading-tight' : 'text-[9px] leading-snug'">
            <div class="font-bold text-slate-900">Dokumen Terverifikasi Elektronik</div>
            <div class="text-slate-600">No: {{ letterNumber || 'SK/2026/12/0001' }}</div>
            <div class="text-sky-700 font-medium">/verify/••••</div>
            <div class="text-[8px] text-emerald-700 font-semibold mt-0.5">Otomatis terbit saat disetujui Pimpinan</div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    letterNumber: { type: String, default: '' },
    compact: { type: Boolean, default: false },
});
</script>
