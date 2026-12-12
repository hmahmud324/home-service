<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import MotionReveal from '@/components/marketplace/MotionReveal.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatMoney } from '@/lib/format';

defineProps<{
    metrics: {
        customers: number;
        providers: number;
        pending_providers: number;
        orders_today: number;
        awaiting_provider: number;
        completed_revenue: string;
        completed_commission: string;
    };
    ordersByStatus: { value: string; label: string; total: number }[];
}>();
</script>

<template>
    <MarketplaceLayout :title="$t('Admin dashboard')">
        <h1 class="hs-h1">{{ $t('Overview') }}</h1>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <MotionReveal :index="0">
                <Link
                    href="/admin/orders?status=pending"
                    class="hs-card hs-card-interactive block h-full p-4 no-underline"
                >
                    <p class="hs-muted text-sm">
                        {{ $t('Waiting for a provider') }}
                    </p>
                    <p class="text-3xl font-bold">
                        {{ metrics.awaiting_provider }}
                    </p>
                </Link>
            </MotionReveal>
            <MotionReveal :index="1">
                <Link
                    href="/admin/providers?status=pending"
                    class="hs-card hs-card-interactive block h-full p-4 no-underline"
                >
                    <p class="hs-muted text-sm">
                        {{ $t('Providers to verify') }}
                    </p>
                    <p class="text-3xl font-bold">
                        {{ metrics.pending_providers }}
                    </p>
                </Link>
            </MotionReveal>
            <MotionReveal :index="2" class="hs-card p-4">
                <p class="hs-muted text-sm">{{ $t('Jobs scheduled today') }}</p>
                <p class="text-3xl font-bold">{{ metrics.orders_today }}</p>
            </MotionReveal>
            <MotionReveal :index="3" class="hs-card p-4">
                <p class="hs-muted text-sm">
                    {{ $t('Customers · active providers') }}
                </p>
                <p class="text-3xl font-bold">
                    {{ metrics.customers }} · {{ metrics.providers }}
                </p>
            </MotionReveal>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="hs-card p-5">
                <h2 class="hs-h2">{{ $t('Orders by status') }}</h2>
                <ul class="mt-3 grid gap-2">
                    <li
                        v-for="s in ordersByStatus"
                        :key="s.value"
                        class="flex items-center justify-between"
                    >
                        <Link :href="`/admin/orders?status=${s.value}`"
                            ><StatusBadge :status="s.value" :label="s.label"
                        /></Link>
                        <span class="font-semibold">{{ s.total }}</span>
                    </li>
                </ul>
            </section>

            <section class="hs-card p-5">
                <h2 class="hs-h2">{{ $t('Completed orders') }}</h2>
                <dl class="mt-3 grid grid-cols-2 gap-y-2">
                    <dt class="hs-muted">{{ $t('Order value') }}</dt>
                    <dd class="text-right font-semibold">
                        {{ formatMoney(metrics.completed_revenue) }}
                    </dd>
                    <dt class="hs-muted">{{ $t('Platform commission') }}</dt>
                    <dd class="text-right font-semibold">
                        {{ formatMoney(metrics.completed_commission) }}
                    </dd>
                </dl>
                <p class="hs-muted mt-3 text-sm">
                    {{
                        $t(
                            'Payments and payouts are not tracked yet, so these are booking totals, not cash received.',
                        )
                    }}
                </p>
            </section>
        </div>
    </MarketplaceLayout>
</template>
