<script setup lang="ts">
import { formatDate, formatMoney } from '@/lib/format';
import type { OrderDetail } from '@/types/marketplace';

defineProps<{ order: OrderDetail }>();
</script>

<template>
    <div class="hs-card p-5">
        <h2 class="hs-h2">Services and price</h2>
        <div class="hs-table-wrap mt-3">
            <table class="hs-table">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Qty</th>
                        <th>Price</th>
                        <th>Visiting fee</th>
                        <th class="text-right">Line total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(item, i) in order.items" :key="i">
                        <td>{{ item.service_name }}</td>
                        <td>{{ item.quantity }}</td>
                        <td>
                            {{ formatMoney(item.unit_price, order.currency) }}
                        </td>
                        <td>
                            {{ formatMoney(item.visiting_fee, order.currency) }}
                        </td>
                        <td class="text-right">
                            {{
                                formatMoney(item.line_subtotal, order.currency)
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <dl class="mt-4 ml-auto grid max-w-xs grid-cols-2 gap-y-1 text-sm">
            <dt class="hs-muted">Subtotal</dt>
            <dd class="text-right">
                {{ formatMoney(order.subtotal, order.currency) }}
            </dd>
            <template v-if="Number(order.discount_amount) > 0">
                <dt class="hs-muted">
                    Discount<span v-if="order.coupon_code">
                        ({{ order.coupon_code }})</span
                    >
                </dt>
                <dd class="text-right">
                    −{{ formatMoney(order.discount_amount, order.currency) }}
                </dd>
            </template>
            <dt class="font-semibold">Total</dt>
            <dd class="text-right text-lg font-bold">
                {{ formatMoney(order.total_amount, order.currency) }}
            </dd>
            <template v-if="order.platform_commission !== null">
                <dt class="hs-muted">
                    Platform commission ({{ order.commission_rate }}%)
                </dt>
                <dd class="text-right">
                    {{ formatMoney(order.platform_commission, order.currency) }}
                </dd>
            </template>
        </dl>
        <p class="hs-muted mt-4 text-sm">
            Booked prices are fixed. Later catalogue changes do not affect this
            order.
        </p>
        <p class="hs-muted text-sm">
            Scheduled for {{ formatDate(order.scheduled_date) }},
            {{ order.time_slot }}.
        </p>
        <div class="mt-4 border-t pt-3">
            <h3 class="font-semibold">Payment</h3>
            <p
                v-if="order.payment && Number(order.payment.amount) === 0"
                class="mt-1 text-sm"
            >
                No payment was due for this order.
            </p>
            <p v-else-if="order.payment" class="mt-1 text-sm">
                {{
                    order.payment.method === 'sslcommerz'
                        ? 'SSLCOMMERZ payment'
                        : 'Cash payment'
                }}
                ·
                {{
                    order.payment.status === 'paid'
                        ? 'Paid'
                        : order.payment.status
                }}
                ·
                {{ formatMoney(order.payment.amount, order.payment.currency) }}
            </p>
            <p
                v-else-if="order.status.value !== 'cancelled'"
                class="hs-muted mt-1 text-sm"
            >
                {{
                    order.payment_method === 'sslcommerz'
                        ? 'Online payment is awaiting confirmation.'
                        : 'Cash is due when the job is completed.'
                }}
            </p>
            <p v-else class="hs-muted mt-1 text-sm">
                No cash payment was recorded for this cancelled order.
            </p>
            <p v-if="order.payment?.paid_at" class="hs-muted text-sm">
                Paid at {{ order.payment.paid_at }}.
            </p>
            <p v-if="order.payment?.confirmed_by" class="hs-muted text-sm">
                Recorded by {{ order.payment.confirmed_by }}.
            </p>
        </div>
    </div>
</template>
