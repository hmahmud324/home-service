<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDuration, formatMoney } from '@/lib/format';
import type { ServiceCard, SharedProps } from '@/types/marketplace';

defineProps<{ service: ServiceCard }>();

const page = usePage();
const role = computed(
    () => (page.props as unknown as SharedProps).auth?.user?.role ?? null,
);
const canBook = computed(
    () => role.value === null || role.value === 'customer',
);
</script>

<template>
    <MarketplaceLayout :title="service.name">
        <Link href="/services" class="hs-link text-sm">All services</Link>

        <article class="hs-card mt-3 p-6">
            <p class="hs-muted text-sm">{{ service.category?.name }}</p>
            <h1 class="hs-h1 mt-1">{{ service.name }}</h1>
            <p v-if="service.description" class="mt-3 max-w-prose">
                {{ service.description }}
            </p>

            <dl class="mt-5 grid max-w-md grid-cols-2 gap-y-2 text-sm">
                <dt class="hs-muted">Price</dt>
                <dd class="text-right text-lg font-bold">
                    {{ formatMoney(service.base_price) }}
                </dd>
                <dt class="hs-muted">Visiting fee</dt>
                <dd class="text-right">
                    {{ formatMoney(service.visiting_fee) }}
                </dd>
                <dt class="hs-muted">Usual duration</dt>
                <dd class="text-right">
                    {{ formatDuration(service.estimated_duration_minutes) }}
                </dd>
            </dl>

            <div class="mt-6">
                <Link
                    v-if="canBook"
                    :href="`/book?service=${service.id}`"
                    class="hs-btn hs-btn-accent"
                    >Book this service</Link
                >
                <p v-else class="hs-muted text-sm">
                    Sign in with a customer account to book.
                </p>
            </div>
        </article>
    </MarketplaceLayout>
</template>
