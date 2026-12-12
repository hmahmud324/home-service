<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { motion } from 'motion-v';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import { navPillTransition } from '@/lib/motion';
import type { OrderSummary, Paginated } from '@/types/marketplace';

defineProps<{ orders: Paginated<OrderSummary>; tab: string }>();

const tabs = [
    { key: 'all', label: 'All' },
    { key: 'active', label: 'Upcoming and in progress' },
    { key: 'completed', label: 'Completed' },
    { key: 'cancelled', label: 'Cancelled' },
];
</script>

<template>
    <MarketplaceLayout :title="$t('My orders')">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="hs-h1">{{ $t('My orders') }}</h1>
            <Link href="/book" class="hs-btn hs-btn-accent">{{
                $t('Book a service')
            }}</Link>
        </div>

        <nav class="hs-nav mt-4" :aria-label="$t('Order filters')">
            <Link
                v-for="t in tabs"
                :key="t.key"
                :href="`/customer/orders?tab=${t.key}`"
                :aria-current="tab === t.key ? 'page' : undefined"
                class="relative !bg-transparent"
            >
                <motion.span
                    v-if="tab === t.key"
                    layout-id="orders-tab-pill"
                    class="absolute inset-0 rounded-lg bg-[var(--hs-green-soft)]"
                    :transition="navPillTransition"
                    aria-hidden="true"
                />
                <span class="relative z-10">{{ t.label }}</span>
            </Link>
        </nav>

        <div v-if="orders.data.length" class="hs-card mt-4">
            <div class="hs-table-wrap">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('Order') }}</th>
                            <th>{{ $t('When') }}</th>
                            <th>{{ $t('Provider') }}</th>
                            <th>{{ $t('Status') }}</th>
                            <th class="text-right">{{ $t('Total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="o in orders.data" :key="o.order_number">
                            <td>
                                <Link
                                    :href="`/customer/orders/${o.order_number}`"
                                    class="hs-link"
                                    >{{ o.order_number }}</Link
                                >
                            </td>
                            <td>
                                {{ formatDate(o.scheduled_date)
                                }}<span class="hs-muted block text-xs">{{
                                    o.time_slot
                                }}</span>
                            </td>
                            <td>{{ o.provider_name ?? 'Not assigned yet' }}</td>
                            <td>
                                <StatusBadge
                                    :status="o.status.value"
                                    :label="o.status.label"
                                />
                            </td>
                            <td class="text-right">
                                {{ formatMoney(o.total_amount, o.currency) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <EmptyState
            v-else
            class="mt-4"
            :title="$t('No orders here')"
            hint="Bookings you make will appear in this list."
        />

        <Pagination :links="orders.links" />
    </MarketplaceLayout>
</template>
