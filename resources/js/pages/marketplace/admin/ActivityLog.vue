<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Field from '@/components/marketplace/Field.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types/marketplace';

interface ActivityRow {
    id: number;
    actor: string | null;
    actor_email: string | null;
    action: string;
    subject_type: string | null;
    subject_id: number | null;
    details: Record<string, string | boolean> | null;
    method: string;
    response_status: number;
    created_at: string;
}

const props = defineProps<{
    logs: Paginated<ActivityRow>;
    filters: { action: string };
}>();

const form = useForm({ action: props.filters.action });

function detailsText(details: ActivityRow['details']): string {
    if (!details) return '—';

    return Object.entries(details)
        .map(([key, value]) => `${key.replaceAll('_', ' ')}: ${String(value)}`)
        .join(' · ');
}

function filter(): void {
    form.get('/admin/activity-log', {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <MarketplaceLayout :title="$t('Admin activity log')">
        <h1 class="hs-h1">{{ $t('Admin activity log') }}</h1>
        <p class="hs-muted mt-1 text-sm">
            {{
                $t(
                    'Records admin state-change requests and their HTTP response status. Request bodies and sensitive values are not stored.',
                )
            }}
        </p>

        <form class="mt-4 max-w-xl" @submit.prevent="filter">
            <Field :label="$t('Action route')" for-id="activity-action">
                <div class="flex gap-2">
                    <input
                        id="activity-action"
                        v-model="form.action"
                        class="hs-input"
                        maxlength="160"
                        placeholder="admin.users.update"
                    />
                    <button type="submit" class="hs-btn hs-btn-primary">
                        {{ $t('Filter') }}
                    </button>
                </div>
            </Field>
        </form>

        <div v-if="logs.data.length" class="hs-card mt-4">
            <div class="hs-table-wrap">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('When') }}</th>
                            <th>{{ $t('Admin') }}</th>
                            <th>{{ $t('Action') }}</th>
                            <th>{{ $t('Subject') }}</th>
                            <th>{{ $t('Request') }}</th>
                            <th>{{ $t('Safe details') }}</th>
                            <th>{{ $t('HTTP status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="log in logs.data" :key="log.id">
                            <td>{{ formatDateTime(log.created_at) }}</td>
                            <td>
                                {{ log.actor ?? 'Unknown admin' }}
                                <span class="hs-muted block text-xs">{{
                                    log.actor_email
                                }}</span>
                            </td>
                            <td class="font-mono text-xs">{{ log.action }}</td>
                            <td>
                                {{
                                    log.subject_type
                                        ? `${log.subject_type} #${log.subject_id}`
                                        : '—'
                                }}
                            </td>
                            <td>{{ log.method }}</td>
                            <td>{{ detailsText(log.details) }}</td>
                            <td>{{ log.response_status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <EmptyState
            v-else
            class="mt-4"
            :title="$t('No admin activity recorded')"
        />
        <Pagination :links="logs.links" />
    </MarketplaceLayout>
</template>
