<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Forgot your password?',
        description:
            'Enter the email linked to your KariGor account and we will email a reset link',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head :title="$t('Forgot password — KariGor')" />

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

    <div class="space-y-5">
        <Form
            v-bind="email.form()"
            v-slot="{ errors, processing }"
            class="grid gap-4"
        >
            <div class="grid gap-1.5">
                <Label for="email">{{ $t('Email address') }}</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    autocomplete="email"
                    v-focus
                    placeholder="you@example.com"
                    class="h-10"
                />
                <InputError :message="errors.email" />
            </div>

            <Button
                class="h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
                :disabled="processing"
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                {{ $t('Email password reset link') }}
            </Button>
        </Form>

        <div
            class="border-t border-[var(--hs-line)] pt-4 text-center text-sm text-muted-foreground"
        >
            <TextLink
                :href="login()"
                class="inline-flex items-center gap-1.5 font-semibold text-[var(--hs-green)]"
            >
                <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                <span>{{ $t('Return to log in') }}</span>
            </TextLink>
        </div>
    </div>
</template>
