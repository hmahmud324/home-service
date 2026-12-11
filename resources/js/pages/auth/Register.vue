<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Create your KariGori account',
        description:
            'Sign up as a customer to save addresses, apply coupons, and track home service bookings',
    },
});
</script>

<template>
    <Head title="Register — KariGori" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-4">
            <div class="grid gap-1.5">
                <Label for="name">Full name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    placeholder="e.g. Ayesha Rahman"
                    class="h-10"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-1.5">
                <Label for="email">Email address</Label>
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
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
                    :tabindex="3"
                    autocomplete="new-password"
                    name="password"
                    placeholder="Create a strong password"
                    :passwordrules="passwordRules"
                    class="h-10"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-1.5">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password_confirmation"
                    placeholder="Re-enter your password"
                    :passwordrules="passwordRules"
                    class="h-10"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-1 h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
                :tabindex="5"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Create account
            </Button>
        </div>

        <div
            class="border-t border-[var(--hs-line)] pt-4 text-center text-sm text-muted-foreground"
        >
            <p>
                Already have a KariGori account?
                <TextLink
                    :href="login()"
                    :tabindex="6"
                    class="font-semibold text-[var(--hs-green)]"
                    >Log in</TextLink
                >
            </p>
            <p class="mt-1.5 text-xs">
                Want to offer home services instead?
                <Link href="/become-a-provider" class="hs-link"
                    >Apply as a provider</Link
                >
            </p>
        </div>
    </Form>
</template>
