<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime, formatMoney } from '@/lib/format';
import { translate } from '@/lib/i18n';
import type { Paginated } from '@/types/marketplace';

interface WalletTransaction {
    id: number;
    type: 'commission_due' | 'commission_settlement' | 'commission_refund';
    amount: string;
    currency: string;
    reference: string;
    order_number: string | null;
    method: string | null;
    external_reference: string | null;
    description: string | null;
    created_by: string | null;
    created_at: string | null;
}

interface PayoutEvent {
    type: string;
    reference: string | null;
    amount: string;
    note: string | null;
    actor: string | null;
    created_at: string;
}

interface PayoutRecord {
    id: number;
    amount: string;
    currency: string;
    method: string;
    status: 'pending' | 'paid' | 'failed';
    external_reference: string | null;
    created_by: string | null;
    created_at: string;
    paid_at: string | null;
    returned_amount: string;
    events: PayoutEvent[];
}

const props = defineProps<{
    provider: {
        id: number;
        name: string | null;
        email: string | null;
        phone: string | null;
        status: string;
        bio: string | null;
        experience_years: number | null;
        nid_last4: string | null;
        submitted_at: string | null;
        reviewed_at: string | null;
        reviewed_by: string | null;
        notes: string | null;
        services: string[];
        areas: string[];
        avg_rating: string;
        next_statuses: { value: string; label: string }[];
    };
    wallet: {
        balance_due: string;
        currency: string;
        can_settle: boolean;
        settlement_key: string;
        transactions: Paginated<WalletTransaction>;
    };
    payouts: {
        available_amount: string;
        currency: string;
        eligible_order_count: number;
        initiation_key: string;
        return_key: string;
        records: Paginated<PayoutRecord>;
    };
}>();

const form = useForm({
    status: props.provider.next_statuses[0]?.value ?? '',
    notes: '',
});

const settlementForm = useForm({
    amount: '',
    method: 'cash' as 'cash' | 'bank_transfer' | 'mobile_money',
    external_reference: '',
    idempotency_key: props.wallet.settlement_key,
});

const payoutForm = useForm({
    amount: '',
    method: 'bank_transfer' as 'bank_transfer' | 'mobile_money',
    idempotency_key: props.payouts.initiation_key,
});

const payoutStatusForm = useForm({
    payout_id: '',
    external_reference: '',
    reason: '',
});

const payoutReturnForm = useForm({
    payout_id: '',
    amount: '',
    external_reference: '',
    reason: '',
    idempotency_key: props.payouts.return_key,
});

function submit(): void {
    if (!window.confirm(`Change this provider to "${form.status}"?`)) return;
    form.post(`/admin/providers/${props.provider.id}/status`, {
        preserveScroll: true,
        onSuccess: () => form.reset('notes'),
    });
}

function settleCommission(): void {
    if (
        !window.confirm(
            `Record a ${formatMoney(settlementForm.amount, props.wallet.currency)} commission settlement for ${props.provider.name}?`,
        )
    ) {
        return;
    }

    settlementForm.post(
        `/admin/providers/${props.provider.id}/wallet/settlements`,
        {
            preserveScroll: true,
            onSuccess: () => {
                settlementForm
                    .defaults({
                        amount: '',
                        method: 'cash',
                        external_reference: '',
                        idempotency_key: crypto.randomUUID(),
                    })
                    .reset()
                    .clearErrors();
            },
        },
    );
}

function initiatePayout(): void {
    if (
        !window.confirm(
            translate('Queue a :amount payout for :provider?', {
                amount: formatMoney(payoutForm.amount, props.payouts.currency),
                provider: props.provider.name ?? 'Provider',
            }),
        )
    ) {
        return;
    }

    payoutForm.post(`/admin/providers/${props.provider.id}/payouts`, {
        preserveScroll: true,
        onSuccess: () => {
            payoutForm
                .defaults({
                    amount: '',
                    method: 'bank_transfer',
                    idempotency_key: crypto.randomUUID(),
                })
                .reset()
                .clearErrors();
        },
    });
}

function updatePayout(status: 'paid' | 'failed'): void {
    if (!payoutStatusForm.payout_id) return;
    if (
        !window.confirm(
            translate(
                status === 'paid'
                    ? 'Confirm that the transfer has completed and record it as paid?'
                    : 'Mark this payout as failed? The reason will be added to the audit history.',
            ),
        )
    ) {
        return;
    }

    payoutStatusForm
        .transform((data) => ({ ...data, status }))
        .post(
            `/admin/providers/${props.provider.id}/payouts/${payoutStatusForm.payout_id}/status`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    payoutStatusForm.reset();
                    payoutStatusForm.clearErrors();
                },
            },
        );
}

function recordPayoutReturn(): void {
    if (!payoutReturnForm.payout_id) return;
    if (!window.confirm(translate('Record this returned transfer?'))) return;

    payoutReturnForm.post(
        `/admin/providers/${props.provider.id}/payouts/${payoutReturnForm.payout_id}/returns`,
        {
            preserveScroll: true,
            onSuccess: () => {
                payoutReturnForm
                    .defaults({
                        payout_id: '',
                        amount: '',
                        external_reference: '',
                        reason: '',
                        idempotency_key: crypto.randomUUID(),
                    })
                    .reset()
                    .clearErrors();
            },
        },
    );
}
</script>

<template>
    <MarketplaceLayout :title="provider.name ?? 'Provider'">
        <Link href="/admin/providers" class="hs-link text-sm">{{
            $t('All providers')
        }}</Link>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <h1 class="hs-h1">{{ provider.name }}</h1>
            <StatusBadge :status="provider.status" />
        </div>

        <ErrorSummary class="mt-4" />

        <div class="mt-4 grid gap-6 lg:grid-cols-2">
            <section class="hs-card p-5">
                <h2 class="hs-h2">{{ $t('Details') }}</h2>
                <dl class="mt-3 grid grid-cols-[9rem_1fr] gap-y-2 text-sm">
                    <dt class="hs-muted">{{ $t('Email') }}</dt>
                    <dd>{{ provider.email }}</dd>
                    <dt class="hs-muted">{{ $t('Phone') }}</dt>
                    <dd>{{ provider.phone ?? '—' }}</dd>
                    <dt class="hs-muted">{{ $t('Experience') }}</dt>
                    <dd>
                        {{ provider.experience_years ?? '—' }} {{ $t('years') }}
                    </dd>
                    <dt class="hs-muted">{{ $t('NID') }}</dt>
                    <dd>
                        {{
                            provider.nid_last4
                                ? `On file, ending ${provider.nid_last4}`
                                : 'Not submitted'
                        }}
                    </dd>
                    <dt class="hs-muted">{{ $t('Submitted') }}</dt>
                    <dd>
                        {{
                            provider.submitted_at
                                ? formatDateTime(provider.submitted_at)
                                : '—'
                        }}
                    </dd>
                    <dt class="hs-muted">{{ $t('Last review') }}</dt>
                    <dd>
                        {{
                            provider.reviewed_at
                                ? `${formatDateTime(provider.reviewed_at)} by ${provider.reviewed_by ?? 'unknown'}`
                                : '—'
                        }}
                    </dd>
                    <dt class="hs-muted">{{ $t('Rating') }}</dt>
                    <dd>{{ provider.avg_rating }}</dd>
                    <dt class="hs-muted">{{ $t('Services') }}</dt>
                    <dd>{{ provider.services.join(', ') || '—' }}</dd>
                    <dt class="hs-muted">{{ $t('Areas') }}</dt>
                    <dd>{{ provider.areas.join(', ') || '—' }}</dd>
                </dl>
                <p v-if="provider.bio" class="mt-3 text-sm">
                    {{ provider.bio }}
                </p>
                <p v-if="provider.notes" class="hs-alert mt-3" data-tone="warn">
                    {{ $t('Previous note:') }} {{ provider.notes }}
                </p>
            </section>

            <section class="hs-card h-fit p-5">
                <h2 class="hs-h2">{{ $t('Verification decision') }}</h2>
                <form
                    v-if="provider.next_statuses.length"
                    class="mt-3 grid gap-3"
                    @submit.prevent="submit"
                >
                    <Field
                        :label="$t('Change status to')"
                        for-id="status"
                        :error="form.errors.status"
                    >
                        <select
                            id="status"
                            v-model="form.status"
                            class="hs-input"
                        >
                            <option
                                v-for="s in provider.next_statuses"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        :label="$t('Note (required to reject or suspend)')"
                        for-id="notes"
                        :error="form.errors.notes"
                    >
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            class="hs-input"
                            rows="3"
                            maxlength="1000"
                        />
                    </Field>
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="form.processing"
                    >
                        {{ $t('Save decision') }}
                    </button>
                </form>
                <p v-else class="hs-muted mt-3 text-sm">
                    {{ $t('No changes are available from this status.') }}
                </p>
                <p class="hs-muted mt-3 text-xs">
                    {{
                        $t(
                            'Approved providers can be assigned jobs. Suspended providers keep existing jobs but receive no new ones.',
                        )
                    }}
                </p>
            </section>
        </div>

        <section class="hs-card mt-6 p-5">
            <h2 class="hs-h2">{{ $t('Provider payouts') }}</h2>
            <p class="hs-muted mt-2 text-sm">
                {{ $t('Available online earnings:') }}
                <strong>{{
                    formatMoney(payouts.available_amount, payouts.currency)
                }}</strong>
                ·
                {{
                    $t(':count eligible completed orders', {
                        count: payouts.eligible_order_count,
                    })
                }}
            </p>
            <p class="hs-muted mt-1 text-sm">
                {{
                    $t(
                        'Manual bank or mobile-money transfers only. Earnings are net of commission and refunds; keep a 7-day hold and block unresolved disputes or pending refunds.',
                    )
                }}
            </p>

            <form
                class="mt-4 grid max-w-2xl gap-3 sm:grid-cols-3"
                @submit.prevent="initiatePayout"
            >
                <Field
                    :label="$t('Payout amount')"
                    for-id="payout-amount"
                    :error="payoutForm.errors.amount"
                >
                    <input
                        id="payout-amount"
                        v-model="payoutForm.amount"
                        class="hs-input"
                        inputmode="decimal"
                        autocomplete="off"
                    />
                </Field>
                <Field
                    :label="$t('Transfer method')"
                    for-id="payout-method"
                    :error="payoutForm.errors.method"
                >
                    <select
                        id="payout-method"
                        v-model="payoutForm.method"
                        class="hs-input"
                    >
                        <option value="bank_transfer">
                            {{ $t('Bank transfer') }}
                        </option>
                        <option value="mobile_money">
                            {{ $t('Mobile money') }}
                        </option>
                    </select>
                </Field>
                <div class="flex items-end">
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="
                            payoutForm.processing ||
                            !payoutForm.amount ||
                            payouts.available_amount === '0.00'
                        "
                    >
                        {{ $t('Queue payout') }}
                    </button>
                </div>
            </form>

            <div v-if="payouts.records.data.length" class="hs-table-wrap mt-5">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('Date') }}</th>
                            <th>{{ $t('Amount') }}</th>
                            <th>{{ $t('Method') }}</th>
                            <th>{{ $t('Status') }}</th>
                            <th>{{ $t('Reference / audit history') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="payout in payouts.records.data"
                            :key="payout.id"
                        >
                            <td>{{ formatDateTime(payout.created_at) }}</td>
                            <td>
                                {{
                                    formatMoney(payout.amount, payout.currency)
                                }}
                                <span
                                    v-if="payout.returned_amount !== '0.00'"
                                    class="hs-muted block text-xs"
                                >
                                    {{ $t('Returned:') }}
                                    {{
                                        formatMoney(
                                            payout.returned_amount,
                                            payout.currency,
                                        )
                                    }}
                                </span>
                            </td>
                            <td>
                                {{ $t(payout.method.replaceAll('_', ' ')) }}
                            </td>
                            <td>{{ $t(payout.status) }}</td>
                            <td>
                                <span>{{
                                    payout.external_reference ?? '—'
                                }}</span>
                                <details class="mt-1 text-xs">
                                    <summary class="hs-link cursor-pointer">
                                        {{ $t('Audit history') }}
                                    </summary>
                                    <ul class="mt-1 space-y-1">
                                        <li
                                            v-for="(
                                                event, index
                                            ) in payout.events"
                                            :key="`${payout.id}-${index}`"
                                        >
                                            {{ $t(event.type) }} ·
                                            {{ event.actor ?? '—' }} ·
                                            {{
                                                formatDateTime(event.created_at)
                                            }}
                                            <span v-if="event.reference">
                                                · {{ event.reference }}
                                            </span>
                                            <span v-if="event.note">
                                                · {{ event.note }}
                                            </span>
                                        </li>
                                    </ul>
                                </details>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <Pagination :links="payouts.records.links" />
            </div>
            <p v-else class="hs-muted mt-4 text-sm">
                {{ $t('No provider payouts have been recorded.') }}
            </p>

            <div
                class="mt-5 grid gap-5 border-t border-[var(--hs-border)] pt-5 lg:grid-cols-2"
            >
                <div class="grid gap-3">
                    <h3 class="hs-h2">
                        {{ $t('Complete or fail pending payout') }}
                    </h3>
                    <Field
                        :label="$t('Pending payout')"
                        for-id="payout-status-id"
                        :error="payoutStatusForm.errors.payout_id"
                    >
                        <select
                            id="payout-status-id"
                            v-model="payoutStatusForm.payout_id"
                            class="hs-input"
                        >
                            <option value="">
                                {{ $t('Select a payout') }}
                            </option>
                            <option
                                v-for="payout in payouts.records.data.filter(
                                    (item) => item.status === 'pending',
                                )"
                                :key="payout.id"
                                :value="String(payout.id)"
                            >
                                #{{ payout.id }} ·
                                {{
                                    formatMoney(payout.amount, payout.currency)
                                }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        :label="$t('Bank or mobile-money receipt/reference')"
                        for-id="payout-external-reference"
                        :error="payoutStatusForm.errors.external_reference"
                    >
                        <input
                            id="payout-external-reference"
                            v-model="payoutStatusForm.external_reference"
                            class="hs-input"
                            maxlength="120"
                        />
                    </Field>
                    <Field
                        :label="$t('Failure reason (required when failing)')"
                        for-id="payout-failure-reason"
                        :error="payoutStatusForm.errors.reason"
                    >
                        <input
                            id="payout-failure-reason"
                            v-model="payoutStatusForm.reason"
                            class="hs-input"
                            maxlength="1000"
                        />
                    </Field>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="hs-btn hs-btn-primary"
                            :disabled="
                                payoutStatusForm.processing ||
                                !payoutStatusForm.payout_id
                            "
                            @click="updatePayout('paid')"
                        >
                            {{ $t('Mark as paid') }}
                        </button>
                        <button
                            type="button"
                            class="hs-btn"
                            :disabled="
                                payoutStatusForm.processing ||
                                !payoutStatusForm.payout_id
                            "
                            @click="updatePayout('failed')"
                        >
                            {{ $t('Mark as failed') }}
                        </button>
                    </div>
                </div>

                <form
                    class="grid content-start gap-3"
                    @submit.prevent="recordPayoutReturn"
                >
                    <h3 class="hs-h2">{{ $t('Record returned payout') }}</h3>
                    <Field
                        :label="$t('Paid payout')"
                        for-id="returned-payout-id"
                        :error="payoutReturnForm.errors.payout_id"
                    >
                        <select
                            id="returned-payout-id"
                            v-model="payoutReturnForm.payout_id"
                            class="hs-input"
                        >
                            <option value="">
                                {{ $t('Select a payout') }}
                            </option>
                            <option
                                v-for="payout in payouts.records.data.filter(
                                    (item) =>
                                        item.status === 'paid' &&
                                        item.returned_amount !== item.amount,
                                )"
                                :key="payout.id"
                                :value="String(payout.id)"
                            >
                                #{{ payout.id }} ·
                                {{
                                    formatMoney(payout.amount, payout.currency)
                                }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        :label="$t('Returned amount')"
                        for-id="payout-return-amount"
                        :error="payoutReturnForm.errors.amount"
                    >
                        <input
                            id="payout-return-amount"
                            v-model="payoutReturnForm.amount"
                            class="hs-input"
                            inputmode="decimal"
                        />
                    </Field>
                    <Field
                        :label="$t('Return reference')"
                        for-id="payout-return-reference"
                        :error="payoutReturnForm.errors.external_reference"
                    >
                        <input
                            id="payout-return-reference"
                            v-model="payoutReturnForm.external_reference"
                            class="hs-input"
                            maxlength="120"
                        />
                    </Field>
                    <Field
                        :label="$t('Reason')"
                        for-id="payout-return-reason"
                        :error="payoutReturnForm.errors.reason"
                    >
                        <input
                            id="payout-return-reason"
                            v-model="payoutReturnForm.reason"
                            class="hs-input"
                            maxlength="1000"
                        />
                    </Field>
                    <button
                        type="submit"
                        class="hs-btn"
                        :disabled="
                            payoutReturnForm.processing ||
                            !payoutReturnForm.payout_id
                        "
                    >
                        {{ $t('Record returned amount') }}
                    </button>
                </form>
            </div>
        </section>

        <section class="hs-card mt-6 p-5">
            <h2 class="hs-h2">{{ $t('Commission settlement') }}</h2>
            <p class="hs-muted mt-2 text-sm">
                {{ $t('Net commission balance:') }}
                <strong>{{
                    formatMoney(wallet.balance_due, wallet.currency)
                }}</strong>
                {{
                    $t(
                        '· A positive balance is owed to the platform; a negative balance is commission credit from refunds.',
                    )
                }}
            </p>

            <form
                v-if="wallet.can_settle"
                class="mt-4 grid max-w-2xl gap-3 sm:grid-cols-2"
                @submit.prevent="settleCommission"
            >
                <Field
                    :label="$t('Amount received')"
                    for-id="settlement-amount"
                    :error="settlementForm.errors.amount"
                    hint="Partial payments are allowed, up to the outstanding balance."
                >
                    <input
                        id="settlement-amount"
                        v-model="settlementForm.amount"
                        class="hs-input"
                        inputmode="decimal"
                        autocomplete="off"
                    />
                </Field>
                <Field
                    :label="$t('Payment method')"
                    for-id="settlement-method"
                    :error="settlementForm.errors.method"
                >
                    <select
                        id="settlement-method"
                        v-model="settlementForm.method"
                        class="hs-input"
                    >
                        <option value="cash">{{ $t('Cash') }}</option>
                        <option value="bank_transfer">
                            {{ $t('Bank transfer') }}
                        </option>
                        <option value="mobile_money">
                            {{ $t('Mobile money') }}
                        </option>
                    </select>
                </Field>
                <Field
                    :label="$t('External transaction reference')"
                    for-id="settlement-reference"
                    :error="settlementForm.errors.external_reference"
                    :hint="
                        settlementForm.method === 'cash'
                            ? 'Optional for cash; required for electronic transfers.'
                            : 'Enter the bank or mobile-money receipt/reference.'
                    "
                >
                    <input
                        id="settlement-reference"
                        v-model="settlementForm.external_reference"
                        class="hs-input"
                        maxlength="120"
                        autocomplete="off"
                    />
                </Field>
                <div class="flex items-end">
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="
                            settlementForm.processing || !settlementForm.amount
                        "
                    >
                        {{ $t('Record settlement') }}
                    </button>
                </div>
            </form>
            <p v-else class="hs-muted mt-3 text-sm">
                {{ $t('There is no outstanding commission to settle.') }}
            </p>

            <h3 class="hs-h2 mt-6">{{ $t('Wallet ledger') }}</h3>
            <div v-if="wallet.transactions.data.length" class="mt-3">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>{{ $t('Entry') }}</th>
                                <th>{{ $t('Reference') }}</th>
                                <th>{{ $t('Recorded by') }}</th>
                                <th>{{ $t('Date') }}</th>
                                <th class="text-right">{{ $t('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="transaction in wallet.transactions.data"
                                :key="transaction.id"
                            >
                                <td>
                                    {{
                                        transaction.type === 'commission_due'
                                            ? 'Commission due'
                                            : transaction.type ===
                                                'commission_refund'
                                              ? 'Commission reversed for refund'
                                              : `Commission settlement${transaction.method ? ` · ${transaction.method.replaceAll('_', ' ')}` : ''}`
                                    }}
                                    <span
                                        v-if="transaction.description"
                                        class="hs-muted block text-xs"
                                    >
                                        {{ transaction.description }}
                                    </span>
                                </td>
                                <td>
                                    {{
                                        transaction.external_reference ??
                                        transaction.order_number ??
                                        transaction.reference
                                    }}
                                </td>
                                <td>{{ transaction.created_by ?? '—' }}</td>
                                <td>
                                    {{
                                        transaction.created_at
                                            ? formatDateTime(
                                                  transaction.created_at,
                                              )
                                            : '—'
                                    }}
                                </td>
                                <td class="text-right">
                                    {{
                                        formatMoney(
                                            transaction.amount,
                                            transaction.currency,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="wallet.transactions.links" />
            </div>
            <p v-else class="hs-muted mt-2 text-sm">
                {{ $t('No wallet entries have been recorded.') }}
            </p>
        </section>
    </MarketplaceLayout>
</template>
