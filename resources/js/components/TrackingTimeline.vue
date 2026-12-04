<template>
    <div class="space-y-3">
        <div v-for="(step, idx) in steps" :key="step.key" class="flex items-start gap-3">
            <div class="flex flex-col items-center">
                <div
                    :class="[
                        'w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold border-2',
                        step.completed
                            ? 'bg-emerald-500 border-emerald-500 text-white'
                            : 'bg-white border-slate-300 text-slate-400',
                    ]"
                >
                    {{ step.completed ? '✓' : idx + 1 }}
                </div>
                <div v-if="idx < steps.length - 1" :class="['w-0.5 h-7 mt-1', step.completed ? 'bg-emerald-300' : 'bg-slate-200']"></div>
            </div>
            <div class="flex-1 pb-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span :class="['text-sm font-semibold', step.completed ? 'text-slate-900' : 'text-slate-400']">
                        {{ step.label }}
                    </span>
                    <span v-if="step.timestamp" class="text-[11px] font-mono text-slate-500">
                        {{ formatDate(step.timestamp) }}
                    </span>
                </div>
                <p v-if="step.meta" class="text-xs text-slate-500 mt-0.5">{{ step.meta }}</p>
            </div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    steps: {
        type: Array,
        default: () => [],
    },
});

const formatDate = (val) => (val ? new Date(val).toLocaleString('id-ID') : '');
</script>
