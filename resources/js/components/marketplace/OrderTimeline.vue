<script setup lang="ts">
import { motion } from 'motion-v';
import { formatDateTime } from '@/lib/format';
import {
    staggerDelay,
    subtleLiftAnimate,
    subtleLiftInitial,
    subtleTransition,
} from '@/lib/motion';
import type { TimelineEntry } from '@/types/marketplace';

defineProps<{ entries: TimelineEntry[]; timezone: string }>();
</script>

<template>
    <ol class="hs-timeline">
        <motion.li
            v-for="(e, i) in entries"
            :key="`${e.at}-${e.to}`"
            :initial="subtleLiftInitial"
            :animate="subtleLiftAnimate"
            :transition="subtleTransition(staggerDelay(i, 0.04, 0.24), 0.2)"
        >
            <p class="font-semibold">{{ e.to }}</p>
            <p class="hs-muted text-sm">
                {{ formatDateTime(e.at, timezone)
                }}<template v-if="e.by"> by {{ e.by }}</template>
            </p>
            <p v-if="e.reason" class="text-sm">{{ e.reason }}</p>
        </motion.li>
    </ol>
</template>
