<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';
import { translate } from '@/lib/i18n';

const props = defineProps<{
    passwordRules: string;
    googleAuthAvailable: boolean;
}>();

const googleAuthNotice = ref('');

function continueWithGoogle(): void {
    if (props.googleAuthAvailable) {
        window.location.assign('/auth/google');
        return;
    }

    googleAuthNotice.value = translate(
        'Google sign-in setup is not complete yet.',
    );
}

defineOptions({
    layout: {
        title: 'Create your KariGor account',
        description:
            'Sign up as a customer to save addresses, apply coupons, and track home service bookings',
    },
});
</script>

<template>
    <Head :title="$t('Register — KariGor')" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-4">
            <div class="grid gap-1.5">
                <Label for="name">{{ $t('Full name') }}</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    :placeholder="$t('e.g. Ayesha Rahman')"
                    class="h-10"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-1.5">
                <Label for="email">{{ $t('Email address') }}</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    placeholder="you@example.com"
                    class="h-10"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-1.5">
                <Label for="phone">{{ $t('Phone number') }}</Label>
                <Input
                    id="phone"
                    type="tel"
                    required
                    :tabindex="3"
                    autocomplete="tel"
                    name="phone"
                    :placeholder="$t('e.g. +880 1712345678')"
                    class="h-10"
                />
                <InputError :message="errors.phone" />
            </div>

            <div class="grid gap-1.5">
                <Label for="password">{{ $t('Password') }}</Label>
                <PasswordInput
                    id="password"
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password"
                    :placeholder="$t('Create a strong password')"
                    :passwordrules="passwordRules"
                    class="h-10"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-1.5">
                <Label for="password_confirmation">{{
                    $t('Confirm password')
                }}</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="5"
                    autocomplete="new-password"
                    name="password_confirmation"
                    :placeholder="$t('Re-enter your password')"
                    :passwordrules="passwordRules"
                    class="h-10"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-1 h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
                :tabindex="6"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                {{ $t('Create account') }}
            </Button>
        </div>

        <div class="grid gap-3">
            <div
                class="flex items-center gap-3 text-xs text-muted-foreground"
                aria-hidden="true"
            >
                <span class="h-px flex-1 bg-[var(--hs-line)]" />
                {{ $t('or') }}
                <span class="h-px flex-1 bg-[var(--hs-line)]" />
            </div>
            <button
                type="button"
                @click="continueWithGoogle"
                tabindex="7"
                class="hs-btn flex h-10 items-center justify-center gap-2 border border-[var(--hs-line)] bg-[var(--hs-surface)] font-semibold"
            >
                <span
                    class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-[var(--hs-line)] text-xs font-bold"
                    aria-hidden="true"
                    >G</span
                >
                {{ $t('Continue with Google') }}
            </button>
            <p v-if="googleAuthNotice" class="hs-alert text-sm" role="status">
                {{ googleAuthNotice }}
            </p>
        </div>

        <div
            class="border-t border-[var(--hs-line)] pt-4 text-center text-sm text-muted-foreground"
        >
            <p>
                {{ $t('Already have a KariGor account?') }}
                <TextLink
                    :href="login()"
                    :tabindex="8"
                    class="font-semibold text-[var(--hs-green)]"
                    >{{ $t('Log in') }}</TextLink
                >
            </p>
            <p class="mt-1.5 text-xs">
                {{ $t('Want to offer home services instead?') }}
                <Link href="/become-a-provider" class="hs-link">{{
                    $t('Apply as a provider')
                }}</Link>
            </p>
        </div>
    </Form>
</template>
