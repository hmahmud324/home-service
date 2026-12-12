<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { KeyRound, ShieldCheck } from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Recovery code',
            description:
                'Enter one of your emergency recovery codes to access your KariGor account.',
            buttonText: 'log in using an authentication code',
        };
    }

    return {
        title: 'Two-factor authentication',
        description:
            'Enter the 6-digit code from your authenticator app to finish signing in.',
        buttonText: 'log in using a recovery code',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head :title="$t('Two-factor authentication — KariGor')" />

    <div class="space-y-5">
        <div
            class="flex items-center gap-3 rounded-lg border border-[var(--hs-line)] bg-[var(--hs-green-soft)]/50 p-3.5 text-sm"
        >
            <span class="hs-icon-badge">
                <KeyRound
                    v-if="showRecoveryInput"
                    class="h-4 w-4"
                    aria-hidden="true"
                />
                <ShieldCheck v-else class="h-4 w-4" aria-hidden="true" />
            </span>
            <p class="hs-muted leading-snug">
                {{
                    showRecoveryInput
                        ? 'Each emergency recovery code can only be used once.'
                        : 'Open your authenticator app and type the current 6-digit verification code.'
                }}
            </p>
        </div>

        <template v-if="!showRecoveryInput">
            <Form
                v-bind="store.form()"
                class="space-y-5"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div
                    class="flex flex-col items-center justify-center space-y-3 text-center"
                >
                    <Label for="otp" class="sr-only">{{
                        $t('Authentication code')
                    }}</Label>
                    <div class="flex w-full items-center justify-center">
                        <InputOTP
                            id="otp"
                            v-model="code"
                            :maxlength="6"
                            :disabled="processing"
                            autofocus
                        >
                            <InputOTPGroup>
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                    </div>
                    <InputError :message="errors.code" />
                </div>
                <Button
                    type="submit"
                    class="h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    {{ $t('Continue') }}
                </Button>
                <div
                    class="border-t border-[var(--hs-line)] pt-4 text-center text-sm text-muted-foreground"
                >
                    <span>{{ $t('Or you can') }} </span>
                    <button
                        type="button"
                        class="font-semibold text-[var(--hs-green)] underline underline-offset-4 hover:opacity-85"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                class="space-y-5"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <div class="grid gap-1.5">
                    <Label for="recovery_code">{{ $t('Recovery code') }}</Label>
                    <Input
                        id="recovery_code"
                        name="recovery_code"
                        type="text"
                        :placeholder="$t('e.g. abcde-12345')"
                        class="h-10"
                        v-focus
                        required
                    />
                    <InputError :message="errors.recovery_code" />
                </div>
                <Button
                    type="submit"
                    class="h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    {{ $t('Continue') }}
                </Button>

                <div
                    class="border-t border-[var(--hs-line)] pt-4 text-center text-sm text-muted-foreground"
                >
                    <span>{{ $t('Or you can') }} </span>
                    <button
                        type="button"
                        class="font-semibold text-[var(--hs-green)] underline underline-offset-4 hover:opacity-85"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
</template>
