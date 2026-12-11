<script setup lang="ts">
import { computed } from 'vue';
import { humanize } from '@/lib/format';

/** Status is always shown as a word plus a symbol, never colour alone. */
const props = defineProps<{ status: string; label?: string }>();

const meta = computed(() => {
    switch (props.status) {
        case 'completed':
        case 'approved':
            return { tone: 'success', glyph: '✓' };
        case 'cancelled':
        case 'rejected':
        case 'suspended':
            return { tone: 'danger', glyph: '✕' };
        case 'in_progress':
        case 'reassignment_required':
            return { tone: 'warn', glyph: '!' };
        case 'assigned':
        case 'accepted':
            return { tone: 'info', glyph: '●' };
        default:
            return { tone: 'neutral', glyph: '○' };
    }
});
</script>

<template>
    <span class="hs-badge" :data-tone="meta.tone"
        ><span aria-hidden="true">{{ meta.glyph }}</span
        >{{ label ?? humanize(status) }}</span
    >
</template>
