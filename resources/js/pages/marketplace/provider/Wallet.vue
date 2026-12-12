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

defineProps<{
    wallet: {
        balance_due: string;
        currency: string;
    };
    transactions: Paginated<WalletTransaction>;
}>();
</script>

<template>
    <MarketplaceLayout title="Wallet">
        <Link href="/provider" class="hs-link text-sm">Back to jobs</Link>
        <h1 class="hs-h1 mt-3">Wallet</h1>

        <section class="hs-card mt-4 max-w-xl p-5">
            <p class="hs-muted text-sm">Net commission balance</p>
            <p class="mt-1 text-2xl font-bold">
                {{ formatMoney(wallet.balance_due, wallet.currency) }}
            </p>
            <p class="hs-muted mt-2 text-sm">
                <template v-if="wallet.balance_due.startsWith('-')">
                    This is a commission credit from a recorded refund; future
                    commission due offsets it. It is not a provider payout.
                </template>
                <template v-else>
                    Cash payments are collected by providers. A positive balance
                    is commission due to the platform. Admin-recorded
                    settlements appear in the history; provider payouts are not
                    available.
                </template>
            </p>
        </section>

        <section class="mt-6" aria-labelledby="wallet-history">
            <h2 id="wallet-history" class="hs-h2">Transaction history</h2>
            <div v-if="transactions.data.length" class="hs-card mt-3">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>Entry</th>
                                <th>Order</th>
                                <th>Date</th>
                                <th class="text-right">Amount</th>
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
                title="No wallet transactions"
                hint="Commission due appears here after a completed cash order."
            />
        </section>
    </MarketplaceLayout>
</template>
