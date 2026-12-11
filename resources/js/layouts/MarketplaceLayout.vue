<script setup lang="ts">
import '../../css/marketplace.css';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { SharedProps } from '@/types/marketplace';

withDefaults(defineProps<{ title?: string }>(), { title: 'Home services' });

interface NavItem {
    label: string;
    href: string;
    exact?: boolean;
}

const page = usePage();
const shared = computed(() => page.props as unknown as SharedProps);
const user = computed(() => shared.value.auth?.user ?? null);
const role = computed(() => user.value?.role ?? null);
const path = computed(() => page.url.split('?')[0]);

const nav = computed<NavItem[]>(() => {
    switch (role.value) {
        case 'admin':
            return [
                { label: 'Dashboard', href: '/admin', exact: true },
                { label: 'Orders', href: '/admin/orders' },
                { label: 'Providers', href: '/admin/providers' },
                { label: 'Catalogue', href: '/admin/catalogue' },
                { label: 'Time slots', href: '/admin/time-slots' },
                { label: 'Coupons', href: '/admin/coupons' },
            ];
        case 'provider':
            return [
                { label: 'Dashboard', href: '/provider', exact: true },
                { label: 'My profile', href: '/provider/profile' },
            ];
        case 'customer':
            return [
                { label: 'Dashboard', href: '/customer', exact: true },
                { label: 'Services', href: '/services' },
                { label: 'Book', href: '/book' },
                { label: 'My orders', href: '/customer/orders' },
                { label: 'Addresses', href: '/customer/addresses' },
            ];
        default:
            return [
                { label: 'Services', href: '/services' },
                { label: 'Become a provider', href: '/become-a-provider' },
            ];
    }
});

function isActive(item: NavItem): boolean {
    return item.exact
        ? path.value === item.href
        : path.value === item.href || path.value.startsWith(item.href + '/');
}

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <Head :title="title" />

    <div class="hs-root">
        <div class="hs-stripe" aria-hidden="true" />

        <header class="hs-header">
            <div
                class="hs-container flex flex-wrap items-center gap-x-6 gap-y-2 py-3"
            >
                <Link href="/" class="hs-brand text-lg">Home Service</Link>

                <nav
                    class="hs-nav order-last w-full sm:order-none sm:w-auto sm:flex-1"
                    aria-label="Main"
                >
                    <Link
                        v-for="item in nav"
                        :key="item.href"
                        :href="item.href"
                        :aria-current="isActive(item) ? 'page' : undefined"
                    >
                        {{ item.label }}
                    </Link>
                </nav>

                <div class="ml-auto flex items-center gap-2 text-sm">
                    <template v-if="user">
                        <span class="hs-muted hidden sm:inline">{{
                            user.name
                        }}</span>
                        <Link href="/settings/profile" class="hs-btn"
                            >Settings</Link
                        >
                        <button type="button" class="hs-btn" @click="logout">
                            Log out
                        </button>
                    </template>
                    <template v-else>
                        <Link href="/login" class="hs-btn">Log in</Link>
                        <Link href="/register" class="hs-btn hs-btn-primary"
                            >Register</Link
                        >
                    </template>
                </div>
            </div>
        </header>

        <main class="hs-container w-full flex-1 py-6">
            <div
                v-if="shared.flash?.success"
                class="hs-alert mb-4"
                data-tone="success"
                role="status"
            >
                {{ shared.flash.success }}
            </div>
            <div
                v-if="shared.flash?.error"
                class="hs-alert mb-4"
                data-tone="danger"
                role="alert"
            >
                {{ shared.flash.error }}
            </div>
            <div
                v-if="user && !user.role"
                class="hs-alert mb-4"
                data-tone="warn"
                role="alert"
            >
                This account has no role yet. Run
                <code>php artisan migrate</code> and make sure the User model
                uses the HasMarketplaceRole trait.
            </div>

            <slot />
        </main>

        <footer class="hs-container hs-muted py-6 text-sm">
            Home Service Marketplace · starter build
        </footer>
    </div>
</template>
