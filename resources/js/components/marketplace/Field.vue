<script setup lang="ts">
defineProps<{ label: string; error?: string; hint?: string; forId?: string }>();
</script>

<template>
    <div>
        <label class="hs-label" :for="forId">{{ $t(label) }}</label>
        <slot />
        <p v-if="hint && !error" class="hs-hint">{{ $t(hint) }}</p>
        <p v-if="error" class="hs-error" role="alert">{{ $t(error) }}</p>
    </div>
</template>
