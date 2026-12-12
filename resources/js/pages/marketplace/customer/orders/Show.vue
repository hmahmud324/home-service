<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import OrderSummary from '@/components/marketplace/OrderSummary.vue';
import OrderTimeline from '@/components/marketplace/OrderTimeline.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import type { OrderDetail, SharedProps } from '@/types/marketplace';

const props = defineProps<{ order: OrderDetail }>();

const page = usePage();
const timezone = computed(
    () =>
        (page.props as unknown as SharedProps).marketplace?.timezone ??
        'Asia/Dhaka',
);

const reason = ref('');
const cancelling = ref(false);
const paying = ref(false);
const reviewForm = useForm({
    rating: 5,
    comment: '',
});

function cancel(): void {
    if (!window.confirm('Cancel this booking? This cannot be undone.')) return;

    router.post(
        `/customer/orders/${props.order.order_number}/cancel`,
        { reason: reason.value || null },
        {
            preserveScroll: true,
            onStart: () => (cancelling.value = true),
            onFinish: () => (cancelling.value = false),
        },
    );
}

function submitReview(): void {
    reviewForm.post(`/customer/orders/${props.order.order_number}/review`, {
        preserveScroll: true,
        onSuccess: () => reviewForm.reset(),
    });
}

function payOnline(): void {
    router.post(
        `/customer/orders/${props.order.order_number}/payment`,
        {},
        {
            preserveScroll: true,
            onStart: () => (paying.value = true),
            onFinish: () => (paying.value = false),
        },
    );
}
</script>

<template>
    <MarketplaceLayout :title="`Order ${order.order_number}`">
        <Link href="/customer/orders" class="hs-link text-sm">All orders</Link>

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
                <OrderSummary :order="order" />

                <section v-if="order.review" class="hs-card p-5">
                    <h2 class="hs-h2">Your review</h2>
                    <p class="mt-2">
                        Rating: {{ order.review.rating }} out of 5
                    </p>
                    <p v-if="order.review.comment" class="mt-2 text-sm">
                        {{ order.review.comment }}
                    </p>
                </section>

                <section v-else-if="order.can_review" class="hs-card p-5">
                    <h2 class="hs-h2">Review this service</h2>
                    <form
                        class="mt-3 grid gap-3"
                        @submit.prevent="submitReview"
                    >
                        <Field
                            label="Rating"
                            for-id="review-rating"
                            :error="reviewForm.errors.rating"
                        >
                            <select
                                id="review-rating"
                                v-model.number="reviewForm.rating"
                                class="hs-input"
                            >
                                <option
                                    v-for="rating in [5, 4, 3, 2, 1]"
                                    :key="rating"
                                    :value="rating"
                                >
                                    {{ rating }} out of 5
                                </option>
                            </select>
                        </Field>
                        <Field
                            label="Comment (optional)"
                            for-id="review-comment"
                            :error="reviewForm.errors.comment"
                            hint="Up to 2,000 characters."
                        >
                            <textarea
                                id="review-comment"
                                v-model="reviewForm.comment"
                                class="hs-input"
                                rows="4"
                                maxlength="2000"
                            />
                        </Field>
                        <button
                            type="submit"
                            class="hs-btn hs-btn-primary"
                            :disabled="reviewForm.processing"
                        >
                            Submit review
                        </button>
                    </form>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">Service address</h2>
                    <p class="mt-2">
                        {{ order.address.address_line
                        }}<span v-if="order.address.unit"
                            >, {{ order.address.unit }}</span
                        >
                    </p>
                    <p class="hs-muted text-sm">
                        {{ order.address.area
                        }}<span v-if="order.address.landmark">
                            · near {{ order.address.landmark }}</span
                        >
                    </p>
                    <p v-if="order.customer_notes" class="mt-2 text-sm">
                        Your notes: {{ order.customer_notes }}
                    </p>
                </section>
            </div>

            <div class="grid h-fit gap-6">
                <section class="hs-card p-5">
                    <h2 class="hs-h2">Payment</h2>
                    <p class="hs-muted mt-2 text-sm">
                        {{
                            order.payment_method === 'sslcommerz'
                                ? 'SSLCOMMERZ online payment'
                                : 'Cash after service'
                        }}
                    </p>
                    <p v-if="order.payment" class="mt-1 text-sm">
                        Status: {{ order.payment.status }}
                    </p>
                    <p
                        v-if="
                            order.payment_method === 'sslcommerz' &&
                            order.payment?.status === 'pending'
                        "
                        class="hs-muted mt-2 text-sm"
                    >
                        Complete payment within 15 minutes to keep this booking.
                    </p>
                    <button
                        v-if="order.abilities.pay_online"
                        type="button"
                        class="hs-btn hs-btn-accent mt-3"
                        :disabled="paying"
                        @click="payOnline"
                    >
                        {{
                            paying
                                ? 'Starting checkout…'
                                : 'Continue to SSLCOMMERZ'
                        }}
                    </button>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">Provider</h2>
                    <p v-if="order.provider" class="mt-2">
                        {{ order.provider.name }}
                        <span class="hs-muted text-sm"
                            >· rating {{ order.provider.avg_rating }}</span
                        >
                    </p>
                    <p v-else class="hs-muted mt-2 text-sm">
                        A provider has not been assigned yet. We will update
                        this page.
                    </p>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">Progress</h2>
                    <OrderTimeline
                        class="mt-3"
                        :entries="order.timeline"
                        :timezone="timezone"
                    />
                    <p v-if="order.cancellation_reason" class="mt-2 text-sm">
                        Reason: {{ order.cancellation_reason }}
                    </p>
                </section>

                <section v-if="order.abilities.cancel" class="hs-card p-5">
                    <h2 class="hs-h2">Need to cancel?</h2>
                    <label class="hs-label mt-3" for="reason"
                        >Reason (optional)</label
                    >
                    <input
                        id="reason"
                        v-model="reason"
                        class="hs-input"
                        maxlength="300"
                    />
                    <button
                        type="button"
                        class="hs-btn hs-btn-danger mt-3"
                        :disabled="cancelling"
                        @click="cancel"
                    >
                        Cancel booking
                    </button>
                </section>
            </div>
        </div>
    </MarketplaceLayout>
</template>
