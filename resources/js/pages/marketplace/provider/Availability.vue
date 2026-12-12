<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { getActiveLocale } from '@/lib/i18n';

interface BlockRow {
    id: number;
    date: string;
    time_slot: string | null;
    whole_day: boolean;
    reason: string | null;
}

const props = defineProps<{
    blocks: BlockRow[];
    timeSlots: { id: number; label: string }[];
    minDate: string;
    maxDate: string;
}>();

const form = useForm({
    unavailable_on: props.minDate,
    time_slot_id: '' as number | '',
    reason: '',
});

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    // Parse as UTC so the displayed day never shifts with the visitor's timezone.
    return new Date(Date.UTC(year, month - 1, day)).toLocaleDateString(
        getActiveLocale() === 'bn' ? 'bn-BD' : 'en-GB',
        {
            weekday: 'short',
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            timeZone: 'UTC',
        },
    );
}

function submit(): void {
    form.post('/provider/availability', {
        preserveScroll: true,
        onSuccess: () => form.reset('reason'),
    });
}

function remove(block: BlockRow): void {
    const period = block.whole_day
        ? 'the whole day'
        : (block.time_slot ?? 'that slot');

    if (
        !window.confirm(
            `Remove the block for ${formatDate(block.date)} (${period})? Customers can book you again in that period.`,
        )
    ) {
        return;
    }

    router.delete(`/provider/availability/${block.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <MarketplaceLayout :title="$t('Availability')">
        <h1 class="hs-h1">{{ $t('Availability') }}</h1>
        <p class="hs-muted mt-1 text-sm">
            {{
                $t(
                    'Block dates or single time slots when you cannot take work. Blocks only affect',
                )
            }}
            <strong>{{ $t('new') }}</strong>
            {{
                $t(
                    'jobs: orders already assigned to you stay yours and can still be completed.',
                )
            }}
        </p>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <section class="hs-card">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>{{ $t('Date') }}</th>
                                <th>{{ $t('Period') }}</th>
                                <th>{{ $t('Reason') }}</th>
                                <th>
                                    <span class="sr-only">{{
                                        $t('Actions')
                                    }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="block in blocks" :key="block.id">
                                <td>{{ formatDate(block.date) }}</td>
                                <td>
                                    {{
                                        block.whole_day
                                            ? 'Whole day'
                                            : block.time_slot
                                    }}
                                </td>
                                <td>{{ block.reason ?? '—' }}</td>
                                <td>
                                    <button
                                        type="button"
                                        class="hs-btn"
                                        :aria-label="`Remove block for ${formatDate(block.date)}`"
                                        @click="remove(block)"
                                    >
                                        {{ $t('Remove') }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="blocks.length === 0">
                                <td colspan="4" class="hs-muted">
                                    {{
                                        $t(
                                            'No blocks. You are available for every bookable date and slot.',
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <form class="hs-card grid h-fit gap-3 p-5" @submit.prevent="submit">
                <h2 class="hs-h2">{{ $t('Block a period') }}</h2>

                <ErrorSummary />

                <Field
                    :label="$t('Date')"
                    for-id="av-date"
                    :error="form.errors.unavailable_on"
                    :hint="`Between ${minDate} and ${maxDate} (the booking window).`"
                >
                    <input
                        id="av-date"
                        v-model="form.unavailable_on"
                        type="date"
                        class="hs-input"
                        :min="minDate"
                        :max="maxDate"
                        required
                    />
                </Field>

                <Field
                    :label="$t('Time slot')"
                    for-id="av-slot"
                    :error="form.errors.time_slot_id"
                    hint="Leave empty to block the whole day."
                >
                    <select
                        id="av-slot"
                        v-model="form.time_slot_id"
                        class="hs-input"
                    >
                        <option value="">{{ $t('Whole day') }}</option>
                        <option
                            v-for="slot in timeSlots"
                            :key="slot.id"
                            :value="slot.id"
                        >
                            {{ slot.label }}
                        </option>
                    </select>
                </Field>

                <Field
                    :label="$t('Reason (optional)')"
                    for-id="av-reason"
                    :error="form.errors.reason"
                    hint="A note for yourself. Customers never see it."
                >
                    <input
                        id="av-reason"
                        v-model="form.reason"
                        class="hs-input"
                        maxlength="120"
                        :placeholder="$t('e.g. Family event')"
                    />
                </Field>

                <button
                    type="submit"
                    class="hs-btn hs-btn-primary"
                    :disabled="form.processing"
                >
                    {{ $t('Block period') }}
                </button>
            </form>
        </div>
    </MarketplaceLayout>
</template>
