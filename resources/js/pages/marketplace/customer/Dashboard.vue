<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import MotionReveal from '@/components/marketplace/MotionReveal.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { OrderSummary } from '@/types/marketplace';

defineProps<{
    upcoming: OrderSummary[];
    orderCount: number;
    addressCount: number;
}>();
</script>

<template>
    <MarketplaceLayout :title="$t('Dashboard')">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="hs-h1">{{ $t('Your bookings') }}</h1>
            <Link href="/book" class="hs-btn hs-btn-accent">{{
                $t('Book a service')
            }}</Link>
        </div>

        <div v-if="addressCount === 0" class="hs-alert mt-4" data-tone="warn">
            {{ $t('You have no saved address yet.') }}
            <Link href="/customer/addresses" class="hs-link">{{
                $t('Add one')
            }}</Link>
            {{ $t('before your first booking.') }}
        </div>

        <section class="mt-6" aria-labelledby="upcoming">
            <h2 id="upcoming" class="hs-h2">
                {{ $t('In progress and upcoming') }}
            </h2>

            <div v-if="upcoming.length" class="mt-3 grid gap-3">
                <MotionReveal
                    v-for="(o, i) in upcoming"
                    :key="o.order_number"
                    :index="i"
                >
                    <Link
                        :href="`/customer/orders/${o.order_number}`"
                        class="hs-card hs-card-interactive block p-4 no-underline"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="font-semibold">{{ o.order_number }}</p>
                            <StatusBadge
                                :status="o.status.value"
                                :label="o.status.label"
                            />
                        </div>
                        <p class="hs-muted mt-1 text-sm">
                            {{ formatDate(o.scheduled_date) }},
                            {{ o.time_slot }}
                        </p>
                        <p class="mt-1 text-sm">
                            {{ formatMoney(o.total_amount, o.currency)
                            }}<span v-if="o.provider_name">
                                · {{ o.provider_name }}</span
                            >
                        </p>
                    </Link>
                </MotionReveal>
            </div>
            <EmptyState
                v-else
                class="mt-3"
                :title="$t('Nothing booked right now')"
                hint="Pick a service and a time that suits you."
            >
                <Link href="/services" class="hs-btn hs-btn-primary">{{
                    $t('Browse services')
                }}</Link>
            </EmptyState>
        </section>

        <p class="hs-muted mt-6 text-sm">
            {{ orderCount }} {{ $t('bookings in total ·') }}
            <Link href="/customer/orders" class="hs-link">{{
                $t('see all')
            }}</Link>
        </p>
    </MarketplaceLayout>
</template>
