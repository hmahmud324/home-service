<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Field from '@/components/marketplace/Field.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import type { AddressRow } from '@/types/marketplace';

defineProps<{
    addresses: AddressRow[];
    areas: { id: number; name: string }[];
}>();

const editingId = ref<number | null>(null);

const form = useForm({
    label: 'Home',
    service_area_id: null as number | null,
    address_line: '',
    landmark: '',
    unit: '',
    instructions: '',
    contact_name: '',
    contact_phone: '',
    is_default: false,
});

function edit(a: AddressRow): void {
    editingId.value = a.id;
    form.defaults({
        label: a.label,
        service_area_id: a.service_area_id,
        address_line: a.address_line,
        landmark: a.landmark ?? '',
        unit: a.unit ?? '',
        instructions: a.instructions ?? '',
        contact_name: a.contact_name ?? '',
        contact_phone: a.contact_phone ?? '',
        is_default: a.is_default,
    }).reset();
    form.clearErrors();
}

function cancelEdit(): void {
    editingId.value = null;
    form.defaults({
        label: 'Home',
        service_area_id: null,
        address_line: '',
        landmark: '',
        unit: '',
        instructions: '',
        contact_name: '',
        contact_phone: '',
        is_default: false,
    }).reset();
    form.clearErrors();
}

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => cancelEdit() };

    if (editingId.value) {
        form.put(`/customer/addresses/${editingId.value}`, options);
    } else {
        form.post('/customer/addresses', options);
    }
}

function remove(a: AddressRow): void {
    if (
        window.confirm(
            `Remove the address "${a.label}"? Past bookings keep their own copy of it.`,
        )
    ) {
        router.delete(`/customer/addresses/${a.id}`, { preserveScroll: true });
    }
}

function makeDefault(a: AddressRow): void {
    router.post(
        `/customer/addresses/${a.id}/default`,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <MarketplaceLayout :title="$t('Addresses')">
        <h1 class="hs-h1">{{ $t('Saved addresses') }}</h1>

        <div class="mt-4 grid gap-6 lg:grid-cols-2">
            <section :aria-label="$t('Your addresses')">
                <div v-if="addresses.length" class="grid gap-3">
                    <article
                        v-for="a in addresses"
                        :key="a.id"
                        class="hs-card p-4"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-semibold">
                                {{ a.label
                                }}<span
                                    v-if="a.is_default"
                                    class="hs-badge ml-2"
                                    data-tone="success"
                                    >{{ $t('✓ Default') }}</span
                                >
                            </p>
                            <p class="hs-muted text-sm">{{ a.area }}</p>
                        </div>
                        <p class="mt-1 text-sm">
                            {{ a.address_line
                            }}<span v-if="a.unit">, {{ a.unit }}</span>
                        </p>
                        <p v-if="a.landmark" class="hs-muted text-sm">
                            {{ $t('Near') }} {{ a.landmark }}
                        </p>
                        <p v-if="!a.serviceable" class="hs-error">
                            {{ $t('We do not serve this area right now.') }}
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="hs-btn"
                                @click="edit(a)"
                            >
                                {{ $t('Edit') }}
                            </button>
                            <button
                                v-if="!a.is_default"
                                type="button"
                                class="hs-btn"
                                @click="makeDefault(a)"
                            >
                                {{ $t('Make default') }}
                            </button>
                            <button
                                type="button"
                                class="hs-btn hs-btn-danger"
                                @click="remove(a)"
                            >
                                {{ $t('Remove') }}
                            </button>
                        </div>
                    </article>
                </div>
                <EmptyState
                    v-else
                    :title="$t('No addresses yet')"
                    hint="Add the place where the work will happen."
                />
            </section>

            <section class="hs-card h-fit p-5" aria-labelledby="form-title">
                <h2 id="form-title" class="hs-h2">
                    {{ editingId ? 'Edit address' : 'Add an address' }}
                </h2>

                <form class="mt-4 grid gap-3" @submit.prevent="submit">
                    <Field
                        :label="$t('Label')"
                        for-id="label"
                        :error="form.errors.label"
                    >
                        <input
                            id="label"
                            v-model="form.label"
                            class="hs-input"
                            maxlength="30"
                            :placeholder="$t('Home, Office…')"
                        />
                    </Field>
                    <Field
                        :label="$t('Service area')"
                        for-id="area"
                        :error="form.errors.service_area_id"
                    >
                        <select
                            id="area"
                            v-model="form.service_area_id"
                            class="hs-input"
                        >
                            <option :value="null" disabled>
                                {{ $t('Choose an area') }}
                            </option>
                            <option
                                v-for="area in areas"
                                :key="area.id"
                                :value="area.id"
                            >
                                {{ area.name }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        :label="$t('Street address')"
                        for-id="line"
                        :error="form.errors.address_line"
                    >
                        <input
                            id="line"
                            v-model="form.address_line"
                            class="hs-input"
                            maxlength="255"
                            autocomplete="street-address"
                        />
                    </Field>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <Field
                            :label="$t('Floor or unit')"
                            for-id="unit"
                            :error="form.errors.unit"
                        >
                            <input
                                id="unit"
                                v-model="form.unit"
                                class="hs-input"
                                maxlength="60"
                            />
                        </Field>
                        <Field
                            :label="$t('Landmark')"
                            for-id="landmark"
                            :error="form.errors.landmark"
                        >
                            <input
                                id="landmark"
                                v-model="form.landmark"
                                class="hs-input"
                                maxlength="120"
                            />
                        </Field>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <Field
                            :label="$t('Contact name')"
                            for-id="cname"
                            :error="form.errors.contact_name"
                        >
                            <input
                                id="cname"
                                v-model="form.contact_name"
                                class="hs-input"
                                maxlength="100"
                            />
                        </Field>
                        <Field
                            :label="$t('Contact phone')"
                            for-id="cphone"
                            :error="form.errors.contact_phone"
                        >
                            <input
                                id="cphone"
                                v-model="form.contact_phone"
                                class="hs-input"
                                inputmode="tel"
                                maxlength="30"
                            />
                        </Field>
                    </div>
                    <Field
                        :label="$t('Instructions for the provider')"
                        for-id="instr"
                        :error="form.errors.instructions"
                    >
                        <textarea
                            id="instr"
                            v-model="form.instructions"
                            class="hs-input"
                            rows="2"
                            maxlength="500"
                        />
                    </Field>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.is_default" type="checkbox" />
                        {{ $t('Use as my default address') }}
                    </label>

                    <div class="flex gap-2">
                        <button
                            type="submit"
                            class="hs-btn hs-btn-primary"
                            :disabled="form.processing"
                        >
                            {{ editingId ? 'Save changes' : 'Save address' }}
                        </button>
                        <button
                            v-if="editingId"
                            type="button"
                            class="hs-btn"
                            @click="cancelEdit"
                        >
                            {{ $t('Cancel') }}
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </MarketplaceLayout>
</template>
