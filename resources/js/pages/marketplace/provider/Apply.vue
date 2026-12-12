<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { BadgeCheck, CheckCircle2, ShieldCheck } from '@lucide/vue';
import Field from '@/components/marketplace/Field.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
});

const steps = [
    'Create your KariGor provider account with a valid phone number',
    'Select the services you offer, your Dhaka coverage areas, and submit your NID',
    'Start accepting assigned jobs once an admin approves your verification',
];

function submit(): void {
    form.post('/become-a-provider', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <MarketplaceLayout :title="$t('Apply as a provider — KariGor')">
        <div
            class="hs-card mx-auto grid w-full max-w-4xl overflow-hidden lg:grid-cols-[1fr_1.1fr]"
        >
            <aside
                class="hs-hero hidden flex-col justify-between border-r border-[var(--hs-line)] p-8 lg:flex"
            >
                <div>
                    <span class="hs-pill">
                        <BadgeCheck class="h-3.5 w-3.5" aria-hidden="true" />
                        KariGor Partner Network
                    </span>
                    <h2 class="hs-h1 mt-4 text-2xl leading-snug">
                        {{
                            $t(
                                'Grow your service work with verified local bookings.',
                            )
                        }}
                    </h2>
                    <p class="hs-muted mt-2 text-sm leading-relaxed">
                        {{
                            $t(
                                'Join KariGor as an AC technician, cleaner, plumber, or electrician and receive scheduled jobs in the areas you cover.',
                            )
                        }}
                    </p>

                    <div
                        class="hs-media-frame mt-5 aspect-[16/10] w-full rounded-xl border border-[var(--hs-line)]"
                    >
                        <img
                            src="/images/marketplace/hero-home-service.jpg"
                            :alt="
                                $t(
                                    'Verified KariGor service provider in a bottle-green uniform holding a tool bag',
                                )
                            "
                            class="h-full w-full object-cover object-top"
                        />
                    </div>
                </div>

                <div class="mt-6 space-y-2.5">
                    <div
                        v-for="item in steps"
                        :key="item"
                        class="flex items-start gap-2 text-sm"
                    >
                        <CheckCircle2
                            class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
                            aria-hidden="true"
                        />
                        <span>{{ item }}</span>
                    </div>
                    <p class="hs-muted flex items-center gap-1.5 pt-2 text-xs">
                        <ShieldCheck class="h-3.5 w-3.5" aria-hidden="true" />
                        {{
                            $t(
                                'Your NID is stored encrypted; only the last 4 digits are displayed.',
                            )
                        }}
                    </p>
                </div>
            </aside>

            <section class="bg-[var(--hs-surface)] p-6 sm:p-8">
                <span class="hs-pill lg:hidden">
                    <BadgeCheck class="h-3.5 w-3.5" aria-hidden="true" />
                    KariGor Partner Network
                </span>
                <h1 class="hs-h1 mt-3 text-2xl lg:mt-0">
                    {{ $t('Apply as a provider') }}
                </h1>
                <p class="hs-muted mt-1.5 text-sm">
                    {{
                        $t(
                            'Create your account, then complete your services, areas, and NID details for verification.',
                        )
                    }}
                </p>

                <form class="mt-5 grid gap-3.5" @submit.prevent="submit">
                    <Field
                        :label="$t('Full name')"
                        for-id="name"
                        :error="form.errors.name"
                    >
                        <input
                            id="name"
                            v-model="form.name"
                            class="hs-input"
                            autocomplete="name"
                            :placeholder="$t('e.g. Rahim Uddin')"
                            required
                        />
                    </Field>
                    <Field
                        :label="$t('Email address')"
                        for-id="email"
                        :error="form.errors.email"
                    >
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            class="hs-input"
                            autocomplete="email"
                            placeholder="you@example.com"
                            required
                        />
                    </Field>
                    <Field
                        :label="$t('Mobile number')"
                        for-id="phone"
                        :error="form.errors.phone"
                    >
                        <input
                            id="phone"
                            v-model="form.phone"
                            class="hs-input"
                            inputmode="tel"
                            autocomplete="tel"
                            placeholder="017XXXXXXXX"
                            required
                        />
                    </Field>
                    <Field
                        :label="$t('Password')"
                        for-id="password"
                        :error="form.errors.password"
                    >
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            class="hs-input"
                            autocomplete="new-password"
                            :placeholder="$t('Create a strong password')"
                            required
                        />
                    </Field>
                    <Field
                        :label="$t('Confirm password')"
                        for-id="password_confirmation"
                    >
                        <input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                            class="hs-input"
                            autocomplete="new-password"
                            :placeholder="$t('Re-enter your password')"
                            required
                        />
                    </Field>
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary mt-1 w-full"
                        :disabled="form.processing"
                    >
                        {{ $t('Create provider account') }}
                    </button>

                    <div
                        class="hs-muted border-t border-[var(--hs-line)] pt-4 text-center text-sm"
                    >
                        <p>
                            {{ $t('Already have an account?') }}
                            <Link href="/login" class="hs-link">{{
                                $t('Log in')
                            }}</Link>
                        </p>
                        <p class="mt-1.5 text-xs">
                            {{ $t('Looking to book a home service instead?') }}
                            <Link href="/register" class="hs-link">{{
                                $t('Register as a customer')
                            }}</Link>
                        </p>
                    </div>
                </form>
            </section>
        </div>
    </MarketplaceLayout>
</template>
