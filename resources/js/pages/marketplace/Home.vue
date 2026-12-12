<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    CalendarCheck,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Droplets,
    LayoutGrid,
    MapPin,
    Search,
    ShieldCheck,
    Sparkles,
    Smartphone,
    UserCheck,
    Wind,
    Wrench,
    Zap,
} from '@lucide/vue';
import { motion } from 'motion-v';
import { computed, ref } from 'vue';
import MotionReveal from '@/components/marketplace/MotionReveal.vue';
import ServiceTile from '@/components/marketplace/ServiceTile.vue';
import { useSelectedArea } from '@/composables/useSelectedArea';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import {
    subtleFadeAnimate,
    subtleFadeInitial,
    subtleTransition,
    svgDrawAnimate,
    svgDrawInitial,
    svgDrawTransition,
} from '@/lib/motion';
import type {
    CategoryCard,
    CategoryShelf,
    MarketplaceStats,
    ServiceCard,
} from '@/types/marketplace';

const props = defineProps<{
    categories: CategoryCard[];
    featured: ServiceCard[];
    shelves: CategoryShelf[];
    stats: MarketplaceStats;
}>();

const q = ref('');
const areaDropdownOpen = ref(false);
const popularTrack = ref<HTMLElement | null>(null);
const appNoticeVisible = ref(false);

const { areas, currentArea, selectArea } = useSelectedArea();

function search(): void {
    const query = q.value.trim();
    router.get('/services', query ? { q: query } : {});
}

function chooseArea(name: string): void {
    selectArea(name);
    areaDropdownOpen.value = false;
}

function showAppNotice(): void {
    appNoticeVisible.value = true;
}

function scrollTrack(el: HTMLElement | null, direction: -1 | 1): void {
    if (!el) return;
    el.scrollBy({ left: direction * 340, behavior: 'smooth' });
}

function categoryIcon(slug: string) {
    const s = slug.toLowerCase();
    if (s.includes('ac')) return Wind;
    if (s.includes('clean')) return Sparkles;
    if (s.includes('plumb')) return Droplets;
    if (s.includes('electr')) return Zap;
    return Wrench;
}

const whyChooseUs = [
    {
        icon: UserCheck,
        title: 'Admin-approved providers',
        body: 'Provider profiles are checked before they can receive marketplace assignments.',
    },
    {
        icon: BadgeCheck,
        title: 'Prices shown before booking',
        body: 'Review service prices and visiting fees before confirming. The final total is calculated by the server.',
    },
    {
        icon: Clock,
        title: 'Choose a suitable time',
        body: 'Select an available date and time slot during checkout.',
    },
    {
        icon: ShieldCheck,
        title: 'Stay updated',
        body: 'Follow order status changes from your customer account.',
    },
];

const steps = [
    {
        num: '1',
        title: 'Browse services',
        body: 'Choose from the active services in the catalogue.',
    },
    {
        num: '2',
        title: 'Set your address and schedule',
        body: 'Select a saved service-area address, date, and available time slot.',
    },
    {
        num: '3',
        title: 'Confirm and track',
        body: 'Review the server-calculated total, place your booking, and follow its status.',
    },
];

const serviceCommitments = [
    {
        icon: BadgeCheck,
        title: 'Clear service pricing',
        body: 'See catalogue prices and visiting fees before checkout. Confirmed order prices are saved with the order.',
    },
    {
        icon: UserCheck,
        title: 'Eligibility-based assignment',
        body: 'Admins assign approved providers who match the service, area, and time-slot requirements.',
    },
];

const statItems = computed(() => [
    {
        value: `${props.stats.services}`,
        label: 'Active services',
    },
    {
        value: `${props.stats.providers}`,
        label: 'Approved providers',
    },
    {
        value: `${props.stats.areas}`,
        label: 'Service areas',
    },
    {
        value: `${props.stats.completed_orders}`,
        label: 'Completed orders',
    },
]);
</script>

<template>
    <MarketplaceLayout :title="$t('Trusted home services in Dhaka')" full-bleed>
        <section class="hs-hero border-b border-[var(--hs-line)]">
            <div
                class="hs-container grid items-center gap-9 py-10 sm:py-14 lg:grid-cols-[1.05fr_0.95fr] lg:gap-12"
            >
                <div class="relative z-10">
                    <MotionReveal>
                        <span class="hs-pill">
                            <Sparkles class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ $t('Home help, made simple') }}
                        </span>
                        <h1
                            class="mt-5 max-w-xl text-4xl leading-tight font-bold tracking-tight sm:text-5xl lg:text-[3.4rem]"
                        >
                            {{ $t('Your Home Service Partner') }}
                        </h1>
                        <p
                            class="hs-muted mt-4 max-w-xl text-base leading-relaxed sm:text-lg"
                        >
                            {{
                                $t(
                                    'Find home maintenance services, check the catalogue prices, and book a suitable time online.',
                                )
                            }}
                        </p>
                    </MotionReveal>

                    <MotionReveal :delay="0.06" class="mt-7 w-full max-w-2xl">
                        <form
                            class="flex flex-col gap-2 rounded-2xl border border-[var(--hs-line)] bg-[var(--hs-surface)] p-2 shadow-lg sm:flex-row sm:items-center"
                            role="search"
                            @submit.prevent="search"
                        >
                            <div class="relative shrink-0">
                                <button
                                    type="button"
                                    class="flex w-full items-center justify-between gap-2 rounded-xl bg-[var(--hs-bg-alt)] px-3.5 py-3 text-sm font-semibold text-[var(--hs-ink)] sm:w-auto"
                                    :aria-expanded="areaDropdownOpen"
                                    :aria-label="$t('Choose a browsing area')"
                                    @click="
                                        areaDropdownOpen = !areaDropdownOpen
                                    "
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <MapPin
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            currentArea?.name ?? 'Dhaka'
                                        }}</span>
                                    </span>
                                    <ChevronDown
                                        class="h-4 w-4 opacity-75"
                                        aria-hidden="true"
                                    />
                                </button>

                                <div
                                    v-if="areaDropdownOpen && areas.length"
                                    class="hs-card absolute top-full left-0 z-30 mt-2 w-52 p-1.5 text-left text-[var(--hs-ink)] shadow-xl"
                                >
                                    <button
                                        v-for="area in areas"
                                        :key="area.id"
                                        type="button"
                                        class="flex w-full items-center justify-between rounded-md px-3 py-2 text-sm font-medium hover:bg-[var(--hs-green-soft)]"
                                        @click="chooseArea(area.name)"
                                    >
                                        <span>{{ area.name }}</span>
                                        <CheckCircle2
                                            v-if="currentArea?.id === area.id"
                                            class="h-4 w-4 text-[var(--hs-green)]"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                            </div>

                            <div class="relative flex-1">
                                <label for="hero-search" class="sr-only">{{
                                    $t('Find your service')
                                }}</label>
                                <input
                                    id="hero-search"
                                    v-model="q"
                                    type="search"
                                    :placeholder="
                                        $t('Search AC, cleaning, plumbing…')
                                    "
                                    class="w-full rounded-xl bg-transparent px-3 py-3 text-sm text-[var(--hs-ink)] placeholder:text-[var(--hs-muted)] focus:outline-none"
                                />
                            </div>

                            <button
                                type="submit"
                                class="hs-btn hs-btn-accent min-h-11 shrink-0 rounded-xl px-5"
                            >
                                <Search class="h-4 w-4" aria-hidden="true" />
                                <span>{{ $t('Search') }}</span>
                            </button>
                        </form>
                    </MotionReveal>

                    <p class="hs-muted mt-3 text-xs">
                        {{
                            $t(
                                'Choose your service address and time slot when you book.',
                            )
                        }}
                    </p>
                </div>

                <MotionReveal
                    :delay="0.08"
                    class="relative mx-auto w-full max-w-xl lg:max-w-none"
                >
                    <div
                        class="absolute -top-5 -right-4 h-28 w-28 rounded-full bg-[var(--hs-warn-soft)] sm:h-40 sm:w-40"
                        aria-hidden="true"
                    />
                    <div
                        class="absolute -bottom-5 -left-4 h-24 w-24 rounded-full bg-[var(--hs-green-soft)] sm:h-32 sm:w-32"
                        aria-hidden="true"
                    />
                    <div
                        class="relative overflow-hidden rounded-[1.75rem] border border-[var(--hs-line)] bg-[var(--hs-surface)] p-2 shadow-xl"
                    >
                        <img
                            src="/images/marketplace/hero-home-service.jpg"
                            :alt="
                                $t('KariGor home service professional at work')
                            "
                            class="aspect-[5/4] w-full rounded-[1.25rem] object-cover"
                        />
                        <div
                            class="absolute right-5 bottom-5 left-5 flex items-center gap-3 rounded-2xl border border-white/40 bg-white/95 p-3.5 shadow-lg backdrop-blur-sm dark:border-[var(--hs-line)] dark:bg-[var(--hs-surface)]"
                        >
                            <span
                                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[var(--hs-green-soft)] text-[var(--hs-green)]"
                            >
                                <ShieldCheck
                                    class="h-5 w-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div>
                                <p class="text-sm font-bold">
                                    {{ $t('Verified providers') }}
                                </p>
                                <p class="hs-muted mt-0.5 text-xs">
                                    {{
                                        $t('Approved by the KariGor admin team')
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>
                </MotionReveal>
            </div>
        </section>

        <!-- Quick category links from the active catalogue -->
        <section
            class="hs-container relative z-20 -mt-12"
            :aria-label="$t('Quick categories')"
        >
            <MotionReveal :delay="0.1" class="hs-dock p-3 sm:p-4">
                <div
                    class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6"
                >
                    <Link
                        v-for="c in categories.slice(0, 5)"
                        :key="c.id"
                        :href="`/services?category=${c.slug}`"
                        class="group flex flex-col items-center gap-2 rounded-lg p-3 text-center no-underline transition-colors hover:bg-[var(--hs-green-soft)]"
                    >
                        <span
                            class="flex h-11 w-11 items-center justify-center rounded-xl bg-[var(--hs-green-soft)] text-[var(--hs-green)] transition-transform duration-150 group-hover:-translate-y-0.5 motion-reduce:transform-none"
                        >
                            <component
                                :is="categoryIcon(c.slug)"
                                class="h-5 w-5"
                                aria-hidden="true"
                            />
                        </span>
                        <span
                            class="text-sm font-semibold text-[var(--hs-ink)]"
                        >
                            {{ c.name }}
                        </span>
                        <span class="hs-muted text-[11px]">
                            {{ c.services_count }} {{ $t('services') }}
                        </span>
                    </Link>

                    <Link
                        href="/services"
                        class="group col-span-2 flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-[var(--hs-line)] p-3 text-center no-underline transition-colors hover:border-[var(--hs-green)] hover:bg-[var(--hs-green-soft)] sm:col-span-1"
                    >
                        <span
                            class="flex h-11 w-11 items-center justify-center rounded-xl bg-[var(--hs-warn-soft)] text-[var(--hs-marigold-ink)] dark:text-[var(--hs-marigold)]"
                        >
                            <LayoutGrid class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span
                            class="text-sm font-semibold text-[var(--hs-ink)]"
                        >
                            {{ $t('All Services') }}
                        </span>
                        <span class="hs-muted text-[11px]">
                            {{ $t('Browse full catalogue') }}
                        </span>
                    </Link>
                </div>
            </MotionReveal>
        </section>

        <section class="hs-band-alt border-y border-[var(--hs-line)] py-8">
            <div class="hs-container">
                <div
                    class="grid grid-cols-2 divide-y divide-[var(--hs-line)] sm:grid-cols-4 sm:divide-x sm:divide-y-0"
                >
                    <MotionReveal
                        v-for="(stat, i) in statItems"
                        :key="stat.label"
                        :index="i"
                        in-view
                        class="px-4 py-4 text-center sm:py-2"
                    >
                        <p
                            class="text-2xl font-bold text-[var(--hs-green)] tabular-nums sm:text-3xl"
                        >
                            {{ stat.value }}
                        </p>
                        <p class="hs-muted mt-1 text-sm font-medium">
                            {{ $t(stat.label) }}
                        </p>
                    </MotionReveal>
                </div>
            </div>
        </section>

        <!-- Featured services are drawn from the active catalogue, not fabricated popularity data -->
        <section class="hs-container py-12" aria-labelledby="popular-heading">
            <div class="flex items-end justify-between gap-4">
                <div>
                    <span class="hs-eyebrow">{{ $t('Explore') }}</span>
                    <h2 id="popular-heading" class="hs-h2 mt-1 text-2xl">
                        {{ $t('Services for your home') }}
                    </h2>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="hidden h-8 w-8 items-center justify-center rounded-full border border-[var(--hs-line)] bg-[var(--hs-surface)] hover:border-[var(--hs-green)] sm:inline-flex"
                        :aria-label="$t('Scroll popular services left')"
                        @click="scrollTrack(popularTrack, -1)"
                    >
                        <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="hidden h-8 w-8 items-center justify-center rounded-full border border-[var(--hs-line)] bg-[var(--hs-surface)] hover:border-[var(--hs-green)] sm:inline-flex"
                        :aria-label="$t('Scroll popular services right')"
                        @click="scrollTrack(popularTrack, 1)"
                    >
                        <ChevronRight class="h-4 w-4" aria-hidden="true" />
                    </button>
                    <Link
                        href="/services"
                        class="hs-link ml-2 inline-flex items-center gap-1 text-sm"
                    >
                        {{ $t('View all') }}
                        <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>
            </div>

            <div ref="popularTrack" class="hs-shelf-track mt-5">
                <MotionReveal
                    v-for="(s, i) in featured"
                    :key="s.id"
                    :index="i"
                    in-view
                    class="hs-shelf-item"
                >
                    <ServiceTile :service="s" class="h-full" />
                </MotionReveal>
            </div>
        </section>

        <!-- 4. For Your Home: Category Shelves Band -->
        <section
            v-if="shelves.length"
            class="hs-band-surface py-12"
            aria-labelledby="shelves-heading"
        >
            <div class="hs-container">
                <div>
                    <span class="hs-eyebrow">{{ $t('For Your Home') }}</span>
                    <h2 id="shelves-heading" class="hs-h2 mt-1 text-2xl">
                        {{ $t('Browse by trade') }}
                    </h2>
                </div>

                <div class="mt-8 grid gap-10">
                    <div v-for="shelf in shelves" :key="shelf.id">
                        <div class="flex items-center justify-between gap-4">
                            <h3 class="text-lg font-bold">{{ shelf.name }}</h3>
                            <Link
                                :href="`/services?category=${shelf.slug}`"
                                class="hs-link inline-flex items-center gap-1 text-sm"
                            >
                                {{ $t('View all') }}
                                <ArrowRight
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>

                        <div
                            class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <MotionReveal
                                v-for="(s, i) in shelf.services"
                                :key="s.id"
                                :index="i"
                                in-view
                            >
                                <ServiceTile :service="s" class="h-full" />
                            </MotionReveal>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 5. Why Choose Us: Safety & Verification Split -->
        <section class="hs-container py-14" aria-labelledby="why-heading">
            <span class="hs-eyebrow">{{ $t('Why Choose Us') }}</span>
            <h2 id="why-heading" class="hs-h2 mt-1 text-2xl">
                {{ $t('A clearer way to book home services') }}
            </h2>

            <div
                class="mt-6 grid items-center gap-8 lg:grid-cols-[1.15fr_0.85fr]"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <MotionReveal
                        v-for="(item, i) in whyChooseUs"
                        :key="item.title"
                        :index="i"
                        in-view
                        class="hs-card flex items-start gap-3.5 p-5"
                    >
                        <span class="hs-icon-badge" aria-hidden="true">
                            <component :is="item.icon" class="h-5 w-5" />
                        </span>
                        <div>
                            <p class="font-semibold">{{ $t(item.title) }}</p>
                            <p class="hs-muted mt-1 text-sm">
                                {{ $t(item.body) }}
                            </p>
                        </div>
                    </MotionReveal>
                </div>

                <MotionReveal in-view :delay="0.08" class="relative">
                    <div
                        class="overflow-hidden rounded-2xl border border-[var(--hs-line)] bg-[var(--hs-surface)] shadow-md"
                    >
                        <motion.img
                            src="/images/marketplace/categories/ac-repair.jpg"
                            :alt="
                                $t('KariGor home service professional at work')
                            "
                            class="aspect-[4/3] w-full object-cover"
                            :initial="subtleFadeInitial"
                            :while-in-view="subtleFadeAnimate"
                            :in-view-options="{ once: true }"
                            :transition="subtleTransition(0.05, 0.28)"
                        />
                        <div
                            class="flex items-center justify-between gap-3 bg-gradient-to-r from-[#0e5a43] to-[#137457] px-5 py-3.5 text-white"
                        >
                            <div class="flex items-center gap-2.5">
                                <svg
                                    class="h-6 w-6 shrink-0"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <motion.path
                                        d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"
                                        :initial="svgDrawInitial"
                                        :while-in-view="svgDrawAnimate"
                                        :in-view-options="{ once: true }"
                                        :transition="
                                            svgDrawTransition(0.1, 0.45)
                                        "
                                    />
                                    <motion.path
                                        d="m9 12 2 2 4-4"
                                        stroke="#f2a900"
                                        :initial="svgDrawInitial"
                                        :while-in-view="svgDrawAnimate"
                                        :in-view-options="{ once: true }"
                                        :transition="
                                            svgDrawTransition(0.3, 0.3)
                                        "
                                    />
                                </svg>
                                <div>
                                    <p
                                        class="text-xs font-bold tracking-wider uppercase"
                                    >
                                        {{ $t('Provider verification') }}
                                    </p>
                                    <p class="text-xs text-white/80">
                                        {{
                                            $t(
                                                'Providers are reviewed before receiving assignments',
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </MotionReveal>
            </div>
        </section>

        <!-- 7. How It Works Split -->
        <section class="hs-container py-14" aria-labelledby="how-heading">
            <span class="hs-eyebrow">{{ $t('How It Works') }}</span>
            <h2 id="how-heading" class="hs-h2 mt-1 text-2xl">
                {{ $t('Easiest way to book a home service') }}
            </h2>

            <div
                class="mt-8 grid items-center gap-8 lg:grid-cols-[0.95fr_1.05fr]"
            >
                <!-- Left preview card -->
                <MotionReveal
                    in-view
                    class="hs-card overflow-hidden p-5 sm:p-6"
                >
                    <div
                        class="flex items-center justify-between border-b border-[var(--hs-line)] pb-3"
                    >
                        <div>
                            <p
                                class="text-xs font-semibold text-[var(--hs-green)] uppercase"
                            >
                                {{ $t('Booking overview') }}
                            </p>
                            <p class="font-bold">
                                {{ $t('Review before confirming') }}
                            </p>
                        </div>
                        <span class="hs-pill">{{ $t('Prices in BDT') }}</span>
                    </div>

                    <div class="mt-4 grid gap-3 text-sm">
                        <div
                            class="flex items-center justify-between rounded-lg bg-[var(--hs-bg-alt)] p-3"
                        >
                            <span class="font-medium">{{
                                $t('Browsing area')
                            }}</span>
                            <span
                                class="font-semibold text-[var(--hs-green)]"
                                >{{
                                    currentArea?.name ?? $t('Choose an area')
                                }}</span
                            >
                        </div>
                        <div
                            class="flex items-center justify-between rounded-lg bg-[var(--hs-bg-alt)] p-3"
                        >
                            <span class="font-medium">{{
                                $t('2. Choose a date and time')
                            }}</span>
                            <span class="hs-muted">{{
                                $t('Available time slot')
                            }}</span>
                        </div>
                        <div
                            class="flex items-center justify-between rounded-lg bg-[var(--hs-green-soft)] p-3"
                        >
                            <span
                                class="font-semibold text-[var(--hs-green)]"
                                >{{ $t('3. Confirm and track') }}</span
                            >
                            <CalendarCheck
                                class="h-4 w-4 text-[var(--hs-green)]"
                                aria-hidden="true"
                            />
                        </div>
                    </div>

                    <div class="mt-5">
                        <Link
                            href="/services"
                            class="hs-btn hs-btn-accent w-full"
                        >
                            {{ $t('Browse services') }}
                            <ArrowRight class="h-4 w-4" aria-hidden="true" />
                        </Link>
                    </div>
                </MotionReveal>

                <!-- Right connected 3-step vertical timeline -->
                <ol class="relative space-y-6 pl-4">
                    <span
                        class="absolute top-4 bottom-4 left-[1.65rem] w-0.5 bg-[var(--hs-line)]"
                        aria-hidden="true"
                    />
                    <MotionReveal
                        v-for="(step, i) in steps"
                        :key="step.num"
                        :index="i"
                        in-view
                        class="relative flex items-start gap-4"
                    >
                        <span
                            class="relative z-10 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[var(--hs-green)] text-sm font-bold text-[var(--hs-green-ink)] shadow-xs"
                        >
                            {{ step.num }}
                        </span>
                        <div class="pt-1">
                            <h3 class="text-base font-bold">
                                {{ $t(step.title) }}
                            </h3>
                            <p class="hs-muted mt-1 text-sm">
                                {{ $t(step.body) }}
                            </p>
                        </div>
                    </MotionReveal>
                </ol>
            </div>
        </section>

        <!-- Clear expectations, an app placeholder, and the provider application CTA -->
        <section
            class="hs-band-surface py-12"
            aria-labelledby="commitments-heading"
        >
            <div class="hs-container">
                <span class="hs-eyebrow">{{ $t('What to expect') }}</span>
                <h2 id="commitments-heading" class="hs-h2 mt-1 text-2xl">
                    {{ $t('A service experience built around clarity') }}
                </h2>

                <div class="mt-6 grid gap-6 lg:grid-cols-2">
                    <MotionReveal
                        v-for="(item, i) in serviceCommitments"
                        :key="item.title"
                        :index="i"
                        in-view
                        class="hs-card flex items-start gap-4 p-6"
                    >
                        <span class="hs-icon-badge" aria-hidden="true">
                            <component :is="item.icon" class="h-5 w-5" />
                        </span>
                        <div>
                            <h3 class="font-bold">{{ $t(item.title) }}</h3>
                            <p class="hs-muted mt-1 text-sm leading-relaxed">
                                {{ $t(item.body) }}
                            </p>
                        </div>
                    </MotionReveal>
                </div>

                <MotionReveal
                    in-view
                    class="hs-hero mt-10 grid items-center gap-8 overflow-hidden rounded-2xl border border-[var(--hs-line)] p-6 sm:p-8 lg:grid-cols-[1fr_auto]"
                >
                    <div class="flex items-start gap-4">
                        <span
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-[var(--hs-green-soft)] text-[var(--hs-green)]"
                        >
                            <Smartphone class="h-6 w-6" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-lg font-bold">
                                {{ $t('KariGor on your phone') }}
                            </p>
                            <p class="hs-muted mt-1 max-w-xl text-sm">
                                {{
                                    $t(
                                        'A mobile app experience is being prepared. Until then, you can browse and book right here.',
                                    )
                                }}
                            </p>
                            <p
                                v-if="appNoticeVisible"
                                class="mt-3 text-sm font-semibold text-[var(--hs-green)]"
                                role="status"
                                aria-live="polite"
                            >
                                {{
                                    $t(
                                        'The KariGor mobile app is coming soon. Please use this website for now.',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3 lg:justify-end">
                        <button
                            type="button"
                            class="hs-btn border border-[var(--hs-line)] bg-[var(--hs-surface)]"
                            @click="showAppNotice"
                        >
                            <Smartphone class="h-4 w-4" aria-hidden="true" />
                            {{ $t('App Store') }}
                        </button>
                        <button
                            type="button"
                            class="hs-btn hs-btn-primary"
                            @click="showAppNotice"
                        >
                            <Smartphone class="h-4 w-4" aria-hidden="true" />
                            {{ $t('Google Play') }}
                        </button>
                    </div>
                </MotionReveal>

                <MotionReveal
                    in-view
                    class="hs-card hs-hero mt-10 flex flex-wrap items-center justify-between gap-6 p-6 sm:p-8"
                >
                    <div class="flex items-start gap-3.5">
                        <span class="hs-icon-badge mt-0.5" aria-hidden="true">
                            <ShieldCheck class="h-5 w-5" />
                        </span>
                        <div>
                            <p class="text-lg font-bold">
                                {{ $t('Are you a home service professional?') }}
                            </p>
                            <p class="hs-muted mt-1 max-w-xl text-sm">
                                {{
                                    $t(
                                        'Apply to offer services on KariGor. Applications are reviewed before a provider can receive jobs.',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                    <Link
                        href="/become-a-provider"
                        class="hs-btn hs-btn-primary shrink-0"
                    >
                        {{ $t('Apply as a provider') }}
                        <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </MotionReveal>
            </div>
        </section>
    </MarketplaceLayout>
</template>
