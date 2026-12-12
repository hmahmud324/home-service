<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { LockKeyhole } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';
/* @chisel-passkeys */
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
/* @end-chisel-passkeys */

defineOptions({
    layout: {
        title: 'Confirm your password',
        description:
            'This is a protected security setting. Confirm your password to continue.',
    },
});
</script>

<template>
    <Head :title="$t('Confirm password — KariGor')" />

    <div
        class="mb-5 flex items-center gap-3 rounded-lg border border-[var(--hs-line)] bg-[var(--hs-green-soft)]/50 p-3.5 text-sm"
    >
        <span class="hs-icon-badge">
            <LockKeyhole class="h-4 w-4" aria-hidden="true" />
        </span>
        <p class="hs-muted leading-snug">
            {{
                $t(
                    'We ask for confirmation before changing passkeys, two-factor authentication, or account security.',
                )
            }}
        </p>
    </div>

    <!-- @chisel-passkeys -->
    <PasskeyVerify
        :routes="{
            options: confirmOptions(),
            submit: confirmStore(),
        }"
        :label="$t('Confirm with passkey')"
        loading-label="Confirming..."
        separator="Or confirm with password"
    />
    <!-- @end-chisel-passkeys -->

    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-4">
            <div class="grid gap-1.5">
                <Label htmlFor="password">{{ $t('Password') }}</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="h-10"
                    required
                    autocomplete="current-password"
                    :placeholder="$t('Enter your current password')"
                    autofocus
                />

                <InputError :message="errors.password" />
            </div>

            <Button
                class="h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
                :disabled="processing"
                data-test="confirm-password-button"
            >
                <Spinner v-if="processing" />
                {{ $t('Confirm password') }}
            </Button>
        </div>
    </Form>
</template>
