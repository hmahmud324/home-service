<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime, humanize } from '@/lib/format';

interface DisputeEvent {
    id: number;
    type: string;
    actor: string | null;
    from_status: string | null;
    to_status: string;
    from_assigned_admin: string | null;
    to_assigned_admin: string | null;
    resolution_notes: string | null;
    note: string | null;
    created_at: string;
}

const props = defineProps<{
    dispute: {
        id: number;
        order: {
            order_number: string | null;
            status: string | null;
            customer_name: string | null;
            provider_name: string | null;
        };
        opened_by: string | null;
        assigned_admin_id: number | null;
        assigned_admin: string | null;
        closed_by: string | null;
        category: string;
        description: string;
        status: string;
        resolution_notes: string | null;
        closed_at: string | null;
        created_at: string;
        events: DisputeEvent[];
    };
    statuses: { value: string; label: string }[];
    admins: { id: number; name: string }[];
}>();

const form = useForm({
    status: props.dispute.status,
    assigned_admin_id: props.dispute.assigned_admin_id,
    resolution_notes: props.dispute.resolution_notes ?? '',
});

function statusLabel(status: string): string {
    return (
        props.statuses.find((option) => option.value === status)?.label ??
        status
    );
}

function update(): void {
    if (
        ['resolved', 'rejected'].includes(form.status) &&
        form.status !== props.dispute.status &&
        !window.confirm(
            `Mark this dispute ${statusLabel(form.status).toLowerCase()}?`,
        )
    ) {
        return;
    }

    form.put(`/admin/disputes/${props.dispute.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <MarketplaceLayout title="Dispute details">
        <Link href="/admin/disputes" class="hs-link text-sm">All disputes</Link>
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <h1 class="hs-h1">Dispute for {{ dispute.order.order_number }}</h1>
            <StatusBadge :status="dispute.status" />
        </div>
        <ErrorSummary class="mt-4" />

        <div class="mt-5 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="grid gap-6">
                <section class="hs-card p-5">
                    <h2 class="hs-h2">Case details</h2>
                    <dl class="mt-3 grid grid-cols-[9rem_1fr] gap-y-2 text-sm">
                        <dt class="hs-muted">Category</dt>
                        <dd>{{ dispute.category }}</dd>
                        <dt class="hs-muted">Order status</dt>
                        <dd>
                            {{
                                dispute.order.status
                                    ? humanize(dispute.order.status)
                                    : '—'
                            }}
                        </dd>
                        <dt class="hs-muted">Customer</dt>
                        <dd>{{ dispute.order.customer_name ?? '—' }}</dd>
                        <dt class="hs-muted">Provider</dt>
                        <dd>{{ dispute.order.provider_name ?? '—' }}</dd>
                        <dt class="hs-muted">Opened by</dt>
                        <dd>{{ dispute.opened_by ?? '—' }}</dd>
                        <dt class="hs-muted">Opened</dt>
                        <dd>{{ formatDateTime(dispute.created_at) }}</dd>
                        <dt class="hs-muted">Assigned to</dt>
                        <dd>{{ dispute.assigned_admin ?? 'Unassigned' }}</dd>
                        <dt v-if="dispute.closed_at" class="hs-muted">
                            Closed by
                        </dt>
                        <dd v-if="dispute.closed_at">
                            {{ dispute.closed_by ?? '—' }} ·
                            {{ formatDateTime(dispute.closed_at) }}
                        </dd>
                    </dl>
                    <p class="mt-4 text-sm whitespace-pre-wrap">
                        {{ dispute.description }}
                    </p>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">Internal event history</h2>
                    <ol v-if="dispute.events.length" class="mt-3 grid gap-4">
                        <li
                            v-for="event in dispute.events"
                            :key="event.id"
                            class="border-l-2 border-current pl-4"
                        >
                            <p class="font-medium">
                                {{ event.type.replaceAll('_', ' ') }}
                                <span class="hs-muted font-normal">
                                    · {{ event.actor ?? 'Unknown admin' }}
                                </span>
                            </p>
                            <p class="hs-muted text-xs">
                                {{ formatDateTime(event.created_at) }}
                            </p>
                            <p class="mt-1 text-sm">
                                Status:
                                {{
                                    event.from_status
                                        ? `${event.from_status} → ${event.to_status}`
                                        : event.to_status
                                }}
                            </p>
                            <p
                                v-if="
                                    event.from_assigned_admin !==
                                    event.to_assigned_admin
                                "
                                class="mt-1 text-sm"
                            >
                                Assignment:
                                {{ event.from_assigned_admin ?? 'Unassigned' }}
                                →
                                {{ event.to_assigned_admin ?? 'Unassigned' }}
                            </p>
                            <p v-if="event.note" class="mt-1 text-sm">
                                {{ event.note }}
                            </p>
                            <p
                                v-if="event.resolution_notes"
                                class="mt-1 text-sm whitespace-pre-wrap"
                            >
                                Resolution notes: {{ event.resolution_notes }}
                            </p>
                        </li>
                    </ol>
                    <p v-else class="hs-muted mt-2 text-sm">
                        No history has been recorded.
                    </p>
                </section>
            </div>

            <section class="hs-card h-fit p-5">
                <h2 class="hs-h2">Manage dispute</h2>
                <form class="mt-3 grid gap-3" @submit.prevent="update">
                    <Field
                        label="Status"
                        for-id="dispute-status"
                        :error="form.errors.status"
                    >
                        <select
                            id="dispute-status"
                            v-model="form.status"
                            class="hs-input"
                        >
                            <option
                                v-for="status in statuses"
                                :key="status.value"
                                :value="status.value"
                            >
                                {{ status.label }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        label="Assigned admin"
                        for-id="dispute-assignee"
                        :error="form.errors.assigned_admin_id"
                    >
                        <select
                            id="dispute-assignee"
                            v-model="form.assigned_admin_id"
                            class="hs-input"
                        >
                            <option :value="null">Unassigned</option>
                            <option
                                v-for="admin in admins"
                                :key="admin.id"
                                :value="admin.id"
                            >
                                {{ admin.name }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        label="Internal resolution notes"
                        for-id="resolution-notes"
                        :error="form.errors.resolution_notes"
                        hint="Visible only to admins."
                    >
                        <textarea
                            id="resolution-notes"
                            v-model="form.resolution_notes"
                            class="hs-input"
                            rows="5"
                            maxlength="5000"
                        />
                    </Field>
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="form.processing"
                    >
                        Save dispute
                    </button>
                </form>
            </section>
        </div>
    </MarketplaceLayout>
</template>
