<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Field from '@/components/marketplace/Field.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatMoney } from '@/lib/format';
import type { SharedProps } from '@/types/marketplace';

interface CouponRow {
    id: number;
    code: string;
    description: string | null;
    discount_type: 'fixed' | 'percentage';
    discount_value: string;
    minimum_order_amount: string;
    maximum_discount_amount: string | null;
    starts_at: string | null;
    expires_at: string | null;
    global_usage_limit: number | null;
    per_customer_usage_limit: number | null;
    is_active: boolean;
    applied_count: number;
    reversed_count: number;
    discount_total: string;
}

defineProps<{ coupons: CouponRow[] }>();

const page = usePage();
const marketplace = computed(
    () => (page.props as unknown as SharedProps).marketplace,
);
const timezone = computed(() => marketplace.value.timezone);
const currency = computed(() => marketplace.value.currency);

const editing = ref<number | null>(null);

const blank = {
    code: '',
    description: '',
    discount_type: 'percentage' as 'fixed' | 'percentage',
    discount_value: '10.00',
    minimum_order_amount: '0.00',
    maximum_discount_amount: '',
    starts_at: '',
    expires_at: '',
    global_usage_limit: '',
    per_customer_usage_limit: '',
    is_active: true,
};

const form = useForm({ ...blank });

function edit(coupon: CouponRow): void {
    editing.value = coupon.id;
    form.defaults({
        ...blank,
        code: coupon.code,
        description: coupon.description ?? '',
        discount_type: coupon.discount_type,
        discount_value: coupon.discount_value,
        minimum_order_amount: coupon.minimum_order_amount,
        maximum_discount_amount: coupon.maximum_discount_amount ?? '',
        starts_at: coupon.starts_at ?? '',
        expires_at: coupon.expires_at ?? '',
        global_usage_limit:
            coupon.global_usage_limit === null
                ? ''
                : String(coupon.global_usage_limit),
        per_customer_usage_limit:
            coupon.per_customer_usage_limit === null
                ? ''
                : String(coupon.per_customer_usage_limit),
        is_active: coupon.is_active,
    })
        .reset()
        .clearErrors();
}

function reset(): void {
    editing.value = null;
    form.defaults({ ...blank })
        .reset()
        .clearErrors();
}

function save(): void {
    const options = { preserveScroll: true, onSuccess: () => reset() };

    if (editing.value !== null) {
        form.put(`/admin/coupons/${editing.value}`, options);
    } else {
        form.post('/admin/coupons', options);
    }
}

function discountLabel(coupon: CouponRow): string {
    return coupon.discount_type === 'percentage'
        ? `${coupon.discount_value}% off services`
        : `${formatMoney(coupon.discount_value)} off services`;
}

function validity(coupon: CouponRow): string {
    if (!coupon.starts_at && !coupon.expires_at) {
        return 'Always valid';
    }

    const from = coupon.starts_at ? coupon.starts_at.replace('T', ' ') : 'now';
    const to = coupon.expires_at
        ? coupon.expires_at.replace('T', ' ')
        : 'no expiry';

    return `${from} → ${to}`;
}

function globalLimit(coupon: CouponRow): string {
    return coupon.global_usage_limit === null
        ? 'Unlimited'
        : `${coupon.applied_count} of ${coupon.global_usage_limit} used`;
}

function perCustomerLimit(coupon: CouponRow): string {
    return coupon.per_customer_usage_limit === null
        ? 'Unlimited per customer'
        : `${coupon.per_customer_usage_limit} per customer`;
}
</script>

<template>
    <MarketplaceLayout :title="$t('Coupons')">
        <h1 class="hs-h1">{{ $t('Coupons') }}</h1>
        <p class="hs-muted mt-1 text-sm">
            {{
                $t(
                    'Coupons are deactivated, never deleted, so redemption history and existing orders stay intact. The usage column counts applied and reversed redemptions from the coupon_usage ledger.',
                )
            }}
        </p>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_26rem]">
            <div class="hs-card">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>{{ $t('Coupon') }}</th>
                                <th>{{ $t('Discount') }}</th>
                                <th>{{ $t('Rules') }}</th>
                                <th>{{ $t('Usage') }}</th>
                                <th>{{ $t('Status') }}</th>
                                <th>
                                    <span class="sr-only">{{
                                        $t('Actions')
                                    }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="coupon in coupons" :key="coupon.id">
                                <td>
                                    <strong>{{ coupon.code }}</strong>
                                    <span class="hs-muted block text-xs">{{
                                        coupon.description || 'No description'
                                    }}</span>
                                    <span class="hs-muted block text-xs">{{
                                        validity(coupon)
                                    }}</span>
                                </td>
                                <td>
                                    {{ discountLabel(coupon) }}
                                    <span class="hs-muted block text-xs"
                                        >{{ $t('Min spend') }}
                                        {{
                                            formatMoney(
                                                coupon.minimum_order_amount,
                                            )
                                        }}</span
                                    >
                                    <span
                                        v-if="coupon.maximum_discount_amount"
                                        class="hs-muted block text-xs"
                                        >{{ $t('Max') }}
                                        {{
                                            formatMoney(
                                                coupon.maximum_discount_amount,
                                            )
                                        }}</span
                                    >
                                </td>
                                <td>
                                    <span class="block">{{
                                        globalLimit(coupon)
                                    }}</span>
                                    <span class="hs-muted block text-xs">{{
                                        perCustomerLimit(coupon)
                                    }}</span>
                                </td>
                                <td>
                                    <span class="block"
                                        >{{ coupon.applied_count }}
                                        {{ $t('applied') }}</span
                                    >
                                    <span class="hs-muted block text-xs"
                                        >{{ coupon.reversed_count }}
                                        {{ $t('reversed ·') }}
                                        {{ formatMoney(coupon.discount_total) }}
                                        {{ $t('discounted') }}</span
                                    >
                                </td>
                                <td>
                                    <StatusBadge
                                        :status="
                                            coupon.is_active
                                                ? 'approved'
                                                : 'suspended'
                                        "
                                        :label="
                                            coupon.is_active
                                                ? 'Active'
                                                : 'Inactive'
                                        "
                                    />
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="hs-btn"
                                        @click="edit(coupon)"
                                    >
                                        {{ $t('Edit') }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="coupons.length === 0">
                                <td colspan="6" class="hs-muted">
                                    {{
                                        $t(
                                            'No coupons yet. Create the first one.',
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <form class="hs-card grid h-fit gap-3 p-5" @submit.prevent="save">
                <h2 class="hs-h2">
                    {{ editing !== null ? 'Edit coupon' : 'New coupon' }}
                </h2>

                <Field
                    :label="$t('Code')"
                    for-id="k-code"
                    :error="form.errors.code"
                    hint="Stored uppercase. Letters, numbers, - and _ only."
                >
                    <input
                        id="k-code"
                        v-model="form.code"
                        class="hs-input"
                        maxlength="40"
                        autocomplete="off"
                    />
                </Field>

                <Field
                    :label="$t('Description')"
                    for-id="k-desc"
                    :error="form.errors.description"
                >
                    <input
                        id="k-desc"
                        v-model="form.description"
                        class="hs-input"
                        maxlength="255"
                    />
                </Field>

                <div class="grid grid-cols-2 gap-3">
                    <Field
                        :label="$t('Type')"
                        for-id="k-type"
                        :error="form.errors.discount_type"
                    >
                        <select
                            id="k-type"
                            v-model="form.discount_type"
                            class="hs-input"
                        >
                            <option value="percentage">
                                {{ $t('Percentage') }}
                            </option>
                            <option value="fixed">
                                {{ $t('Fixed amount') }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        :label="$t('Value')"
                        for-id="k-value"
                        :error="form.errors.discount_value"
                        :hint="
                            form.discount_type === 'percentage'
                                ? '1–100'
                                : `Amount in ${currency}`
                        "
                    >
                        <input
                            id="k-value"
                            v-model="form.discount_value"
                            class="hs-input"
                            inputmode="decimal"
                        />
                    </Field>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <Field
                        :label="$t('Minimum spend')"
                        for-id="k-min"
                        :error="form.errors.minimum_order_amount"
                    >
                        <input
                            id="k-min"
                            v-model="form.minimum_order_amount"
                            class="hs-input"
                            inputmode="decimal"
                        />
                    </Field>
                    <Field
                        :label="$t('Maximum discount')"
                        for-id="k-max"
                        :error="form.errors.maximum_discount_amount"
                        hint="Empty = no cap"
                    >
                        <input
                            id="k-max"
                            v-model="form.maximum_discount_amount"
                            class="hs-input"
                            inputmode="decimal"
                        />
                    </Field>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <Field
                        :label="$t('Starts')"
                        for-id="k-start"
                        :error="form.errors.starts_at"
                    >
                        <input
                            id="k-start"
                            v-model="form.starts_at"
                            type="datetime-local"
                            class="hs-input"
                        />
                    </Field>
                    <Field
                        :label="$t('Expires')"
                        for-id="k-end"
                        :error="form.errors.expires_at"
                        hint="Must be after the start."
                    >
                        <input
                            id="k-end"
                            v-model="form.expires_at"
                            type="datetime-local"
                            class="hs-input"
                        />
                    </Field>
                </div>
                <p class="hs-hint -mt-1">
                    {{ $t('Validity times are in') }} {{ timezone
                    }}{{ $t('; empty means always valid.') }}
                </p>

                <div class="grid grid-cols-2 gap-3">
                    <Field
                        :label="$t('Global limit')"
                        for-id="k-global"
                        :error="form.errors.global_usage_limit"
                        hint="Empty = unlimited"
                    >
                        <input
                            id="k-global"
                            v-model="form.global_usage_limit"
                            type="number"
                            min="1"
                            class="hs-input"
                        />
                    </Field>
                    <Field
                        :label="$t('Per customer')"
                        for-id="k-customer"
                        :error="form.errors.per_customer_usage_limit"
                        hint="Empty = unlimited"
                    >
                        <input
                            id="k-customer"
                            v-model="form.per_customer_usage_limit"
                            type="number"
                            min="1"
                            class="hs-input"
                        />
                    </Field>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.is_active" type="checkbox" />
                    {{ $t('Active (customers can redeem it)') }}
                </label>

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="form.processing"
                    >
                        {{
                            editing !== null ? 'Save changes' : 'Create coupon'
                        }}
                    </button>
                    <button
                        v-if="editing !== null"
                        type="button"
                        class="hs-btn"
                        @click="reset"
                    >
                        {{ $t('Cancel') }}
                    </button>
                </div>
            </form>
        </div>
    </MarketplaceLayout>
</template>
