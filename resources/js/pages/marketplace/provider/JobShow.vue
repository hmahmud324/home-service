<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import OrderSummary from '@/components/marketplace/OrderSummary.vue';
import OrderTimeline from '@/components/marketplace/OrderTimeline.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatMoney } from '@/lib/format';
import type { OrderDetail, SharedProps } from '@/types/marketplace';

const props = defineProps<{ order: OrderDetail }>();

const page = usePage();
const timezone = computed(
    () =>
        (page.props as unknown as SharedProps).marketplace?.timezone ??
        'Asia/Dhaka',
);
const busy = ref(false);
const reason = ref('');
const cashCollected = ref(false);

function act(
    action: 'accept' | 'reject' | 'start' | 'complete',
    confirmText?: string,
): void {
    if (confirmText && !window.confirm(confirmText)) return;

    router.post(
        `/provider/jobs/${props.order.order_number}/${action}`,
        action === 'reject'
            ? { reason: reason.value || null }
            : action === 'complete'
              ? { cash_collected: cashCollected.value }
              : {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => {
                cashCollected.value = false;
            },
        },
    );
}
</script>

<template>
    <MarketplaceLayout :title="`Job ${order.order_number}`">
        <Link href="/provider" class="hs-link text-sm">{{
            $t('All jobs')
        }}</Link>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <h1 class="hs-h1">{{ order.order_number }}</h1>
            <StatusBadge
                :status="order.status.value"
                :label="order.status.label"
            />
        </div>

        <ErrorSummary class="mt-4" />

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="grid gap-6">
                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Customer and location') }}</h2>
                    <p class="mt-2 font-semibold">
                        {{ order.address.contact_name ?? order.customer?.name }}
                    </p>
                    <p v-if="order.address.contact_phone">
                        <a
                            :href="`tel:${order.address.contact_phone}`"
                            class="hs-link"
                            >{{ order.address.contact_phone }}</a
                        >
                    </p>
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
                    <p v-if="order.address.instructions" class="mt-2 text-sm">
                        {{ $t('Instructions:') }}
                        {{ order.address.instructions }}
                    </p>
                    <p v-if="order.customer_notes" class="mt-2 text-sm">
                        {{ $t('Customer notes:') }} {{ order.customer_notes }}
                    </p>
                </section>

                <OrderSummary :order="order" />
            </div>

            <div class="grid h-fit gap-6">
                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Actions') }}</h2>
                    <div class="mt-3 grid gap-2">
                        <button
                            v-if="order.abilities.accept"
                            type="button"
                            class="hs-btn hs-btn-primary"
                            :disabled="busy"
                            @click="act('accept')"
                        >
                            {{ $t('Accept job') }}
                        </button>
                        <button
                            v-if="order.abilities.start"
                            type="button"
                            class="hs-btn hs-btn-primary"
                            :disabled="busy"
                            @click="act('start')"
                        >
                            {{ $t('Start work') }}
                        </button>
                        <label
                            v-if="order.abilities.cash_collection_required"
                            class="flex items-start gap-2 text-sm"
                        >
                            <input
                                v-model="cashCollected"
                                type="checkbox"
                                class="mt-1"
                            />
                            <span>
                                {{ $t('I confirm I collected') }}
                                {{
                                    formatMoney(
                                        order.total_amount,
                                        order.currency,
                                    )
                                }}
                                {{ $t('in cash from the customer.') }}
                            </span>
                        </label>
                        <button
                            v-if="order.abilities.complete"
                            type="button"
                            class="hs-btn hs-btn-accent"
                            :disabled="
                                busy ||
                                (order.abilities.cash_collection_required &&
                                    !cashCollected)
                            "
                            @click="
                                act(
                                    'complete',
                                    'Confirm cash collection and mark this job as completed?',
                                )
                            "
                        >
                            {{ $t('Complete job and record cash') }}
                        </button>
                        <template v-if="order.abilities.reject">
                            <label class="hs-label mt-2" for="reason">{{
                                $t('Reason for declining (optional)')
                            }}</label>
                            <input
                                id="reason"
                                v-model="reason"
                                class="hs-input"
                                maxlength="300"
                            />
                            <button
                                type="button"
                                class="hs-btn hs-btn-danger"
                                :disabled="busy"
                                @click="
                                    act(
                                        'reject',
                                        'Decline this job? It returns to the admin for reassignment.',
                                    )
                                "
                            >
                                {{ $t('Decline job') }}
                            </button>
                        </template>
                        <p
                            v-if="!Object.values(order.abilities).some(Boolean)"
                            class="hs-muted text-sm"
                        >
                            {{ $t('No actions available for this job.') }}
                        </p>
                    </div>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Progress') }}</h2>
                    <OrderTimeline
                        class="mt-3"
                        :entries="order.timeline"
                        :timezone="timezone"
                    />
                </section>
            </div>
        </div>
    </MarketplaceLayout>
</template>
