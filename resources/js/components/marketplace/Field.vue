<script setup lang="ts">
defineProps<{ label: string; error?: string; hint?: string; forId?: string }>();
</script>

<template>
    <div>
        <label class="hs-label" :for="forId">{{ label }}</label>
        <slot />
        <p v-if="hint && !error" class="hs-hint">{{ hint }}</p>
        <p v-if="error" class="hs-error" role="alert">{{ error }}</p>
    </div>
</template>
