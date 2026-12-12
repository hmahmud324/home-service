<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { OrderSummary, Paginated } from '@/types/marketplace';

const props = defineProps<{
    orders: Paginated<OrderSummary>;
    filters: { status: string; q: string };
    statuses: { value: string; label: string }[];
}>();

const form = reactive({ status: props.filters.status, q: props.filters.q });

function apply(): void {
    const query: Record<string, string> = {};
    if (form.status) query.status = form.status;
    if (form.q) query.q = form.q;
    router.get('/admin/orders', query, { preserveState: true });
}
</script>

<template>
    <MarketplaceLayout :title="$t('Orders')">
        <h1 class="hs-h1">{{ $t('Orders') }}</h1>

        <form
            class="hs-card mt-4 flex flex-col gap-3 p-4 sm:flex-row sm:items-end"
            role="search"
            @submit.prevent="apply"
        >
            <div class="flex-1">
                <label class="hs-label" for="q">{{ $t('Order number') }}</label>
                <input
                    id="q"
                    v-model="form.q"
                    class="hs-input"
                    type="search"
                    placeholder="HS-261130-…"
                />
            </div>
            <div class="sm:w-60">
                <label class="hs-label" for="status">{{ $t('Status') }}</label>
                <select id="status" v-model="form.status" class="hs-input">
                    <option value="">{{ $t('All statuses') }}</option>
                    <option
                        v-for="s in statuses"
                        :key="s.value"
                        :value="s.value"
                    >
                        {{ s.label }}
                    </option>
                </select>
            </div>
            <button type="submit" class="hs-btn hs-btn-primary">
                {{ $t('Filter') }}
            </button>
        </form>

        <div v-if="orders.data.length" class="hs-card mt-4">
            <div class="hs-table-wrap">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('Order') }}</th>
                            <th>{{ $t('When') }}</th>
                            <th>{{ $t('Customer') }}</th>
                            <th>{{ $t('Provider') }}</th>
                            <th>{{ $t('Status') }}</th>
                            <th class="text-right">{{ $t('Total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="o in orders.data" :key="o.order_number">
                            <td>
                                <Link
                                    :href="`/admin/orders/${o.order_number}`"
                                    class="hs-link"
                                    >{{ o.order_number }}</Link
                                >
                            </td>
                            <td>
                                {{ formatDate(o.scheduled_date)
                                }}<span class="hs-muted block text-xs"
                                    >{{ o.time_slot }} · {{ o.area }}</span
                                >
                            </td>
                            <td>{{ o.customer_name }}</td>
                            <td>{{ o.provider_name ?? '—' }}</td>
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
            :title="$t('No orders match these filters')"
        />

        <Pagination :links="orders.links" />
    </MarketplaceLayout>
</template>
