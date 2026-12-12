<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types/marketplace';

interface DisputeRow {
    id: number;
    order_number: string | null;
    customer_name: string | null;
    category: string;
    status: string;
    assigned_admin: string | null;
    created_at: string;
}

const props = defineProps<{
    disputes: Paginated<DisputeRow>;
    filters: { status: string; q: string };
    statuses: { value: string; label: string }[];
}>();

const form = useForm({
    status: props.filters.status,
    q: props.filters.q,
});

function filter(): void {
    router.get(
        '/admin/disputes',
        {
            status: form.status || undefined,
            q: form.q || undefined,
        },
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <MarketplaceLayout :title="$t('Disputes')">
        <h1 class="hs-h1">{{ $t('Disputes') }}</h1>
        <ErrorSummary class="mt-4" />

        <form
            class="hs-card mt-5 grid gap-3 p-5 sm:grid-cols-3"
            @submit.prevent="filter"
        >
            <Field :label="$t('Status')" for-id="dispute-status">
                <select
                    id="dispute-status"
                    v-model="form.status"
                    class="hs-input"
                >
                    <option value="">{{ $t('All statuses') }}</option>
                    <option
                        v-for="status in statuses"
                        :key="status.value"
                        :value="status.value"
                    >
                        {{ status.label }}
                    </option>
                </select>
            </Field>
            <Field :label="$t('Search')" for-id="dispute-search">
                <input
                    id="dispute-search"
                    v-model="form.q"
                    class="hs-input"
                    :placeholder="$t('Order number or category')"
                />
            </Field>
            <div class="flex items-end">
                <button type="submit" class="hs-btn hs-btn-primary">
                    {{ $t('Apply filters') }}
                </button>
            </div>
        </form>

        <div v-if="disputes.data.length" class="mt-5">
            <div class="hs-table-wrap">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('Order') }}</th>
                            <th>{{ $t('Category') }}</th>
                            <th>{{ $t('Status') }}</th>
                            <th>{{ $t('Customer') }}</th>
                            <th>{{ $t('Assigned admin') }}</th>
                            <th>{{ $t('Opened') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="dispute in disputes.data" :key="dispute.id">
                            <td>
                                <Link
                                    :href="`/admin/disputes/${dispute.id}`"
                                    class="hs-link"
                                >
                                    {{ dispute.order_number }}
                                </Link>
                            </td>
                            <td>{{ dispute.category }}</td>
                            <td>
                                <StatusBadge :status="dispute.status" />
                            </td>
                            <td>{{ dispute.customer_name ?? '—' }}</td>
                            <td>
                                {{ dispute.assigned_admin ?? 'Unassigned' }}
                            </td>
                            <td>{{ formatDateTime(dispute.created_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :links="disputes.links" />
        </div>
        <p v-else class="hs-muted mt-5">
            {{ $t('No disputes match these filters.') }}
        </p>
    </MarketplaceLayout>
</template>
