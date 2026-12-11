<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { formatDuration, formatMoney } from '@/lib/format';
import type { ServiceCard } from '@/types/marketplace';

defineProps<{ service: ServiceCard }>();
</script>

<template>
    <Link
        :href="`/services/${service.slug}`"
        class="hs-card block p-4 no-underline"
    >
        <p class="hs-muted text-xs">{{ service.category?.name }}</p>
        <p class="mt-0.5 font-semibold">{{ service.name }}</p>
        <p class="mt-2 text-lg font-bold">
            {{ formatMoney(service.base_price) }}
        </p>
        <p class="hs-muted text-xs">
            + {{ formatMoney(service.visiting_fee) }} visiting fee · about
            {{ formatDuration(service.estimated_duration_minutes) }}
        </p>
    </Link>
</template>
