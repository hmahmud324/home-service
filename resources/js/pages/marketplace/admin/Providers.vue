<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types/marketplace';

interface ProviderRow {
    id: number;
    name: string | null;
    email: string | null;
    status: string;
    submitted_at: string | null;
    has_nid: boolean;
    services_count: number;
    areas_count: number;
}

defineProps<{
    providers: Paginated<ProviderRow>;
    status: string;
    statuses: { value: string; label: string }[];
}>();
</script>

<template>
    <MarketplaceLayout :title="$t('Providers')">
        <h1 class="hs-h1">{{ $t('Providers') }}</h1>

        <nav class="hs-nav mt-4" :aria-label="$t('Provider filters')">
            <Link
                v-for="s in statuses"
                :key="s.value"
                :href="`/admin/providers?status=${s.value}`"
                :aria-current="status === s.value ? 'page' : undefined"
                >{{ s.label }}</Link
            >
            <Link
                href="/admin/providers?status=all"
                :aria-current="status === 'all' ? 'page' : undefined"
                >{{ $t('All') }}</Link
            >
        </nav>

        <div v-if="providers.data.length" class="hs-card mt-4">
            <div class="hs-table-wrap">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('Provider') }}</th>
                            <th>{{ $t('Status') }}</th>
                            <th>{{ $t('NID') }}</th>
                            <th>{{ $t('Services') }}</th>
                            <th>{{ $t('Areas') }}</th>
                            <th>{{ $t('Submitted') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in providers.data" :key="p.id">
                            <td>
                                <Link
                                    :href="`/admin/providers/${p.id}`"
                                    class="hs-link"
                                    >{{ p.name }}</Link
                                >
                                <span class="hs-muted block text-xs">{{
                                    p.email
                                }}</span>
                            </td>
                            <td><StatusBadge :status="p.status" /></td>
                            <td>{{ p.has_nid ? 'Submitted' : 'Missing' }}</td>
                            <td>{{ p.services_count }}</td>
                            <td>{{ p.areas_count }}</td>
                            <td>
                                {{
                                    p.submitted_at
                                        ? formatDateTime(p.submitted_at)
                                        : '—'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <EmptyState
            v-else
            class="mt-4"
            :title="$t('No providers in this list')"
        />

        <Pagination :links="providers.links" />
    </MarketplaceLayout>
</template>
