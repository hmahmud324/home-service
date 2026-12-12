<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime, formatMoney } from '@/lib/format';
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
</script>

<template>
    <MarketplaceLayout :title="provider.name ?? 'Provider'">
        <Link href="/admin/providers" class="hs-link text-sm"
            >All providers</Link
        >

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <h1 class="hs-h1">{{ provider.name }}</h1>
            <StatusBadge :status="provider.status" />
        </div>

        <ErrorSummary class="mt-4" />

        <div class="mt-4 grid gap-6 lg:grid-cols-2">
            <section class="hs-card p-5">
                <h2 class="hs-h2">Details</h2>
                <dl class="mt-3 grid grid-cols-[9rem_1fr] gap-y-2 text-sm">
                    <dt class="hs-muted">Email</dt>
                    <dd>{{ provider.email }}</dd>
                    <dt class="hs-muted">Phone</dt>
                    <dd>{{ provider.phone ?? '—' }}</dd>
                    <dt class="hs-muted">Experience</dt>
                    <dd>{{ provider.experience_years ?? '—' }} years</dd>
                    <dt class="hs-muted">NID</dt>
                    <dd>
                        {{
                            provider.nid_last4
                                ? `On file, ending ${provider.nid_last4}`
                                : 'Not submitted'
                        }}
                    </dd>
                    <dt class="hs-muted">Submitted</dt>
                    <dd>
                        {{
                            provider.submitted_at
                                ? formatDateTime(provider.submitted_at)
                                : '—'
                        }}
                    </dd>
                    <dt class="hs-muted">Last review</dt>
                    <dd>
                        {{
                            provider.reviewed_at
                                ? `${formatDateTime(provider.reviewed_at)} by ${provider.reviewed_by ?? 'unknown'}`
                                : '—'
                        }}
                    </dd>
                    <dt class="hs-muted">Rating</dt>
                    <dd>{{ provider.avg_rating }}</dd>
                    <dt class="hs-muted">Services</dt>
                    <dd>{{ provider.services.join(', ') || '—' }}</dd>
                    <dt class="hs-muted">Areas</dt>
                    <dd>{{ provider.areas.join(', ') || '—' }}</dd>
                </dl>
                <p v-if="provider.bio" class="mt-3 text-sm">
                    {{ provider.bio }}
                </p>
                <p v-if="provider.notes" class="hs-alert mt-3" data-tone="warn">
                    Previous note: {{ provider.notes }}
                </p>
            </section>

            <section class="hs-card h-fit p-5">
                <h2 class="hs-h2">Verification decision</h2>
                <form
                    v-if="provider.next_statuses.length"
                    class="mt-3 grid gap-3"
                    @submit.prevent="submit"
                >
                    <Field
                        label="Change status to"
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
                        label="Note (required to reject or suspend)"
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
                        Save decision
                    </button>
                </form>
                <p v-else class="hs-muted mt-3 text-sm">
                    No changes are available from this status.
                </p>
                <p class="hs-muted mt-3 text-xs">
                    Approved providers can be assigned jobs. Suspended providers
                    keep existing jobs but receive no new ones.
                </p>
            </section>
        </div>

        <section class="hs-card mt-6 p-5">
            <h2 class="hs-h2">Commission settlement</h2>
            <p class="hs-muted mt-2 text-sm">
                Net commission balance:
                <strong>{{
                    formatMoney(wallet.balance_due, wallet.currency)
                }}</strong>
                · A positive balance is owed to the platform; a negative balance
                is commission credit from refunds.
            </p>

            <form
                v-if="wallet.can_settle"
                class="mt-4 grid max-w-2xl gap-3 sm:grid-cols-2"
                @submit.prevent="settleCommission"
            >
                <Field
                    label="Amount received"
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
                    label="Payment method"
                    for-id="settlement-method"
                    :error="settlementForm.errors.method"
                >
                    <select
                        id="settlement-method"
                        v-model="settlementForm.method"
                        class="hs-input"
                    >
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank transfer</option>
                        <option value="mobile_money">Mobile money</option>
                    </select>
                </Field>
                <Field
                    label="External transaction reference"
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
                        Record settlement
                    </button>
                </div>
            </form>
            <p v-else class="hs-muted mt-3 text-sm">
                There is no outstanding commission to settle.
            </p>

            <h3 class="hs-h2 mt-6">Wallet ledger</h3>
            <div v-if="wallet.transactions.data.length" class="mt-3">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>Entry</th>
                                <th>Reference</th>
                                <th>Recorded by</th>
                                <th>Date</th>
                                <th class="text-right">Amount</th>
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
                No wallet entries have been recorded.
            </p>
        </section>
    </MarketplaceLayout>
</template>
