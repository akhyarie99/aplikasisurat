<template>
    <router-view />
</template>

<script setup>
import { onMounted } from 'vue';
import { useBrandingStore } from '@/stores/branding';

const branding = useBrandingStore();

onMounted(() => {
    branding.fetchBranding();
});
</script>
