<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/marketplace/Field.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post('/become-a-provider', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <MarketplaceLayout title="Become a provider">
        <div class="mx-auto max-w-lg">
            <h1 class="hs-h1">Apply as a provider</h1>
            <p class="hs-muted mt-2">
                Create your account, then add your services, areas and ID. You
                can receive jobs once an admin verifies you.
            </p>

            <form class="hs-card mt-5 grid gap-3 p-5" @submit.prevent="submit">
                <Field
                    label="Full name"
                    for-id="name"
                    :error="form.errors.name"
                >
                    <input
                        id="name"
                        v-model="form.name"
                        class="hs-input"
                        autocomplete="name"
                        required
                    />
                </Field>
                <Field label="Email" for-id="email" :error="form.errors.email">
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        class="hs-input"
                        autocomplete="email"
                        required
                    />
                </Field>
                <Field
                    label="Mobile number"
                    for-id="phone"
                    :error="form.errors.phone"
                >
                    <input
                        id="phone"
                        v-model="form.phone"
                        class="hs-input"
                        inputmode="tel"
                        autocomplete="tel"
                        required
                    />
                </Field>
                <Field
                    label="Password"
                    for-id="password"
                    :error="form.errors.password"
                >
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        class="hs-input"
                        autocomplete="new-password"
                        required
                    />
                </Field>
                <Field label="Confirm password" for-id="password_confirmation">
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        class="hs-input"
                        autocomplete="new-password"
                        required
                    />
                </Field>
                <button
                    type="submit"
                    class="hs-btn hs-btn-primary"
                    :disabled="form.processing"
                >
                    Create provider account
                </button>
                <p class="hs-muted text-sm">
                    Looking to book a service instead?
                    <Link href="/register" class="hs-link"
                        >Register as a customer</Link
                    >.
                </p>
            </form>
        </div>
    </MarketplaceLayout>
</template>
