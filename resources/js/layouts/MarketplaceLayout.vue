<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    LogOut,
    MapPin,
    Phone,
    Search,
    Settings,
    ShieldCheck,
    X,
} from '@lucide/vue';
import { AnimatePresence, MotionConfig, motion } from 'motion-v';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { useSelectedArea } from '@/composables/useSelectedArea';
import {
    alertAnimate,
    alertExit,
    alertInitial,
    navPillTransition,
    subtleFadeAnimate,
    subtleFadeExit,
    subtleFadeInitial,
    subtleLiftAnimate,
    subtleLiftInitial,
    subtlePress,
    subtleTransition,
} from '@/lib/motion';
import type { SharedProps } from '@/types/marketplace';

const props = withDefaults(
    defineProps<{ title?: string; fullBleed?: boolean }>(),
    {
        title: 'KariGor',
        fullBleed: false,
    },
);

interface NavItem {
    label: string;
    href: string;
    exact?: boolean;
    badge?: number;
}

const page = usePage();
const shared = computed(() => page.props as unknown as SharedProps);
const user = computed(() => shared.value.auth?.user ?? null);
const role = computed(() => user.value?.role ?? null);
const unread = computed(() => shared.value.inbox?.unread ?? 0);
const path = computed(() => page.url.split('?')[0]);
const isHome = computed(() => path.value === '/');

const { areas, currentArea, selectArea } = useSelectedArea();
const areaModalOpen = ref(false);
const headerSearch = ref('');
const scrolledPastHero = ref(false);
const readingProgress = ref(0);
let scrollFrame: number | null = null;

function handleScroll(): void {
    if (scrollFrame !== null) {
        return;
    }

    scrollFrame = window.requestAnimationFrame(() => {
        scrollFrame = null;
        scrolledPastHero.value = window.scrollY > 260;

        const scrollableHeight =
            document.documentElement.scrollHeight - window.innerHeight;
        readingProgress.value =
            scrollableHeight > 0
                ? Math.min(
                      100,
                      Math.max(0, (window.scrollY / scrollableHeight) * 100),
                  )
                : 0;
    });
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && areaModalOpen.value) {
        areaModalOpen.value = false;
    }
}

onMounted(() => {
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('resize', handleScroll, { passive: true });
    window.addEventListener('keydown', handleKeydown);
    handleScroll();
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('resize', handleScroll);
    window.removeEventListener('keydown', handleKeydown);

    if (scrollFrame !== null) {
        window.cancelAnimationFrame(scrollFrame);
    }
});

const showHeaderUtility = computed(() => {
    if (role.value === 'admin' || role.value === 'provider') {
        return false;
    }

    return !isHome.value || scrolledPastHero.value;
});

function submitHeaderSearch(): void {
    const query = headerSearch.value.trim();
    router.get('/services', query ? { q: query } : {});
}

const nav = computed<NavItem[]>(() => {
    switch (role.value) {
        case 'admin':
            return [
                { label: 'Dashboard', href: '/admin', exact: true },
                { label: 'Orders', href: '/admin/orders' },
                { label: 'Disputes', href: '/admin/disputes' },
                { label: 'Users', href: '/admin/users' },
                { label: 'Activity log', href: '/admin/activity-log' },
                { label: 'Providers', href: '/admin/providers' },
                { label: 'Catalogue', href: '/admin/catalogue' },
                { label: 'Time slots', href: '/admin/time-slots' },
                { label: 'Coupons', href: '/admin/coupons' },
                {
                    label: 'Notifications',
                    href: '/notifications',
                    badge: unread.value,
                },
            ];
        case 'provider':
            return [
                { label: 'Dashboard', href: '/provider', exact: true },
                { label: 'My profile', href: '/provider/profile' },
                { label: 'Availability', href: '/provider/availability' },
                {
                    label: 'Notifications',
                    href: '/notifications',
                    badge: unread.value,
                },
            ];
        case 'customer':
            return [
                { label: 'Dashboard', href: '/customer', exact: true },
                { label: 'All services', href: '/services' },
                { label: 'Book', href: '/book' },
                { label: 'My orders', href: '/customer/orders' },
                { label: 'Addresses', href: '/customer/addresses' },
                {
                    label: 'Notifications',
                    href: '/notifications',
                    badge: unread.value,
                },
            ];
        default:
            return [
                { label: 'All services', href: '/services' },
                { label: 'Become a provider', href: '/become-a-provider' },
            ];
    }
});

function isActive(item: NavItem): boolean {
    return item.exact
        ? path.value === item.href
        : path.value === item.href || path.value.startsWith(item.href + '/');
}

function chooseArea(name: string): void {
    selectArea(name);
    areaModalOpen.value = false;
}

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <Head :title="props.title" />

    <MotionConfig reduced-motion="user">
        <div class="hs-root">
            <div class="hs-stripe" aria-hidden="true" />

            <header class="hs-header sticky top-0 z-30 backdrop-blur-sm">
                <div
                    class="pointer-events-none absolute inset-x-0 top-0 z-10 h-[3px] bg-[var(--hs-green-soft)]"
                    role="progressbar"
                    :aria-label="$t('Page reading progress')"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-valuenow="Math.round(readingProgress)"
                >
                    <div
                        class="h-full bg-[var(--hs-green)]"
                        :style="{ width: `${readingProgress}%` }"
                    />
                </div>
                <div
                    class="hs-container flex flex-wrap items-center gap-x-5 gap-y-2 py-2.5"
                >
                    <Link
                        href="/"
                        class="hs-brand flex items-center gap-2.5 text-lg"
                    >
                        <motion.span
                            class="inline-flex shrink-0"
                            :while-hover="{ scale: 1.04 }"
                            :while-press="subtlePress"
                            :transition="navPillTransition"
                        >
                            <AppLogoIcon class="h-8 w-8" />
                        </motion.span>
                        <span class="flex flex-col leading-none">
                            <span>KariGor</span>
                            <span
                                class="hs-muted mt-0.5 text-[11px] font-medium tracking-normal"
                            >
                                {{ $t('Home Services') }}
                            </span>
                        </span>
                    </Link>

                    <AnimatePresence>
                        <motion.div
                            v-if="showHeaderUtility"
                            key="header-utility"
                            class="hidden items-center gap-2 lg:flex"
                            :initial="subtleFadeInitial"
                            :animate="subtleFadeAnimate"
                            :exit="subtleFadeExit"
                            :transition="subtleTransition(0, 0.16)"
                        >
                            <button
                                v-if="currentArea"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--hs-line)] bg-[var(--hs-surface)] px-3 py-1.5 text-xs font-semibold hover:border-[var(--hs-green)]"
                                @click="areaModalOpen = true"
                            >
                                <MapPin
                                    class="h-3.5 w-3.5 text-[var(--hs-green)]"
                                    aria-hidden="true"
                                />
                                <span>{{ currentArea.name }}</span>
                                <ChevronDown
                                    class="hs-muted h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </button>

                            <form
                                class="relative w-64"
                                role="search"
                                @submit.prevent="submitHeaderSearch"
                            >
                                <label for="header-search" class="sr-only">{{
                                    $t('Search services')
                                }}</label>
                                <input
                                    id="header-search"
                                    v-model="headerSearch"
                                    type="search"
                                    :placeholder="
                                        $t('Find service (e.g. AC, plumbing)')
                                    "
                                    class="hs-input min-h-8 py-1 pr-9 pl-3 text-xs"
                                />
                                <button
                                    type="submit"
                                    class="absolute top-1 right-1 flex h-6 w-6 items-center justify-center rounded-md bg-[var(--hs-green)] text-[var(--hs-green-ink)]"
                                    :aria-label="$t('Search services')"
                                >
                                    <Search
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </form>
                        </motion.div>
                    </AnimatePresence>

                    <nav
                        class="hs-nav order-last w-full sm:order-none sm:w-auto sm:flex-1"
                        :aria-label="$t('Main')"
                    >
                        <Link
                            v-for="item in nav"
                            :key="item.href"
                            :href="item.href"
                            :aria-current="isActive(item) ? 'page' : undefined"
                        >
                            {{ $t(item.label) }}
                            <span
                                v-if="item.badge"
                                class="ml-1 inline-flex items-center rounded-full bg-[var(--hs-green)] px-1.5 py-0.5 text-[10px] font-bold text-[var(--hs-green-ink)]"
                            >
                                <span aria-hidden="true">{{ item.badge }}</span>
                                <span class="sr-only">{{
                                    $t('unread notifications')
                                }}</span>
                            </span>
                        </Link>
                    </nav>

                    <div class="ml-auto flex items-center gap-2 text-sm">
                        <LanguageSwitcher />
                        <button
                            v-if="
                                currentArea &&
                                role !== 'admin' &&
                                role !== 'provider'
                            "
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-[var(--hs-line)] px-2.5 py-1.5 text-xs font-semibold hover:border-[var(--hs-green)] lg:hidden"
                            @click="areaModalOpen = true"
                        >
                            <MapPin
                                class="h-3.5 w-3.5 text-[var(--hs-green)]"
                                aria-hidden="true"
                            />
                            <span>{{ currentArea.name }}</span>
                        </button>

                        <template v-if="user">
                            <span class="hs-muted hidden sm:inline">{{
                                user.name
                            }}</span>
                            <Link
                                href="/settings/profile"
                                class="hs-btn inline-flex items-center gap-1.5"
                            >
                                <Settings class="h-4 w-4" aria-hidden="true" />
                                <span class="hidden sm:inline">{{
                                    $t('Settings')
                                }}</span>
                            </Link>
                            <button
                                type="button"
                                class="hs-btn inline-flex items-center gap-1.5"
                                @click="logout"
                            >
                                <LogOut class="h-4 w-4" aria-hidden="true" />
                                <span>{{ $t('Log out') }}</span>
                            </button>
                        </template>
                        <template v-else>
                            <Link href="/login" class="hs-btn">{{
                                $t('Log in')
                            }}</Link>
                            <Link
                                href="/register"
                                class="hs-btn hs-btn-primary"
                                >{{ $t('Register') }}</Link
                            >
                        </template>
                    </div>
                </div>
            </header>

            <main
                :class="
                    props.fullBleed
                        ? 'w-full flex-1'
                        : 'hs-container w-full flex-1 py-6'
                "
            >
                <div
                    v-if="
                        shared.flash?.success ||
                        shared.flash?.error ||
                        (user && !user.role)
                    "
                    :class="props.fullBleed ? 'hs-container pt-4' : ''"
                >
                    <AnimatePresence>
                        <motion.div
                            v-if="shared.flash?.success"
                            key="flash-success"
                            class="hs-alert mb-4"
                            data-tone="success"
                            role="status"
                            :initial="alertInitial"
                            :animate="alertAnimate"
                            :exit="alertExit"
                            :transition="subtleTransition(0, 0.18)"
                        >
                            {{ $t(shared.flash.success) }}
                        </motion.div>
                        <motion.div
                            v-if="shared.flash?.error"
                            key="flash-error"
                            class="hs-alert mb-4"
                            data-tone="danger"
                            role="alert"
                            :initial="alertInitial"
                            :animate="alertAnimate"
                            :exit="alertExit"
                            :transition="subtleTransition(0, 0.18)"
                        >
                            {{ $t(shared.flash.error) }}
                        </motion.div>
                        <motion.div
                            v-if="user && !user.role"
                            key="flash-no-role"
                            class="hs-alert mb-4"
                            data-tone="warn"
                            role="alert"
                            :initial="alertInitial"
                            :animate="alertAnimate"
                            :exit="alertExit"
                            :transition="subtleTransition(0, 0.18)"
                        >
                            {{ $t('This account has no role yet. Run') }}
                            <code>php artisan migrate</code>
                            {{
                                $t(
                                    'and make sure the User model uses the HasMarketplaceRole trait.',
                                )
                            }}
                        </motion.div>
                    </AnimatePresence>
                </div>

                <motion.div
                    :initial="subtleLiftInitial"
                    :animate="subtleLiftAnimate"
                    :transition="subtleTransition(0, 0.2)"
                >
                    <slot />
                </motion.div>
            </main>

            <footer
                class="border-t border-[var(--hs-line)] bg-[var(--hs-surface)]"
            >
                <div class="hs-container py-10">
                    <div
                        class="grid gap-8 sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_1fr_1.1fr]"
                    >
                        <div>
                            <Link
                                href="/"
                                class="hs-brand inline-flex items-center gap-2.5 text-lg"
                            >
                                <AppLogoIcon class="h-8 w-8" />
                                <span>KariGor</span>
                            </Link>
                            <p class="hs-muted mt-3 max-w-xs text-sm">
                                {{
                                    $t(
                                        'Trusted home services across Dhaka with fixed upfront BDT pricing and NID-verified technicians.',
                                    )
                                }}
                            </p>
                            <p
                                class="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold text-[var(--hs-green)]"
                            >
                                <ShieldCheck
                                    class="h-4 w-4"
                                    aria-hidden="true"
                                />
                                {{
                                    $t(
                                        'Every provider verified before receiving jobs',
                                    )
                                }}
                            </p>
                        </div>

                        <div>
                            <p
                                class="text-xs font-bold tracking-wider uppercase"
                            >
                                {{ $t('Service Categories') }}
                            </p>
                            <ul class="hs-muted mt-3 grid gap-2 text-sm">
                                <li>
                                    <Link
                                        href="/services?category=ac-repair"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('AC Repair') }}</Link
                                    >
                                </li>
                                <li>
                                    <Link
                                        href="/services?category=home-cleaning"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('Home Cleaning') }}</Link
                                    >
                                </li>
                                <li>
                                    <Link
                                        href="/services?category=plumbing"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('Plumbing') }}</Link
                                    >
                                </li>
                                <li>
                                    <Link
                                        href="/services?category=electrical"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('Electrical') }}</Link
                                    >
                                </li>
                            </ul>
                        </div>

                        <div>
                            <p
                                class="text-xs font-bold tracking-wider uppercase"
                            >
                                {{ $t('Marketplace') }}
                            </p>
                            <ul class="hs-muted mt-3 grid gap-2 text-sm">
                                <li>
                                    <Link
                                        href="/services"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('All Services') }}</Link
                                    >
                                </li>
                                <li>
                                    <Link
                                        href="/become-a-provider"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('Become a Provider') }}</Link
                                    >
                                </li>
                                <li v-if="!user">
                                    <Link
                                        href="/login"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('Log in') }}</Link
                                    >
                                </li>
                                <li v-if="!user">
                                    <Link
                                        href="/register"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('Create an account') }}</Link
                                    >
                                </li>
                                <li v-if="role === 'customer'">
                                    <Link
                                        href="/customer/orders"
                                        class="hover:text-[var(--hs-green)] hover:underline"
                                        >{{ $t('My Orders') }}</Link
                                    >
                                </li>
                            </ul>
                        </div>

                        <div>
                            <p
                                class="text-xs font-bold tracking-wider uppercase"
                            >
                                {{ $t('Dhaka Coverage & Support') }}
                            </p>
                            <p
                                v-if="areas.length"
                                class="hs-muted mt-3 text-sm"
                            >
                                {{ $t('Active in') }}
                                {{ areas.map((a) => a.name).join(', ') }}
                            </p>
                            <p
                                class="hs-muted mt-2 flex items-center gap-1.5 text-sm"
                            >
                                <Phone class="h-3.5 w-3.5" aria-hidden="true" />
                                {{
                                    $t(
                                        'Support hours: 9:00 AM – 8:00 PM (Asia/Dhaka)',
                                    )
                                }}
                            </p>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <span class="hs-badge">{{
                                    $t('Cash on completion')
                                }}</span>
                                <span class="hs-badge">{{
                                    $t('BDT Upfront Quote')
                                }}</span>
                            </div>
                        </div>
                    </div>

                    <div
                        class="hs-muted mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-[var(--hs-line)] pt-5 text-xs"
                    >
                        <span>KariGor Home Services · Dhaka, Bangladesh</span>
                        <span>{{
                            $t(
                                'Prices locked at checkout · Live status tracking',
                            )
                        }}</span>
                    </div>
                </div>
            </footer>
        </div>

        <AnimatePresence>
            <motion.div
                v-if="areaModalOpen"
                key="area-modal-backdrop"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
                role="dialog"
                aria-modal="true"
                aria-labelledby="area-modal-title"
                :initial="subtleFadeInitial"
                :animate="subtleFadeAnimate"
                :exit="subtleFadeExit"
                :transition="subtleTransition(0, 0.16)"
                @click.self="areaModalOpen = false"
            >
                <motion.div
                    class="hs-card w-full max-w-md p-6 shadow-2xl"
                    :initial="subtleLiftInitial"
                    :animate="subtleLiftAnimate"
                    :exit="alertExit"
                    :transition="subtleTransition(0, 0.18)"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 id="area-modal-title" class="hs-h2">
                                {{ $t('Select your Dhaka area') }}
                            </h2>
                            <p class="hs-muted mt-1 text-sm">
                                {{
                                    $t(
                                        'Choose a serviceable neighborhood to see local availability.',
                                    )
                                }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg p-1.5 hover:bg-[var(--hs-green-soft)]"
                            :aria-label="$t('Close area selector')"
                            @click="areaModalOpen = false"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2.5">
                        <button
                            v-for="area in areas"
                            :key="area.id"
                            type="button"
                            class="hs-choice-card flex items-center gap-2.5 p-3 text-left text-sm font-semibold"
                            :data-selected="currentArea?.id === area.id"
                            @click="chooseArea(area.name)"
                        >
                            <MapPin
                                class="h-4 w-4 shrink-0 text-[var(--hs-green)]"
                                aria-hidden="true"
                            />
                            <span>{{ area.name }}</span>
                        </button>
                    </div>

                    <p class="hs-muted mt-4 text-xs">
                        {{
                            $t(
                                'Booking uses your saved customer address in checkout to match verified technicians in your zone.',
                            )
                        }}
                    </p>
                </motion.div>
            </motion.div>
        </AnimatePresence>
    </MotionConfig>
</template>
