<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import {
    Calendar,
    CheckCircle2,
    Clock,
    MapPin,
    Minus,
    Plus,
    Tag,
} from '@lucide/vue';
import { AnimatePresence, motion } from 'motion-v';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import MediaThumb from '@/components/marketplace/MediaThumb.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDuration, formatMoney } from '@/lib/format';
import { postJson } from '@/lib/http';
import {
    alertAnimate,
    alertExit,
    alertInitial,
    subtleFadeAnimate,
    subtleFadeExit,
    subtleFadeInitial,
    subtleTransition,
} from '@/lib/motion';
import type { QuoteResult, ServiceCard } from '@/types/marketplace';

interface AddressOption {
    id: number;
    label: string;
    address_line: string;
    area: string | null;
    contact_phone: string | null;
    serviceable: boolean;
    is_default: boolean;
}

interface QuoteResponse {
    quote?: QuoteResult;
    coupon_error?: string | null;
    availability?: { ok: boolean; message: string } | null;
    message?: string;
}

interface DateChip {
    iso: string;
    dayNum: string;
    weekday: string;
    month: string;
    tag: string | null;
}

const props = defineProps<{
    services: ServiceCard[];
    addresses: AddressOption[];
    timeSlots: { id: number; label: string }[];
    preselected: number[];
    minDate: string;
    maxDate: string;
    idempotencyKey: string;
    onlinePaymentAvailable: boolean;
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
    payment_method: 'cash' as 'cash' | 'sslcommerz',
    payment_phone: defaultAddress?.contact_phone ?? '',
    coupon_code: '',
    customer_notes: '',
    idempotency_key: props.idempotencyKey,
});

watch(
    () => form.customer_address_id,
    (addressId) => {
        form.payment_phone =
            props.addresses.find((address) => address.id === addressId)
                ?.contact_phone ?? '';
    },
);

const itemsError = computed(
    () => (form.errors as Record<string, string | undefined>)['items'],
);

function toggle(service: ServiceCard, on: boolean): void {
    quantities[service.id] = on ? 1 : 0;
}

function stepQuantity(serviceId: number, delta: number): void {
    const next = (quantities[serviceId] ?? 0) + delta;
    quantities[serviceId] = Math.min(10, Math.max(0, next));
}

// Pure calendar-date chip generator (avoids local timezone off-by-one shifts).
const dateChips = computed<DateChip[]>(() => {
    const [sy, sm, sd] = props.minDate.split('-').map(Number);
    const [ey, em, ed] = props.maxDate.split('-').map(Number);
    if (!sy || !sm || !sd || !ey || !em || !ed) return [];

    const startMs = Date.UTC(sy, sm - 1, sd);
    const endMs = Date.UTC(ey, em - 1, ed);
    const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    const months = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'May',
        'Jun',
        'Jul',
        'Aug',
        'Sep',
        'Oct',
        'Nov',
        'Dec',
    ];

    const chips: DateChip[] = [];
    for (let i = 0; i < 14; i++) {
        const ms = startMs + i * 86_400_000;
        if (ms > endMs) break;
        const d = new Date(ms);
        const y = d.getUTCFullYear();
        const m = String(d.getUTCMonth() + 1).padStart(2, '0');
        const day = String(d.getUTCDate()).padStart(2, '0');
        chips.push({
            iso: `${y}-${m}-${day}`,
            dayNum: String(d.getUTCDate()),
            weekday: weekdays[d.getUTCDay()],
            month: months[d.getUTCMonth()],
            tag: i === 0 ? 'Today' : i === 1 ? 'Tomorrow' : null,
        });
    }

    return chips;
});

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
    <MarketplaceLayout :title="$t('Book a service')">
        <div class="border-b border-[var(--hs-line)] pb-4">
            <span class="hs-eyebrow">{{ $t('Booking Checkout') }}</span>
            <h1 class="hs-h1 mt-1">{{ $t('Book a service') }}</h1>
            <p class="hs-muted mt-1 text-sm">
                {{
                    $t(
                        'Pick your services, Dhaka address, and 2-hour arrival window.',
                    )
                }}
            </p>
        </div>

        <div
            v-if="addresses.length === 0"
            class="hs-alert mt-4"
            data-tone="warn"
        >
            {{ $t('You need a saved address first.') }}
            <Link href="/customer/addresses" class="hs-link">{{
                $t('Add an address')
            }}</Link
            >{{ $t(', then come back.') }}
        </div>

        <form
            class="mt-6 grid gap-6 lg:grid-cols-[1fr_22.5rem]"
            @submit.prevent="submit"
        >
            <div class="grid gap-6">
                <ErrorSummary />

                <!-- 1. Choose services -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">
                        {{ $t('1. Choose services') }}
                    </legend>
                    <p v-if="itemsError" class="hs-error" role="alert">
                        {{ itemsError }}
                    </p>
                    <ul class="mt-3 grid gap-2.5">
                        <li
                            v-for="s in services"
                            :key="s.id"
                            class="hs-choice-card flex flex-wrap items-center justify-between gap-3 p-3"
                            :data-selected="(quantities[s.id] ?? 0) > 0"
                        >
                            <label
                                class="flex flex-1 cursor-pointer items-center gap-3"
                            >
                                <input
                                    type="checkbox"
                                    class="h-4 w-4 accent-[var(--hs-green)]"
                                    :checked="(quantities[s.id] ?? 0) > 0"
                                    @change="
                                        toggle(
                                            s,
                                            ($event.target as HTMLInputElement)
                                                .checked,
                                        )
                                    "
                                />
                                <div
                                    class="h-12 w-12 shrink-0 overflow-hidden rounded-lg border border-[var(--hs-line)]"
                                >
                                    <MediaThumb
                                        :src="s.image_url"
                                        :alt="s.name"
                                        :category-slug="s.category?.slug"
                                        aspect="square"
                                    />
                                </div>
                                <span>
                                    <span class="block font-semibold">{{
                                        s.name
                                    }}</span>
                                    <span
                                        class="hs-muted block text-sm tabular-nums"
                                    >
                                        {{ formatMoney(s.base_price) }} +
                                        {{ formatMoney(s.visiting_fee) }}
                                        {{ $t('visiting fee ·') }}
                                        {{
                                            formatDuration(
                                                s.estimated_duration_minutes,
                                            )
                                        }}
                                    </span>
                                </span>
                            </label>

                            <AnimatePresence>
                                <motion.div
                                    v-if="(quantities[s.id] ?? 0) > 0"
                                    :key="`qty-${s.id}`"
                                    class="flex items-center gap-1.5 rounded-lg border border-[var(--hs-line)] bg-[var(--hs-surface)] p-1"
                                    :initial="subtleFadeInitial"
                                    :animate="subtleFadeAnimate"
                                    :exit="subtleFadeExit"
                                    :transition="subtleTransition(0, 0.16)"
                                >
                                    <button
                                        type="button"
                                        class="flex h-7 w-7 items-center justify-center rounded-md hover:bg-[var(--hs-green-soft)]"
                                        :aria-label="`Decrease quantity for ${s.name}`"
                                        @click="stepQuantity(s.id, -1)"
                                    >
                                        <Minus
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                    <label :for="`qty-${s.id}`" class="sr-only"
                                        >{{ $t('Quantity for') }}
                                        {{ s.name }}</label
                                    >
                                    <input
                                        :id="`qty-${s.id}`"
                                        v-model.number="quantities[s.id]"
                                        type="number"
                                        min="1"
                                        max="10"
                                        class="w-9 bg-transparent text-center text-sm font-bold tabular-nums focus:outline-none"
                                    />
                                    <button
                                        type="button"
                                        class="flex h-7 w-7 items-center justify-center rounded-md hover:bg-[var(--hs-green-soft)] disabled:opacity-40"
                                        :disabled="
                                            (quantities[s.id] ?? 0) >= 10
                                        "
                                        :aria-label="`Increase quantity for ${s.name}`"
                                        @click="stepQuantity(s.id, 1)"
                                    >
                                        <Plus
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </motion.div>
                            </AnimatePresence>
                        </li>
                    </ul>
                </fieldset>

                <!-- 2. Where -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">{{ $t('2. Where') }}</legend>
                    <p
                        v-if="form.errors.customer_address_id"
                        class="hs-error"
                        role="alert"
                    >
                        {{ form.errors.customer_address_id }}
                    </p>

                    <div
                        v-if="addresses.length"
                        class="mt-3 grid gap-2.5 sm:grid-cols-2"
                    >
                        <button
                            v-for="a in addresses"
                            :key="a.id"
                            type="button"
                            class="hs-choice-card flex flex-col items-start gap-1 p-3.5 text-left disabled:cursor-not-allowed disabled:opacity-55"
                            :disabled="!a.serviceable"
                            :data-selected="form.customer_address_id === a.id"
                            :aria-pressed="form.customer_address_id === a.id"
                            @click="form.customer_address_id = a.id"
                        >
                            <div
                                class="flex w-full items-center justify-between gap-2"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 font-semibold"
                                >
                                    <MapPin
                                        class="h-4 w-4 text-[var(--hs-green)]"
                                        aria-hidden="true"
                                    />
                                    {{ a.label }}
                                </span>
                                <span
                                    v-if="a.area"
                                    class="hs-badge text-[11px]"
                                    >{{ a.area }}</span
                                >
                            </div>
                            <span class="hs-muted text-xs">{{
                                a.address_line
                            }}</span>
                            <span
                                v-if="!a.serviceable"
                                class="text-xs font-semibold text-[var(--hs-danger)]"
                            >
                                {{ $t('Area not currently served') }}
                            </span>
                            <span
                                v-else-if="a.is_default"
                                class="text-[11px] font-semibold text-[var(--hs-green)]"
                            >
                                {{ $t('Default address') }}
                            </span>
                        </button>
                    </div>
                    <p v-else class="hs-muted mt-3 text-sm">
                        {{ $t('No saved addresses yet.') }}
                        <Link href="/customer/addresses" class="hs-link">{{
                            $t('Add an address')
                        }}</Link>
                        {{ $t('to continue.') }}
                    </p>
                </fieldset>

                <!-- 3. When (Sheba-style date strip + slot pills) -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">{{ $t('3. When') }}</legend>

                    <div class="mt-3">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span class="hs-label mb-0">{{
                                $t('Select date')
                            }}</span>
                            <label
                                for="date"
                                class="hs-muted inline-flex items-center gap-1.5 text-xs"
                            >
                                <Calendar
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                                <span>{{ $t('Or pick exact date:') }}</span>
                                <input
                                    id="date"
                                    v-model="form.scheduled_date"
                                    type="date"
                                    class="rounded-md border border-[var(--hs-line)] bg-[var(--hs-surface)] px-2 py-1 text-xs text-[var(--hs-ink)]"
                                    :min="minDate"
                                    :max="maxDate"
                                />
                            </label>
                        </div>

                        <div
                            class="mt-2.5 flex gap-2 overflow-x-auto pb-1.5"
                            role="group"
                            :aria-label="$t('Quick date options')"
                        >
                            <button
                                v-for="chip in dateChips"
                                :key="chip.iso"
                                type="button"
                                class="hs-date-chip shrink-0"
                                :data-selected="
                                    form.scheduled_date === chip.iso
                                "
                                :aria-pressed="form.scheduled_date === chip.iso"
                                @click="form.scheduled_date = chip.iso"
                            >
                                <span
                                    class="block text-[10px] font-semibold uppercase opacity-75"
                                >
                                    {{ chip.tag ?? chip.weekday }}
                                </span>
                                <span
                                    class="mt-0.5 block text-base font-bold tabular-nums"
                                >
                                    {{ chip.dayNum }}
                                </span>
                                <span class="block text-[11px] opacity-80">
                                    {{ chip.month }}
                                </span>
                            </button>
                        </div>
                        <p
                            v-if="form.errors.scheduled_date"
                            class="hs-error"
                            role="alert"
                        >
                            {{ form.errors.scheduled_date }}
                        </p>
                    </div>

                    <div class="mt-5">
                        <span class="hs-label">{{
                            $t('Select 2-hour time slot')
                        }}</span>
                        <div
                            class="mt-2 grid gap-2 sm:grid-cols-2"
                            role="group"
                            :aria-label="$t('Time slots')"
                        >
                            <button
                                v-for="t in timeSlots"
                                :key="t.id"
                                type="button"
                                class="hs-slot-pill flex items-center justify-between gap-2"
                                :data-selected="form.time_slot_id === t.id"
                                :aria-pressed="form.time_slot_id === t.id"
                                @click="form.time_slot_id = t.id"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <Clock
                                        class="h-4 w-4 text-[var(--hs-green)]"
                                        aria-hidden="true"
                                    />
                                    <span>{{ t.label }}</span>
                                </span>
                                <CheckCircle2
                                    v-if="form.time_slot_id === t.id"
                                    class="h-4 w-4 text-[var(--hs-green)]"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <p
                            v-if="form.errors.time_slot_id"
                            class="hs-error"
                            role="alert"
                        >
                            {{ form.errors.time_slot_id }}
                        </p>
                    </div>

                    <AnimatePresence>
                        <motion.p
                            v-if="availability"
                            key="availability-status"
                            class="mt-3 text-sm font-medium"
                            :class="
                                availability.ok
                                    ? 'text-[var(--hs-green)]'
                                    : 'hs-error'
                            "
                            role="status"
                            :initial="alertInitial"
                            :animate="alertAnimate"
                            :exit="alertExit"
                            :transition="subtleTransition(0, 0.16)"
                        >
                            <span aria-hidden="true">{{
                                availability.ok ? '✓' : '✕'
                            }}</span>
                            {{ availability.message }}
                        </motion.p>
                    </AnimatePresence>
                </fieldset>

                <!-- 4. Coupon & notes -->
                <fieldset class="hs-card p-5">
                    <legend class="hs-h2 px-1">
                        {{ $t('4. Coupon and notes') }}
                    </legend>
                    <div class="mt-3 grid gap-3">
                        <Field
                            :label="$t('Coupon code (optional)')"
                            for-id="coupon"
                            :error="couponError ?? form.errors.coupon_code"
                        >
                            <div class="relative">
                                <Tag
                                    class="hs-muted pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2"
                                    aria-hidden="true"
                                />
                                <input
                                    id="coupon"
                                    v-model="form.coupon_code"
                                    class="hs-input pl-9"
                                    maxlength="40"
                                    autocomplete="off"
                                    :placeholder="
                                        $t('Enter promo code if you have one')
                                    "
                                    style="text-transform: uppercase"
                                />
                            </div>
                        </Field>
                        <Field
                            :label="$t('Notes for the provider (optional)')"
                            for-id="notes"
                            :error="form.errors.customer_notes"
                        >
                            <textarea
                                id="notes"
                                v-model="form.customer_notes"
                                class="hs-input"
                                rows="2"
                                maxlength="500"
                                :placeholder="
                                    $t(
                                        'Gate instructions, floor number, or issue details',
                                    )
                                "
                            />
                        </Field>
                    </div>
                </fieldset>

                <fieldset
                    v-if="form.payment_method === 'sslcommerz'"
                    class="hs-card p-5"
                >
                    <legend class="hs-h2 px-1">
                        {{ $t('5. Online payment contact') }}
                    </legend>
                    <Field
                        :label="$t('Phone number for payment')"
                        for-id="payment-phone"
                        :error="form.errors.payment_phone"
                        hint="SSLCOMMERZ uses this number for the hosted checkout."
                    >
                        <input
                            id="payment-phone"
                            v-model="form.payment_phone"
                            class="hs-input"
                            type="tel"
                            inputmode="tel"
                            autocomplete="tel"
                            maxlength="30"
                            required
                        />
                    </Field>
                </fieldset>
            </div>

            <aside
                class="h-fit lg:sticky lg:top-20"
                :aria-label="$t('Price summary')"
            >
                <div class="hs-card p-5">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="hs-h2">{{ $t('Price summary') }}</h2>
                        <span
                            v-if="quoting"
                            class="hs-muted text-xs font-medium"
                            >{{ $t('Updating…') }}</span
                        >
                    </div>

                    <p v-if="quoteError" class="hs-error mt-3" role="alert">
                        {{ quoteError }}
                    </p>
                    <p v-else-if="!quote" class="hs-muted mt-3 text-sm">
                        {{
                            $t(
                                'Select a service to see the server-calculated price.',
                            )
                        }}
                    </p>

                    <template v-else>
                        <ul class="mt-3 grid gap-2.5 text-sm">
                            <AnimatePresence>
                                <motion.li
                                    v-for="l in quote.lines"
                                    :key="l.service_id"
                                    class="flex justify-between gap-3"
                                    :initial="subtleFadeInitial"
                                    :animate="subtleFadeAnimate"
                                    :exit="subtleFadeExit"
                                    :transition="subtleTransition(0, 0.16)"
                                >
                                    <span
                                        >{{ l.name }} × {{ l.quantity
                                        }}<span class="hs-muted block text-xs"
                                            >{{ $t('includes') }}
                                            {{
                                                formatMoney(
                                                    l.visiting_fee,
                                                    quote.currency,
                                                )
                                            }}
                                            {{ $t('visiting fee') }}</span
                                        ></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        formatMoney(
                                            l.line_subtotal,
                                            quote.currency,
                                        )
                                    }}</span>
                                </motion.li>
                            </AnimatePresence>
                        </ul>
                        <dl
                            class="mt-3 grid grid-cols-2 gap-y-1.5 border-t border-[var(--hs-line)] pt-3 text-sm"
                        >
                            <dt class="hs-muted">{{ $t('Subtotal') }}</dt>
                            <dd class="text-right tabular-nums">
                                {{
                                    formatMoney(quote.subtotal, quote.currency)
                                }}
                            </dd>
                            <template v-if="Number(quote.discount) > 0">
                                <dt class="hs-muted">
                                    {{ $t('Coupon') }} {{ quote.coupon_code }}
                                </dt>
                                <dd
                                    class="text-right font-semibold text-[var(--hs-green)] tabular-nums"
                                >
                                    −{{
                                        formatMoney(
                                            quote.discount,
                                            quote.currency,
                                        )
                                    }}
                                </dd>
                            </template>
                            <dt class="pt-1 font-semibold">
                                {{ $t('Total') }}
                            </dt>
                            <dd
                                class="pt-1 text-right text-xl font-bold text-[var(--hs-green)] tabular-nums"
                            >
                                {{ formatMoney(quote.total, quote.currency) }}
                            </dd>
                        </dl>
                    </template>

                    <fieldset
                        class="mt-4 border-t border-[var(--hs-line)] pt-3"
                    >
                        <legend class="hs-label">
                            {{ $t('Payment method') }}
                        </legend>
                        <label class="mt-2 flex items-start gap-2 text-sm">
                            <input
                                v-model="form.payment_method"
                                type="radio"
                                value="cash"
                                class="mt-1 accent-[var(--hs-green)]"
                            />
                            <span>
                                <span class="font-medium">{{
                                    $t('Cash after service')
                                }}</span>
                                <span class="hs-muted block text-xs">{{
                                    $t(
                                        'Pay the provider when the job is completed.',
                                    )
                                }}</span>
                            </span>
                        </label>
                        <label class="mt-2 flex items-start gap-2 text-sm">
                            <input
                                v-model="form.payment_method"
                                type="radio"
                                value="sslcommerz"
                                class="mt-1 accent-[var(--hs-green)]"
                                :disabled="!onlinePaymentAvailable"
                            />
                            <span>
                                <span class="font-medium">{{
                                    $t('Pay online with SSLCOMMERZ')
                                }}</span>
                                <span class="hs-muted block text-xs">{{
                                    $t(
                                        'Payment is required now; the booking is held for 15 minutes.',
                                    )
                                }}</span>
                            </span>
                        </label>
                        <div
                            v-if="!onlinePaymentAvailable"
                            class="hs-alert mt-3"
                            data-tone="warn"
                            role="status"
                        >
                            <p class="font-semibold">
                                {{ $t('SSLCOMMERZ checkout placeholder') }}
                            </p>
                            <p class="mt-1 text-sm">
                                {{
                                    $t(
                                        'Online checkout is not connected yet. You can still place this booking and pay the provider in cash.',
                                    )
                                }}
                            </p>
                            <button
                                type="button"
                                class="hs-btn mt-3 w-full"
                                disabled
                            >
                                {{ $t('Online payment setup pending') }}
                            </button>
                        </div>
                        <p
                            v-if="form.errors.payment_method"
                            class="hs-error mt-2 text-sm"
                            role="alert"
                        >
                            {{ form.errors.payment_method }}
                        </p>
                    </fieldset>

                    <button
                        type="submit"
                        class="hs-btn hs-btn-accent mt-4 w-full"
                        :disabled="!canSubmit"
                    >
                        {{
                            form.processing
                                ? form.payment_method === 'sslcommerz'
                                    ? 'Starting checkout…'
                                    : 'Placing booking…'
                                : form.payment_method === 'sslcommerz'
                                  ? 'Continue to SSLCOMMERZ'
                                  : 'Place booking'
                        }}
                    </button>
                </div>
            </aside>
        </form>
    </MarketplaceLayout>
</template>
