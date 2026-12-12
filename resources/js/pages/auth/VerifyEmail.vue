<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { CheckCircle2, MailCheck } from '@lucide/vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Verify your email address',
        description:
            'Please click the verification link we just emailed to your inbox',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head :title="$t('Email verification — KariGor')" />

    <div class="space-y-5">
        <div
            class="flex items-center gap-3 rounded-lg border border-[var(--hs-line)] bg-[var(--hs-green-soft)]/50 p-3.5 text-sm"
        >
            <span class="hs-icon-badge">
                <MailCheck class="h-4 w-4" aria-hidden="true" />
            </span>
            <p class="hs-muted leading-snug">
                {{
                    $t(
                        'Check your spam or promotions folder if you do not see the verification message within a minute.',
                    )
                }}
            </p>
        </div>

        <div
            v-if="status === 'verification-link-sent'"
            class="hs-alert flex items-start gap-2 text-sm"
            data-tone="success"
            role="status"
        >
            <CheckCircle2
                class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
                aria-hidden="true"
            />
            <span>
                {{
                    $t(
                        'A new verification link has been sent to the email address you provided during registration.',
                    )
                }}
            </span>
        </div>

        <Form
            v-bind="send.form()"
            class="space-y-4 text-center"
            v-slot="{ processing }"
        >
            <Button
                :disabled="processing"
                class="h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
            >
                <Spinner v-if="processing" />
                {{ $t('Resend verification email') }}
            </Button>

            <div class="border-t border-[var(--hs-line)] pt-4">
                <TextLink
                    :href="logout()"
                    as="button"
                    class="mx-auto block text-sm font-medium text-muted-foreground hover:text-foreground"
                >
                    {{ $t('Log out') }}
                </TextLink>
            </div>
        </Form>
    </div>
</template>
