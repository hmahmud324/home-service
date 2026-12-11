<script setup lang="ts">
import { motion } from 'motion-v';
import { computed } from 'vue';
import { humanize } from '@/lib/format';
import { subtleTransition } from '@/lib/motion';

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

const isLive = computed(() => props.status === 'in_progress');
</script>

<template>
    <motion.span
        :key="status"
        class="hs-badge"
        :data-tone="meta.tone"
        :initial="{ opacity: 0.7, scale: 0.96 }"
        :animate="{ opacity: 1, scale: 1 }"
        :transition="subtleTransition(0, 0.16)"
    >
        <span aria-hidden="true">{{ meta.glyph }}</span>
        <span>{{ label ?? humanize(status) }}</span>
        <span v-if="isLive" class="hs-live-dot" aria-hidden="true" />
    </motion.span>
</template>
