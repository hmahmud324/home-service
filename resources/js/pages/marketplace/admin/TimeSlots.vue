<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/marketplace/Field.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';

interface SlotRow {
    id: number;
    label: string;
    starts_at: string;
    ends_at: string;
    is_active: boolean;
    sort_order: number;
    orders_count: number;
}

defineProps<{ timeSlots: SlotRow[] }>();

const editing = ref<number | null>(null);

const blank = {
    label: '',
    starts_at: '09:00',
    ends_at: '11:00',
    sort_order: 0,
    is_active: true,
};
const form = useForm({ ...blank });

function edit(slot: SlotRow): void {
    editing.value = slot.id;
    form.defaults({
        label: slot.label,
        starts_at: slot.starts_at.slice(0, 5),
        ends_at: slot.ends_at.slice(0, 5),
        sort_order: slot.sort_order,
        is_active: slot.is_active,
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
        form.put(`/admin/time-slots/${editing.value}`, options);
    } else {
        form.post('/admin/time-slots', options);
    }
}
</script>

<template>
    <MarketplaceLayout :title="$t('Time slots')">
        <h1 class="hs-h1">{{ $t('Time slots') }}</h1>
        <p class="hs-muted mt-1 text-sm">
            {{
                $t(
                    'Bookable time windows. A slot is deactivated, never deleted, because past and current orders keep pointing at it. Deactivating hides it from new bookings only.',
                )
            }}
        </p>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="hs-card">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>{{ $t('Slot') }}</th>
                                <th>{{ $t('Order') }}</th>
                                <th>{{ $t('Bookings') }}</th>
                                <th>{{ $t('Status') }}</th>
                                <th>
                                    <span class="sr-only">{{
                                        $t('Actions')
                                    }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="slot in timeSlots" :key="slot.id">
                                <td>
                                    {{ slot.label }}
                                    <span class="hs-muted block text-xs"
                                        >{{ slot.starts_at.slice(0, 5) }} –
                                        {{ slot.ends_at.slice(0, 5) }}</span
                                    >
                                </td>
                                <td>{{ slot.sort_order }}</td>
                                <td>{{ slot.orders_count }}</td>
                                <td>
                                    <StatusBadge
                                        :status="
                                            slot.is_active
                                                ? 'approved'
                                                : 'suspended'
                                        "
                                        :label="
                                            slot.is_active
                                                ? 'Active'
                                                : 'Inactive'
                                        "
                                    />
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="hs-btn"
                                        @click="edit(slot)"
                                    >
                                        {{ $t('Edit') }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="timeSlots.length === 0">
                                <td colspan="5" class="hs-muted">
                                    {{
                                        $t(
                                            'No time slots yet. Create the first one.',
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
                    {{ editing !== null ? 'Edit time slot' : 'New time slot' }}
                </h2>

                <Field
                    :label="$t('Label')"
                    for-id="t-label"
                    :error="form.errors.label"
                    hint="Shown to customers, e.g. Morning."
                >
                    <input
                        id="t-label"
                        v-model="form.label"
                        class="hs-input"
                        maxlength="60"
                    />
                </Field>

                <div class="grid grid-cols-2 gap-3">
                    <Field
                        :label="$t('Starts')"
                        for-id="t-start"
                        :error="form.errors.starts_at"
                    >
                        <input
                            id="t-start"
                            v-model="form.starts_at"
                            type="time"
                            class="hs-input"
                        />
                    </Field>
                    <Field
                        :label="$t('Ends')"
                        for-id="t-end"
                        :error="form.errors.ends_at"
                        hint="Must be after the start."
                    >
                        <input
                            id="t-end"
                            v-model="form.ends_at"
                            type="time"
                            class="hs-input"
                        />
                    </Field>
                </div>

                <Field
                    :label="$t('Sort order')"
                    for-id="t-sort"
                    :error="form.errors.sort_order"
                    hint="Lower numbers appear first."
                >
                    <input
                        id="t-sort"
                        v-model.number="form.sort_order"
                        type="number"
                        class="hs-input"
                    />
                </Field>

                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.is_active" type="checkbox" />
                    {{ $t('Active (customers can book it)') }}
                </label>

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="form.processing"
                    >
                        {{
                            editing !== null
                                ? 'Save changes'
                                : 'Create time slot'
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
