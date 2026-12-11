<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDuration, formatMoney } from '@/lib/format';
import { postJson } from '@/lib/http';
import type { QuoteResult, ServiceCard } from '@/types/marketplace';

interface AddressOption {
    id: number;
    label: string;
    address_line: string;
    area: string | null;
    serviceable: boolean;
    is_default: boolean;
}

interface QuoteResponse {
    quote?: QuoteResult;
    coupon_error?: string | null;
    availability?: { ok: boolean; message: string } | null;
    message?: string;
}

const props = defineProps<{
    services: ServiceCard[];
    addresses: AddressOption[];
    timeSlots: { id: number; label: string }[];
    preselected: number[];
    minDate: string;
    maxDate: string;
    idempotencyKey: string;
}>();

// Quantities by service id. 0 = not selected. The price shown is always the server's quote.
const quantities = reactive<Record<number, number>>({});
props.preselected.forEach((id) => (quantities[id] = 1));

const items = computed(() =>
    Object.entries(quantities)
        .filter(([, qty]) => qty > 0)
        .map(([id, qty]) => ({ service_id: Number(id), quantity: qty })),
);

const defaultAddress =
    props.addresses.find((a) => a.is_default && a.serviceable) ??
    props.addresses.find((a) => a.serviceable);

const form = useForm({
    customer_address_id: (defaultAddress?.id ?? null) as number | null,
    scheduled_date: props.minDate,
    time_slot_id: null as number | null,
    coupon_code: '',
    customer_notes: '',
    idempotency_key: props.idempotencyKey,
});

const itemsError = computed(
    () => (form.errors as Record<string, string | undefined>)['items'],
);

function toggle(service: ServiceCard, on: boolean): void {
    quantities[service.id] = on ? 1 : 0;
}

// ---- live server quote (debounced) ----
const quote = ref<QuoteResult | null>(null);
const couponError = ref<string | null>(null);
const availability = ref<{ ok: boolean; message: string } | null>(null);
const quoteError = ref<string | null>(null);
const quoting = ref(false);

let timer: number | undefined;
let controller: AbortController | undefined;

function refreshQuote(): void {
    window.clearTimeout(timer);

    if (items.value.length === 0) {
        controller?.abort();
        quote.value = null;
        availability.value = null;
        quoteError.value = null;
        couponError.value = null;

        return;
    }

    timer = window.setTimeout(async () => {
        controller?.abort();
        controller = new AbortController();
        quoting.value = true;

        try {
            const res = await postJson<QuoteResponse>(
                '/book/quote',
                {
                    items: items.value,
                    coupon_code: form.coupon_code.trim() || null,
                    customer_address_id: form.customer_address_id,
                    scheduled_date: form.scheduled_date,
                    time_slot_id: form.time_slot_id,
                },
                controller.signal,
            );

            if (res.ok && res.data.quote) {
                quote.value = res.data.quote;
                couponError.value = res.data.coupon_error ?? null;
                availability.value = res.data.availability ?? null;
                quoteError.value = null;
            } else {
                quote.value = null;
                quoteError.value =
                    res.data.message ??
                    'We could not calculate the price. Please check your selection.';
            }
        } catch (error) {
            if ((error as Error).name !== 'AbortError') {
                quoteError.value =
                    'We could not reach the server. Check your connection and try again.';
            }
        } finally {
            quoting.value = false;
        }
    }, 350);
}

watch(
    [
        items,
        () => form.coupon_code,
        () => form.customer_address_id,
        () => form.scheduled_date,
        () => form.time_slot_id,
    ],
    refreshQuote,
    {
        deep: true,
        immediate: true,
    },
);

onBeforeUnmount(() => {
    window.clearTimeout(timer);
    controller?.abort();
});

const canSubmit = computed(
    () =>
        items.value.length > 0 &&
        form.customer_address_id !== null &&
        form.time_slot_id !== null &&
        !!form.scheduled_date &&
        availability.value?.ok !== false &&
        !quoting.value &&
        !form.processing,
);

function submit(): void {
    form.transform((data) => ({ ...data, items: items.value })).post('/book');
}
</script>

<template>
    <MarketplaceLayout title="Book a service">
        <h1 class="hs-h1">Book a service</h1>

        <div
            v-if="addresses.length === 0"
            class="hs-alert mt-4"
            data-tone="warn"
        >
            You need a saved address first.
            <Link href="/customer/addresses" class="hs-link"
                >Add an address</Link
            >, then come back.
        </div>

        <form
            class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]"
            @submit.prevent="submit"
        >
            <div class="grid gap-6">
                <ErrorSummary />

                <!-- 1 -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">1. Choose services</legend>
                    <p v-if="itemsError" class="hs-error" role="alert">
                        {{ itemsError }}
                    </p>
                    <ul class="mt-3 grid gap-2">
                        <li
                            v-for="s in services"
                            :key="s.id"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[var(--hs-line)] p-3"
                        >
                            <label class="flex flex-1 items-start gap-3">
                                <input
                                    type="checkbox"
                                    class="mt-1"
                                    :checked="(quantities[s.id] ?? 0) > 0"
                                    @change="
                                        toggle(
                                            s,
                                            ($event.target as HTMLInputElement)
                                                .checked,
                                        )
                                    "
                                />
                                <span>
                                    <span class="block font-semibold">{{
                                        s.name
                                    }}</span>
                                    <span class="hs-muted block text-sm">
                                        {{ formatMoney(s.base_price) }} +
                                        {{ formatMoney(s.visiting_fee) }}
                                        visiting fee ·
                                        {{
                                            formatDuration(
                                                s.estimated_duration_minutes,
                                            )
                                        }}
                                    </span>
                                </span>
                            </label>
                            <div
                                v-if="(quantities[s.id] ?? 0) > 0"
                                class="flex items-center gap-2"
                            >
                                <label :for="`qty-${s.id}`" class="text-sm"
                                    >Quantity</label
                                >
                                <input
                                    :id="`qty-${s.id}`"
                                    v-model.number="quantities[s.id]"
                                    type="number"
                                    min="1"
                                    max="10"
                                    class="hs-input"
                                    style="width: 5rem"
                                />
                            </div>
                        </li>
                    </ul>
                </fieldset>

                <!-- 2 -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">2. Where</legend>
                    <div class="mt-3">
                        <Field
                            label="Address"
                            for-id="address"
                            :error="form.errors.customer_address_id"
                        >
                            <select
                                id="address"
                                v-model="form.customer_address_id"
                                class="hs-input"
                            >
                                <option :value="null" disabled>
                                    Choose an address
                                </option>
                                <option
                                    v-for="a in addresses"
                                    :key="a.id"
                                    :value="a.id"
                                    :disabled="!a.serviceable"
                                >
                                    {{ a.label }} · {{ a.address_line }} ({{
                                        a.area
                                    }}){{
                                        a.serviceable ? '' : ' – not served'
                                    }}
                                </option>
                            </select>
                        </Field>
                    </div>
                </fieldset>

                <!-- 3 -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">3. When</legend>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <Field
                            label="Date"
                            for-id="date"
                            :error="form.errors.scheduled_date"
                        >
                            <input
                                id="date"
                                v-model="form.scheduled_date"
                                type="date"
                                class="hs-input"
                                :min="minDate"
                                :max="maxDate"
                            />
                        </Field>
                        <Field
                            label="Time slot"
                            for-id="slot"
                            :error="form.errors.time_slot_id"
                        >
                            <select
                                id="slot"
                                v-model="form.time_slot_id"
                                class="hs-input"
                            >
                                <option :value="null" disabled>
                                    Choose a slot
                                </option>
                                <option
                                    v-for="t in timeSlots"
                                    :key="t.id"
                                    :value="t.id"
                                >
                                    {{ t.label }}
                                </option>
                            </select>
                        </Field>
                    </div>
                    <p
                        v-if="availability"
                        class="mt-3 text-sm"
                        :class="availability.ok ? '' : 'hs-error'"
                        role="status"
                    >
                        <span aria-hidden="true">{{
                            availability.ok ? '✓' : '✕'
                        }}</span>
                        {{ availability.message }}
                    </p>
                </fieldset>

                <!-- 4 -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">4. Coupon and notes</legend>
                    <div class="mt-3 grid gap-3">
                        <Field
                            label="Coupon code (optional)"
                            for-id="coupon"
                            :error="couponError ?? form.errors.coupon_code"
                        >
                            <input
                                id="coupon"
                                v-model="form.coupon_code"
                                class="hs-input"
                                maxlength="40"
                                autocomplete="off"
                                style="text-transform: uppercase"
                            />
                        </Field>
                        <Field
                            label="Notes for the provider (optional)"
                            for-id="notes"
                            :error="form.errors.customer_notes"
                        >
                            <textarea
                                id="notes"
                                v-model="form.customer_notes"
                                class="hs-input"
                                rows="2"
                                maxlength="500"
                            />
                        </Field>
                    </div>
                </fieldset>
            </div>

            <aside class="h-fit lg:sticky lg:top-4" aria-label="Price summary">
                <div class="hs-card p-5">
                    <h2 class="hs-h2">Price</h2>

                    <p v-if="quoteError" class="hs-error mt-3" role="alert">
                        {{ quoteError }}
                    </p>
                    <p v-else-if="!quote" class="hs-muted mt-3 text-sm">
                        Select a service to see the price.
                    </p>

                    <template v-else>
                        <ul class="mt-3 grid gap-2 text-sm">
                            <li
                                v-for="l in quote.lines"
                                :key="l.service_id"
                                class="flex justify-between gap-3"
                            >
                                <span
                                    >{{ l.name }} × {{ l.quantity
                                    }}<span class="hs-muted block text-xs"
                                        >includes
                                        {{
                                            formatMoney(
                                                l.visiting_fee,
                                                quote.currency,
                                            )
                                        }}
                                        visiting fee</span
                                    ></span
                                >
                                <span>{{
                                    formatMoney(l.line_subtotal, quote.currency)
                                }}</span>
                            </li>
                        </ul>
                        <dl
                            class="mt-3 grid grid-cols-2 gap-y-1 border-t border-[var(--hs-line)] pt-3 text-sm"
                        >
                            <dt class="hs-muted">Subtotal</dt>
                            <dd class="text-right">
                                {{
                                    formatMoney(quote.subtotal, quote.currency)
                                }}
                            </dd>
                            <template v-if="Number(quote.discount) > 0">
                                <dt class="hs-muted">
                                    Coupon {{ quote.coupon_code }}
                                </dt>
                                <dd class="text-right">
                                    −{{
                                        formatMoney(
                                            quote.discount,
                                            quote.currency,
                                        )
                                    }}
                                </dd>
                            </template>
                            <dt class="font-semibold">Total</dt>
                            <dd class="text-right text-xl font-bold">
                                {{ formatMoney(quote.total, quote.currency) }}
                            </dd>
                        </dl>
                    </template>

                    <p class="hs-muted mt-3 text-xs">
                        Payment is not collected online yet. The final amount is
                        confirmed by the server when you book.
                    </p>

                    <button
                        type="submit"
                        class="hs-btn hs-btn-accent mt-4 w-full"
                        :disabled="!canSubmit"
                    >
                        {{
                            form.processing
                                ? 'Placing booking…'
                                : 'Place booking'
                        }}
                    </button>
                </div>
            </aside>
        </form>
    </MarketplaceLayout>
</template>
