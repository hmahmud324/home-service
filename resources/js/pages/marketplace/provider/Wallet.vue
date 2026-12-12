<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { Paginated } from '@/types/marketplace';

interface WalletTransaction {
    id: number;
    order_number: string | null;
    type: 'commission_due' | 'commission_settlement' | 'commission_refund';
    amount: string;
    currency: string;
    reference: string;
    method: string | null;
    external_reference: string | null;
    description: string | null;
    created_at: string | null;
}

interface ProviderPayout {
    id: number;
    amount: string;
    currency: string;
    method: string;
    status: 'pending' | 'paid' | 'failed';
    external_reference: string | null;
    failure_reason: string | null;
    created_at: string;
    paid_at: string | null;
    returned_amount: string;
}

defineProps<{
    wallet: {
        balance_due: string;
        currency: string;
    };
    payouts: {
        available_amount: string;
        currency: string;
        eligible_order_count: number;
        records: Paginated<ProviderPayout>;
    };
    transactions: Paginated<WalletTransaction>;
}>();
</script>

<template>
    <MarketplaceLayout :title="$t('Wallet')">
        <Link href="/provider" class="hs-link text-sm">{{
            $t('Back to jobs')
        }}</Link>
        <h1 class="hs-h1 mt-3">{{ $t('Wallet') }}</h1>

        <section class="hs-card mt-4 max-w-xl p-5">
            <p class="hs-muted text-sm">{{ $t('Net commission balance') }}</p>
            <p class="mt-1 text-2xl font-bold">
                {{ formatMoney(wallet.balance_due, wallet.currency) }}
            </p>
            <p class="hs-muted mt-2 text-sm">
                <template v-if="wallet.balance_due.startsWith('-')">
                    {{
                        $t(
                            'This is a commission credit from a recorded refund; future commission due offsets it. It is not a provider payout.',
                        )
                    }}
                </template>
                <template v-else>
                    {{
                        $t(
                            'Cash payments are collected by providers. A positive balance is commission due to the platform. Admin-recorded settlements appear in the history; provider payouts are not available.',
                        )
                    }}
                </template>
            </p>
        </section>

        <section class="hs-card mt-6 p-5">
            <h2 class="hs-h2">{{ $t('Provider payouts') }}</h2>
            <p class="hs-muted mt-2 text-sm">
                {{ $t('Available online earnings:') }}
            </p>
            <p class="mt-1 text-2xl font-bold">
                {{ formatMoney(payouts.available_amount, payouts.currency) }}
            </p>
            <p class="hs-muted mt-2 text-sm">
                {{
                    $t(
                        'Available after a 7-day hold on completed online orders. Unresolved disputes and pending refunds pause eligibility. Commission and recorded refunds are deducted.',
                    )
                }}
            </p>
            <p class="hs-muted mt-1 text-sm">
                {{
                    $t(
                        'Payouts are manually sent by an administrator by bank transfer or mobile money. This page does not store your bank or mobile-money details.',
                    )
                }}
            </p>

            <div v-if="payouts.records.data.length" class="hs-table-wrap mt-4">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('Date') }}</th>
                            <th>{{ $t('Amount') }}</th>
                            <th>{{ $t('Method') }}</th>
                            <th>{{ $t('Status') }}</th>
                            <th>{{ $t('Transfer reference') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="payout in payouts.records.data"
                            :key="payout.id"
                        >
                            <td>{{ formatDate(payout.created_at) }}</td>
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
                            <td>
                                {{ $t(payout.status) }}
                                <span
                                    v-if="payout.failure_reason"
                                    class="hs-muted block text-xs"
                                >
                                    {{ $t('Failure reason:') }}
                                    {{ payout.failure_reason }}
                                </span>
                            </td>
                            <td>{{ payout.external_reference ?? '—' }}</td>
                        </tr>
                    </tbody>
                </table>
                <Pagination :links="payouts.records.links" />
            </div>
            <EmptyState
                v-else
                class="mt-4"
                :title="$t('No provider payouts yet')"
                :hint="
                    $t(
                        'Eligible online earnings will appear here after the hold period.',
                    )
                "
            />
        </section>

        <section class="mt-6" aria-labelledby="wallet-history">
            <h2 id="wallet-history" class="hs-h2">
                {{ $t('Transaction history') }}
            </h2>
            <div v-if="transactions.data.length" class="hs-card mt-3">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>{{ $t('Entry') }}</th>
                                <th>{{ $t('Order') }}</th>
                                <th>{{ $t('Date') }}</th>
                                <th class="text-right">{{ $t('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="transaction in transactions.data"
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
                                        v-if="
                                            transaction.description ||
                                            transaction.external_reference
                                        "
                                        class="hs-muted block text-xs"
                                    >
                                        {{
                                            [
                                                transaction.description,
                                                transaction.external_reference
                                                    ? `Receipt: ${transaction.external_reference}`
                                                    : null,
                                                `Ledger ref: ${transaction.reference}`,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </span>
                                </td>
                                <td>
                                    <Link
                                        v-if="transaction.order_number"
                                        :href="`/provider/jobs/${transaction.order_number}`"
                                        class="hs-link"
                                    >
                                        {{ transaction.order_number }}
                                    </Link>
                                    <span v-else class="hs-muted">—</span>
                                </td>
                                <td>
                                    {{
                                        transaction.created_at
                                            ? formatDate(transaction.created_at)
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
                <Pagination :links="transactions.links" />
            </div>
            <EmptyState
                v-else
                class="mt-3"
                :title="$t('No wallet transactions')"
                hint="Commission due appears here after a completed cash order."
            />
        </section>
    </MarketplaceLayout>
</template>
