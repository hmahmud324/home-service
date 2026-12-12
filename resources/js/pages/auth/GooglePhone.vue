<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

defineProps<{
    email: string;
}>();

defineOptions({
    layout: {
        title: 'Complete your KariGor account',
        description: 'Add a phone number to finish signing up with Google',
    },
});
</script>

<template>
    <Head :title="$t('Complete Google sign-up — KariGor')" />

    <Form
        action="/register/google/phone"
        method="post"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <p class="text-sm text-muted-foreground">
            {{ $t('Google account:') }} <strong>{{ email }}</strong>
        </p>

        <div class="grid gap-1.5">
            <Label for="phone">{{ $t('Phone number') }}</Label>
            <Input
                id="phone"
                type="tel"
                name="phone"
                required
                v-focus
                autocomplete="tel"
                :placeholder="$t('e.g. +880 1712345678')"
                class="h-10"
            />
            <InputError :message="errors.phone" />
        </div>

        <Button
            type="submit"
            class="h-10 w-full bg-[var(--hs-green)] font-semibold text-[var(--hs-green-ink)] hover:bg-[var(--hs-green)]/90"
            :disabled="processing"
        >
            <Spinner v-if="processing" />
            {{ $t('Complete registration') }}
        </Button>
    </Form>
</template>
