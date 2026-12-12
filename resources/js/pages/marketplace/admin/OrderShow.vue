<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import OrderSummary from '@/components/marketplace/OrderSummary.vue';
import OrderTimeline from '@/components/marketplace/OrderTimeline.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { OrderDetail, SharedProps } from '@/types/marketplace';

interface Candidate {
    id: number;
    name: string | null;
    avg_rating: string;
    experience_years: number | null;
}

interface DisputeSummary {
    id: number;
    category: string;
    status: string;
    opened_by: string | null;
    assigned_admin: string | null;
    created_at: string;
}

interface RefundEntry {
    id: number;
    amount: string;
    commissionable_amount: string;
    commission_reversed_amount: string;
    reason: string;
    admin: string | null;
    created_at: string;
    gateway_refund_reference: string | null;
}

interface GatewayRefundEntry {
    id: number;
    amount: string;
    status: string;
    refund_reference: string | null;
    reason: string;
    admin: string | null;
    created_at: string;
}

interface GatewayPaymentAttempt {
    id: number;
    amount: string;
    bank_transaction_id: string | null;
    remaining_amount: string;
    refunds: GatewayRefundEntry[];
}

const props = defineProps<{
    order: OrderDetail;
    candidates: Candidate[];
    disputes: DisputeSummary[];
    refunds: {
        can_record: boolean;
        method: 'cash' | 'sslcommerz' | null;
        remaining_amount: string;
        remaining_commissionable_amount: string;
        entries: RefundEntry[];
        gateway_attempts: GatewayPaymentAttempt[];
    };
}>();

const page = usePage();
const timezone = computed(
    () =>
        (page.props as unknown as SharedProps).marketplace?.timezone ??
        'Asia/Dhaka',
);

const providerId = ref<number | null>(null);
const reassignReason = ref('');
const cancelReason = ref('');
const busy = ref(false);
const disputeForm = useForm({
    category: '',
    description: '',
});
const refundForm = useForm({
    amount: '',
    commissionable_amount: '',
    payment_attempt_id: null as number | null,
    reason: '',
    idempotency_key: '',
});

function post(
    action: 'assign' | 'reassign' | 'cancel',
    data: Record<string, string | number | null>,
    confirmText?: string,
): void {
    if (confirmText && !window.confirm(confirmText)) return;

    router.post(`/admin/orders/${props.order.order_number}/${action}`, data, {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onSuccess: () => {
            providerId.value = null;
            reassignReason.value = '';
            cancelReason.value = '';
        },
    });
}

function openDispute(): void {
    disputeForm.post(`/admin/orders/${props.order.order_number}/disputes`, {
        preserveScroll: true,
        onSuccess: () => disputeForm.reset(),
    });
}

function recordRefund(): void {
    const message =
        props.refunds.method === 'sslcommerz'
            ? `Request an SSLCOMMERZ refund of ${formatMoney(refundForm.amount, props.order.currency)}? The payment record updates only after gateway confirmation.`
            : `Confirm that the provider returned ${formatMoney(refundForm.amount, props.order.currency)} to the customer outside the app?`;

    if (!window.confirm(message)) {
        return;
    }

    refundForm.idempotency_key = crypto.randomUUID();
    refundForm.post(`/admin/orders/${props.order.order_number}/refunds`, {
        preserveScroll: true,
        onSuccess: () => {
            refundForm.reset();
            refundForm.idempotency_key = '';
        },
    });
}
</script>

<template>
    <MarketplaceLayout :title="`Order ${order.order_number}`">
        <Link href="/admin/orders" class="hs-link text-sm">{{
            $t('All orders')
        }}</Link>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <h1 class="hs-h1">{{ order.order_number }}</h1>
            <StatusBadge
                :status="order.status.value"
                :label="order.status.label"
            />
        </div>
        <p class="hs-muted mt-1 text-sm">
            {{ order.customer?.name }} · {{ order.customer?.email }}
        </p>

        <ErrorSummary class="mt-4" />

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="grid gap-6">
                <OrderSummary :order="order" />

                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Disputes') }}</h2>
                    <form class="mt-3 grid gap-3" @submit.prevent="openDispute">
                        <Field
                            :label="$t('Category')"
                            for-id="dispute-category"
                            :error="disputeForm.errors.category"
                        >
                            <input
                                id="dispute-category"
                                v-model="disputeForm.category"
                                class="hs-input"
                                maxlength="80"
                                required
                            />
                        </Field>
                        <Field
                            :label="$t('Description')"
                            for-id="dispute-description"
                            :error="disputeForm.errors.description"
                        >
                            <textarea
                                id="dispute-description"
                                v-model="disputeForm.description"
                                class="hs-input"
                                rows="3"
                                maxlength="5000"
                                required
                            />
                        </Field>
                        <button
                            type="submit"
                            class="hs-btn hs-btn-primary"
                            :disabled="disputeForm.processing"
                        >
                            {{ $t('Open dispute') }}
                        </button>
                    </form>

                    <ul v-if="disputes.length" class="mt-5 grid gap-2">
                        <li
                            v-for="dispute in disputes"
                            :key="dispute.id"
                            class="flex flex-wrap items-center justify-between gap-2 border-t pt-3"
                        >
                            <div>
                                <Link
                                    :href="`/admin/disputes/${dispute.id}`"
                                    class="hs-link font-medium"
                                >
                                    {{ dispute.category }}
                                </Link>
                                <p class="hs-muted text-xs">
                                    {{ $t('Opened by') }}
                                    {{ dispute.opened_by ?? 'unknown' }} ·
                                    {{ dispute.assigned_admin ?? 'Unassigned' }}
                                </p>
                            </div>
                            <StatusBadge :status="dispute.status" />
                        </li>
                    </ul>
                    <p v-else class="hs-muted mt-3 text-sm">
                        {{ $t('No disputes have been opened for this order.') }}
                    </p>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">
                        {{
                            refunds.method === 'sslcommerz'
                                ? 'SSLCOMMERZ refunds'
                                : 'Cash refunds'
                        }}
                    </h2>
                    <p class="hs-muted mt-2 text-sm">
                        {{ $t('Remaining refundable amount:') }}
                        {{
                            formatMoney(
                                refunds.remaining_amount,
                                order.currency,
                            )
                        }}.
                        <template v-if="refunds.method === 'sslcommerz'">
                            {{
                                $t(
                                    'Gateway refunds are recorded only after SSLCOMMERZ confirms completion.',
                                )
                            }}
                        </template>
                        <template v-else>
                            {{
                                $t(
                                    'The provider returns cash outside the app; record it here only after confirming the customer received it.',
                                )
                            }}
                        </template>
                    </p>
                    <form
                        v-if="refunds.can_record"
                        class="mt-4 grid max-w-xl gap-3"
                        @submit.prevent="recordRefund"
                    >
                        <Field
                            v-if="refunds.method === 'sslcommerz'"
                            :label="$t('Gateway transaction')"
                            for-id="refund-payment-attempt"
                            :error="refundForm.errors.payment_attempt_id"
                        >
                            <select
                                id="refund-payment-attempt"
                                v-model.number="refundForm.payment_attempt_id"
                                class="hs-input"
                                required
                            >
                                <option :value="null" disabled>
                                    {{ $t('Select a captured transaction') }}
                                </option>
                                <option
                                    v-for="attempt in refunds.gateway_attempts.filter(
                                        (entry) =>
                                            Number(entry.remaining_amount) > 0,
                                    )"
                                    :key="attempt.id"
                                    :value="attempt.id"
                                >
                                    {{ attempt.bank_transaction_id }}
                                    {{ $t('· remaining') }}
                                    {{
                                        formatMoney(
                                            attempt.remaining_amount,
                                            order.currency,
                                        )
                                    }}
                                </option>
                            </select>
                        </Field>
                        <Field
                            :label="
                                refunds.method === 'sslcommerz'
                                    ? 'Gateway refund amount'
                                    : 'Total cash returned'
                            "
                            for-id="refund-amount"
                            :error="refundForm.errors.amount"
                            hint="Cannot exceed the remaining paid amount."
                        >
                            <input
                                id="refund-amount"
                                v-model="refundForm.amount"
                                class="hs-input"
                                inputmode="decimal"
                                autocomplete="off"
                                required
                            />
                        </Field>
                        <Field
                            :label="$t('Refunded service amount')"
                            for-id="refund-commissionable-amount"
                            :error="refundForm.errors.commissionable_amount"
                            :hint="`Service portion after discounts, excluding visiting fees. Remaining: ${formatMoney(refunds.remaining_commissionable_amount, order.currency)}. Commission is reversed proportionally to this amount.`"
                        >
                            <input
                                id="refund-commissionable-amount"
                                v-model="refundForm.commissionable_amount"
                                class="hs-input"
                                inputmode="decimal"
                                autocomplete="off"
                                required
                            />
                        </Field>
                        <Field
                            :label="$t('Reason')"
                            for-id="refund-reason"
                            :error="refundForm.errors.reason"
                        >
                            <textarea
                                id="refund-reason"
                                v-model="refundForm.reason"
                                class="hs-input"
                                rows="3"
                                maxlength="1000"
                                required
                            />
                        </Field>
                        <button
                            type="submit"
                            class="hs-btn hs-btn-primary"
                            :disabled="refundForm.processing"
                        >
                            {{
                                refunds.method === 'sslcommerz'
                                    ? 'Request gateway refund'
                                    : 'Record cash refund'
                            }}
                        </button>
                    </form>
                    <p v-else class="hs-muted mt-3 text-sm">
                        {{
                            $t(
                                'A refund is available only for a confirmed payment with remaining refundable value and either a cancellation or resolved dispute.',
                            )
                        }}
                    </p>

                    <div
                        v-if="refunds.method === 'sslcommerz'"
                        class="mt-5 grid gap-3"
                    >
                        <div
                            v-for="transaction in refunds.gateway_attempts"
                            :key="transaction.id"
                            class="border-t pt-3"
                        >
                            <p class="text-sm font-medium">
                                {{ $t('Gateway transaction') }}
                                {{
                                    transaction.bank_transaction_id ??
                                    'unavailable'
                                }}
                                ·
                                {{
                                    formatMoney(
                                        transaction.amount,
                                        order.currency,
                                    )
                                }}
                            </p>
                            <ul
                                v-if="transaction.refunds.length"
                                class="mt-2 grid gap-2"
                            >
                                <li
                                    v-for="attempt in transaction.refunds"
                                    :key="attempt.id"
                                    class="text-sm"
                                >
                                    {{
                                        formatMoney(
                                            attempt.amount,
                                            order.currency,
                                        )
                                    }}
                                    {{ $t('refund ·') }} {{ attempt.status }}
                                    <button
                                        v-if="
                                            attempt.status === 'pending' &&
                                            attempt.refund_reference
                                        "
                                        type="button"
                                        class="hs-link ml-2"
                                        @click="
                                            router.post(
                                                `/admin/orders/${order.order_number}/refunds/${attempt.id}/reconcile`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        "
                                    >
                                        {{ $t('Check gateway status') }}
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <ul v-if="refunds.entries.length" class="mt-5 grid gap-3">
                        <li
                            v-for="refund in refunds.entries"
                            :key="refund.id"
                            class="border-t pt-3 text-sm"
                        >
                            <p class="font-medium">
                                {{ formatMoney(refund.amount, order.currency) }}
                                {{ $t('refunded · commission reversed') }}
                                {{
                                    formatMoney(
                                        refund.commission_reversed_amount,
                                        order.currency,
                                    )
                                }}
                            </p>
                            <p
                                v-if="refund.gateway_refund_reference"
                                class="hs-muted text-xs"
                            >
                                {{ $t('SSLCOMMERZ reference:') }}
                                {{ refund.gateway_refund_reference }}
                            </p>
                            <p class="hs-muted text-xs">
                                {{ refund.admin ?? 'Unknown admin' }} ·
                                {{ formatDateTime(refund.created_at) }}
                            </p>
                            <p class="mt-1 whitespace-pre-wrap">
                                {{ refund.reason }}
                            </p>
                        </li>
                    </ul>
                    <p v-else class="hs-muted mt-3 text-sm">
                        {{ $t('No refunds recorded.') }}
                    </p>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Service address') }}</h2>
                    <p class="mt-2">
                        {{ order.address.address_line
                        }}<span v-if="order.address.unit"
                            >, {{ order.address.unit }}</span
                        >
                    </p>
                    <p class="hs-muted text-sm">
                        {{ order.address.area
                        }}<span v-if="order.address.landmark">
                            {{ $t('· near') }}
                            {{ order.address.landmark }}</span
                        >
                    </p>
                    <p v-if="order.address.contact_phone" class="mt-1 text-sm">
                        {{ order.address.contact_name }} ·
                        {{ order.address.contact_phone }}
                    </p>
                    <p v-if="order.customer_notes" class="mt-2 text-sm">
                        {{ $t('Customer notes:') }} {{ order.customer_notes }}
                    </p>
                </section>
            </div>

            <div class="grid h-fit gap-6">
                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Provider') }}</h2>
                    <p v-if="order.provider" class="mt-2">
                        {{ order.provider.name }}
                        <span class="hs-muted text-sm"
                            >{{ $t('· rating') }}
                            {{ order.provider.avg_rating }}</span
                        >
                    </p>
                    <p v-else class="hs-muted mt-2 text-sm">
                        {{ $t('No provider assigned.') }}
                    </p>

                    <div
                        v-if="
                            order.abilities.assign || order.abilities.reassign
                        "
                        class="mt-4 grid gap-2"
                    >
                        <label class="hs-label" for="provider">{{
                            order.abilities.reassign
                                ? 'Reassign to'
                                : 'Assign to'
                        }}</label>
                        <select
                            id="provider"
                            v-model="providerId"
                            class="hs-input"
                        >
                            <option :value="null" disabled>
                                {{
                                    candidates.length
                                        ? 'Choose a provider'
                                        : 'No eligible provider'
                                }}
                            </option>
                            <option
                                v-for="c in candidates"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }} {{ $t('· rating') }}
                                {{ c.avg_rating }}
                            </option>
                        </select>
                        <p class="hs-hint">
                            {{
                                $t(
                                    'Only approved providers who offer every service, cover this area and are free in this slot are listed.',
                                )
                            }}
                        </p>

                        <template v-if="order.abilities.reassign">
                            <label class="hs-label" for="reassign-reason">{{
                                $t('Reason for reassigning')
                            }}</label>
                            <input
                                id="reassign-reason"
                                v-model="reassignReason"
                                class="hs-input"
                                maxlength="300"
                            />
                            <button
                                type="button"
                                class="hs-btn hs-btn-primary"
                                :disabled="
                                    busy || !providerId || !reassignReason
                                "
                                @click="
                                    post(
                                        'reassign',
                                        {
                                            provider_id: providerId,
                                            reason: reassignReason,
                                        },
                                        'Reassign this order? The current provider is released.',
                                    )
                                "
                            >
                                {{ $t('Reassign provider') }}
                            </button>
                        </template>
                        <button
                            v-else
                            type="button"
                            class="hs-btn hs-btn-primary"
                            :disabled="busy || !providerId"
                            @click="post('assign', { provider_id: providerId })"
                        >
                            {{ $t('Assign provider') }}
                        </button>
                    </div>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Status history') }}</h2>
                    <OrderTimeline
                        class="mt-3"
                        :entries="order.timeline"
                        :timezone="timezone"
                    />
                    <p v-if="order.cancellation_reason" class="mt-2 text-sm">
                        {{ $t('Cancellation reason:') }}
                        {{ order.cancellation_reason }}
                    </p>
                </section>

                <section v-if="order.abilities.cancel" class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Cancel order') }}</h2>
                    <label class="hs-label mt-3" for="cancel-reason">{{
                        $t('Reason (required)')
                    }}</label>
                    <input
                        id="cancel-reason"
                        v-model="cancelReason"
                        class="hs-input"
                        maxlength="300"
                    />
                    <button
                        type="button"
                        class="hs-btn hs-btn-danger mt-3"
                        :disabled="busy || !cancelReason"
                        @click="
                            post(
                                'cancel',
                                { reason: cancelReason },
                                'Cancel this order? This cannot be undone.',
                            )
                        "
                    >
                        {{ $t('Cancel order') }}
                    </button>
                </section>
            </div>
        </div>
    </MarketplaceLayout>
</template>
