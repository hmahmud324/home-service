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

const props = defineProps<{
    order: OrderDetail;
    can_submit_dispute: boolean;
}>();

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
const disputeForm = useForm({
    category: '',
    description: '',
    evidence: [] as File[],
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

function updateEvidence(event: Event): void {
    const input = event.currentTarget as HTMLInputElement;
    disputeForm.evidence = input.files ? Array.from(input.files) : [];
}

function submitDispute(): void {
    disputeForm.post(`/customer/orders/${props.order.order_number}/disputes`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => disputeForm.reset(),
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
        <Link href="/customer/orders" class="hs-link text-sm">{{
            $t('All orders')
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
                <OrderSummary :order="order" />

                <section v-if="order.review" class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Your review') }}</h2>
                    <p class="mt-2">
                        {{ $t('Rating:') }} {{ order.review.rating }}
                        {{ $t('out of 5') }}
                    </p>
                    <p v-if="order.review.comment" class="mt-2 text-sm">
                        {{ order.review.comment }}
                    </p>
                </section>

                <section v-else-if="order.can_review" class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Review this service') }}</h2>
                    <form
                        class="mt-3 grid gap-3"
                        @submit.prevent="submitReview"
                    >
                        <Field
                            :label="$t('Rating')"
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
                                    {{ rating }} {{ $t('out of 5') }}
                                </option>
                            </select>
                        </Field>
                        <Field
                            :label="$t('Comment (optional)')"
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
                            {{ $t('Submit review') }}
                        </button>
                    </form>
                </section>

                <section v-if="props.can_submit_dispute" class="hs-card p-5">
                    <h2 class="hs-h2">
                        {{ $t('Report an issue with this order') }}
                    </h2>
                    <p class="hs-muted mt-2 text-sm">
                        {{
                            $t(
                                'Submit within 7 days after completion. Your report will be reviewed by an administrator.',
                            )
                        }}
                    </p>
                    <form
                        class="mt-3 grid gap-3"
                        @submit.prevent="submitDispute"
                    >
                        <Field
                            :label="$t('Issue category')"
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
                            :label="$t('Describe the issue')"
                            for-id="dispute-description"
                            :error="disputeForm.errors.description"
                        >
                            <textarea
                                id="dispute-description"
                                v-model="disputeForm.description"
                                class="hs-input"
                                rows="5"
                                maxlength="5000"
                                required
                            />
                        </Field>
                        <Field
                            :label="$t('Evidence images (optional)')"
                            for-id="dispute-evidence"
                            :error="
                                disputeForm.errors.evidence ??
                                disputeForm.errors['evidence.0']
                            "
                            hint="Up to 5 JPEG, PNG or WebP images, 5 MB each."
                        >
                            <input
                                id="dispute-evidence"
                                class="hs-input"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                @change="updateEvidence"
                            />
                        </Field>
                        <button
                            type="submit"
                            class="hs-btn hs-btn-primary"
                            :disabled="disputeForm.processing"
                        >
                            {{ $t('Submit dispute') }}
                        </button>
                    </form>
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
                    <p v-if="order.customer_notes" class="mt-2 text-sm">
                        {{ $t('Your notes:') }} {{ order.customer_notes }}
                    </p>
                </section>
            </div>

            <div class="grid h-fit gap-6">
                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Payment') }}</h2>
                    <p class="hs-muted mt-2 text-sm">
                        {{
                            order.payment_method === 'sslcommerz'
                                ? 'SSLCOMMERZ online payment'
                                : 'Cash after service'
                        }}
                    </p>
                    <p v-if="order.payment" class="mt-1 text-sm">
                        {{ $t('Status:') }} {{ order.payment.status }}
                    </p>
                    <p
                        v-if="
                            order.payment_method === 'sslcommerz' &&
                            order.payment?.status === 'pending'
                        "
                        class="hs-muted mt-2 text-sm"
                    >
                        {{
                            $t(
                                'Complete payment within 15 minutes to keep this booking.',
                            )
                        }}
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
                    <h2 class="hs-h2">{{ $t('Provider') }}</h2>
                    <p v-if="order.provider" class="mt-2">
                        {{ order.provider.name }}
                        <span class="hs-muted text-sm"
                            >{{ $t('· rating') }}
                            {{ order.provider.avg_rating }}</span
                        >
                    </p>
                    <p v-else class="hs-muted mt-2 text-sm">
                        {{
                            $t(
                                'A provider has not been assigned yet. We will update this page.',
                            )
                        }}
                    </p>
                </section>

                <section class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Progress') }}</h2>
                    <OrderTimeline
                        class="mt-3"
                        :entries="order.timeline"
                        :timezone="timezone"
                    />
                    <p v-if="order.cancellation_reason" class="mt-2 text-sm">
                        {{ $t('Reason:') }} {{ order.cancellation_reason }}
                    </p>
                </section>

                <section v-if="order.abilities.cancel" class="hs-card p-5">
                    <h2 class="hs-h2">{{ $t('Need to cancel?') }}</h2>
                    <label class="hs-label mt-3" for="reason">{{
                        $t('Reason (optional)')
                    }}</label>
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
                        {{ $t('Cancel booking') }}
                    </button>
                </section>
            </div>
        </div>
    </MarketplaceLayout>
</template>
