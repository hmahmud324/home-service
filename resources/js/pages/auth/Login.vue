<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CheckCircle2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */
import { store } from '@/routes/login';
import { request } from '@/routes/password';
/* @chisel-passkeys */
import PasskeyVerify from '@/components/PasskeyVerify.vue';
/* @end-chisel-passkeys */

defineOptions({
    layout: {
        title: 'Log in to KariGor',
        description:
            'Sign in with your email and password to book services or manage jobs',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
    googleAuthAvailable: boolean;
}>();
</script>

<template>
    <Head :title="$t('Log in — KariGor')" />

    <div
        v-if="status"
        class="hs-alert mb-5 flex items-start gap-2 text-sm"
        data-tone="success"
        role="status"
    >
        <CheckCircle2
            class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
            aria-hidden="true"
        />
        <span>{{ status }}</span>
    </div>

    <!-- @chisel-passkeys -->
    <PasskeyVerify />
    <!-- @end-chisel-passkeys -->

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-4">
            <div class="grid gap-1.5">
                <Label for="email">{{ $t('Email or phone number') }}</Label>
                <Input
                    id="email"
                    type="text"
                    name="email"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="username"
                    placeholder="you@example.com or +880 1712345678"
                    class="h-10"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <Label for="password">{{ $t('Password') }}</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-xs font-medium text-[var(--hs-green)] no-underline hover:underline"
                        :tabindex="5"
                    >
                        {{ $t('Forgot your password?') }}
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :tabindex="2"
                    autocomplete="current-password"
                    :placeholder="$t('Enter your password')"
                    class="h-10"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center justify-between pt-0.5">
                <Label
                    for="remember"
                    class="flex cursor-pointer items-center gap-2.5 text-sm font-normal"
                >
                    <Checkbox id="remember" name="remember" :tabindex="3" />
                    <span>{{ $t('Keep me signed in') }}</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="mt-1 h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
                :tabindex="4"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                {{ $t('Log in') }}
            </Button>
        </div>

        <div v-if="googleAuthAvailable" class="grid gap-3">
            <div
                class="flex items-center gap-3 text-xs text-muted-foreground"
                aria-hidden="true"
            >
                <span class="h-px flex-1 bg-[var(--hs-line)]" />
                {{ $t('or') }}
                <span class="h-px flex-1 bg-[var(--hs-line)]" />
            </div>
            <a
                href="/auth/google"
                tabindex="6"
                class="hs-btn flex h-10 items-center justify-center gap-2 border border-[var(--hs-line)] bg-[var(--hs-surface)] font-semibold"
            >
                <span
                    class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-[var(--hs-line)] text-xs font-bold"
                    aria-hidden="true"
                    >G</span
                >
                {{ $t('Continue with Google') }}
            </a>
        </div>

        <!-- @chisel-registration -->
        <div
            class="border-t border-[var(--hs-line)] pt-4 text-center text-sm text-muted-foreground"
        >
            <p>
                {{ $t('New to KariGor?') }}
                <TextLink
                    :href="register()"
                    :tabindex="7"
                    class="font-semibold text-[var(--hs-green)]"
                    >{{ $t('Create an account') }}</TextLink
                >
            </p>
            <p class="mt-1.5 text-xs">
                {{ $t('Are you a technician or service pro?') }}
                <Link href="/become-a-provider" class="hs-link">{{
                    $t('Apply as a provider')
                }}</Link>
            </p>
        </div>
        <!-- @end-chisel-registration -->
    </Form>
</template>
