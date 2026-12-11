<script setup lang="ts">
import { formatDateTime } from '@/lib/format';
import type { TimelineEntry } from '@/types/marketplace';

defineProps<{ entries: TimelineEntry[]; timezone: string }>();
</script>

<template>
    <ol class="hs-timeline">
        <li v-for="(e, i) in entries" :key="i">
            <p class="font-semibold">{{ e.to }}</p>
            <p class="hs-muted text-sm">
                {{ formatDateTime(e.at, timezone)
                }}<template v-if="e.by"> by {{ e.by }}</template>
            </p>
            <p v-if="e.reason" class="text-sm">{{ e.reason }}</p>
        </li>
    </ol>
</template>
