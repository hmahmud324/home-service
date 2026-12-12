<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';

const props = defineProps<{
    profile: {
        status: string;
        notes: string | null;
        bio: string | null;
        experience_years: number | null;
        nid_last4: string | null;
        nid_locked: boolean;
        service_ids: number[];
        area_ids: number[];
    };
    categories: {
        id: number;
        name: string;
        services: { id: number; name: string }[];
    }[];
    areas: { id: number; name: string }[];
}>();

const form = useForm({
    bio: props.profile.bio ?? '',
    experience_years: props.profile.experience_years as number | null,
    nid: '',
    service_ids: [...props.profile.service_ids],
    area_ids: [...props.profile.area_ids],
});

const fieldErrors = computed(
    () => form.errors as Record<string, string | undefined>,
);

function submit(): void {
    form.put('/provider/profile', {
        preserveScroll: true,
        onSuccess: () => form.reset('nid'),
    });
}
</script>

<template>
    <MarketplaceLayout :title="$t('My profile')">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="hs-h1">{{ $t('My profile') }}</h1>
            <StatusBadge :status="profile.status" />
        </div>
        <p v-if="profile.notes" class="hs-alert mt-3" data-tone="warn">
            {{ $t('Admin note:') }} {{ profile.notes }}
        </p>

        <form class="mt-4 grid gap-6 lg:grid-cols-2" @submit.prevent="submit">
            <ErrorSummary class="lg:col-span-2" />

            <section class="hs-card grid h-fit gap-3 p-5">
                <h2 class="hs-h2">{{ $t('About you') }}</h2>
                <Field
                    :label="$t('Short bio')"
                    for-id="bio"
                    :error="form.errors.bio"
                >
                    <textarea
                        id="bio"
                        v-model="form.bio"
                        class="hs-input"
                        rows="3"
                        maxlength="1000"
                    />
                </Field>
                <Field
                    :label="$t('Years of experience')"
                    for-id="exp"
                    :error="form.errors.experience_years"
                >
                    <input
                        id="exp"
                        v-model.number="form.experience_years"
                        type="number"
                        min="0"
                        max="60"
                        class="hs-input"
                    />
                </Field>
                <Field
                    :label="$t('National ID (NID) number')"
                    for-id="nid"
                    :error="form.errors.nid"
                    :hint="
                        profile.nid_last4
                            ? `On file, ending in ${profile.nid_last4}. ${profile.nid_locked ? 'It cannot be changed after approval.' : 'Enter a new number only to replace it.'}`
                            : '10, 13 or 17 digits. It is stored encrypted and only admins can verify it.'
                    "
                >
                    <input
                        id="nid"
                        v-model="form.nid"
                        class="hs-input"
                        inputmode="numeric"
                        autocomplete="off"
                        :disabled="profile.nid_locked"
                    />
                </Field>
            </section>

            <section class="hs-card grid h-fit gap-4 p-5">
                <fieldset>
                    <legend class="hs-h2">
                        {{ $t('Services you offer') }}
                    </legend>
                    <p v-if="fieldErrors['service_ids']" class="hs-error">
                        {{ fieldErrors['service_ids'] }}
                    </p>
                    <div v-for="c in categories" :key="c.id" class="mt-3">
                        <p class="hs-muted text-sm font-semibold">
                            {{ c.name }}
                        </p>
                        <label
                            v-for="s in c.services"
                            :key="s.id"
                            class="mt-1 flex items-center gap-2 text-sm"
                        >
                            <input
                                v-model="form.service_ids"
                                type="checkbox"
                                :value="s.id"
                            />
                            {{ s.name }}
                        </label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="hs-h2">{{ $t('Areas you cover') }}</legend>
                    <p v-if="fieldErrors['area_ids']" class="hs-error">
                        {{ fieldErrors['area_ids'] }}
                    </p>
                    <label
                        v-for="a in areas"
                        :key="a.id"
                        class="mt-1 flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.area_ids"
                            type="checkbox"
                            :value="a.id"
                        />
                        {{ a.name }}
                    </label>
                </fieldset>
            </section>

            <div class="lg:col-span-2">
                <button
                    type="submit"
                    class="hs-btn hs-btn-primary"
                    :disabled="form.processing"
                >
                    {{ $t('Save profile') }}
                </button>
                <p class="hs-muted mt-2 text-sm">
                    {{
                        $t(
                            'A provider is only offered jobs that match every service in the order, in an area they cover.',
                        )
                    }}
                </p>
            </div>
        </form>
    </MarketplaceLayout>
</template>
