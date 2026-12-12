<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
</script>

<template>
    <div class="flex items-center gap-2.5">
        <AppLogoIcon class="size-8 shrink-0" />
        <div class="grid text-left leading-tight">
            <span class="truncate text-sm font-bold tracking-tight"
                >KariGor</span
            >
            <span
                class="truncate text-[11px] font-medium text-muted-foreground"
                >{{ $t('Home Services') }}</span
            >
        </div>
    </div>
</template>
