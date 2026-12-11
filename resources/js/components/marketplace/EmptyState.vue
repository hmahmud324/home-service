<script setup lang="ts">
defineProps<{ title: string; hint?: string }>();
</script>

<template>
    <div class="hs-card p-8 text-center">
        <p class="hs-h2">{{ title }}</p>
        <p v-if="hint" class="hs-muted mt-1">{{ hint }}</p>
        <div class="mt-4 flex justify-center"><slot /></div>
    </div>
</template>
