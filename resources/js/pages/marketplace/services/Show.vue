<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    CalendarCheck,
    CheckCircle2,
    ChevronRight,
    Clock,
    ShieldCheck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import MediaThumb from '@/components/marketplace/MediaThumb.vue';
import MotionReveal from '@/components/marketplace/MotionReveal.vue';
import ServiceTile from '@/components/marketplace/ServiceTile.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDuration, formatMoney } from '@/lib/format';
import type { ServiceCard, SharedProps } from '@/types/marketplace';

const props = defineProps<{
    service: ServiceCard;
    related?: ServiceCard[];
}>();

const page = usePage();
const role = computed(
    () => (page.props as unknown as SharedProps).auth?.user?.role ?? null,
);
const canBook = computed(
    () => role.value === null || role.value === 'customer',
);

const activeSection = ref<'overview' | 'included' | 'how' | 'faq'>('overview');

const sections = [
    { id: 'overview', label: 'Overview' },
    { id: 'included', label: "What's included" },
    { id: 'how', label: 'How to order' },
    { id: 'faq', label: 'FAQ' },
] as const;

function jumpTo(id: 'overview' | 'included' | 'how' | 'faq'): void {
    activeSection.value = id;
    document
        .getElementById(`section-${id}`)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const faqs = computed(() => [
    {
        q: 'How does the visiting fee work?',
        a: `This service carries a ${formatMoney(props.service.visiting_fee)} visiting fee charged once per service line—not multiplied if you book quantity > 1.`,
    },
    {
        q: 'Can the price change after I book?',
        a: 'No. Your service price and visiting fee are snapshotted at checkout, so later catalogue updates never affect an existing booking.',
    },
    {
        q: 'Who will perform the work?',
        a: 'Only an admin-verified technician assigned to your Dhaka neighborhood and approved for this service category.',
    },
    {
        q: 'When and how do I pay?',
        a: 'Online payment is not collected at booking yet—you confirm your booking upfront and settle in cash on completion.',
    },
]);
</script>

<template>
    <MarketplaceLayout :title="service.name">
        <!-- Breadcrumb -->
        <nav
            class="hs-muted flex flex-wrap items-center gap-1.5 text-xs font-medium"
            :aria-label="$t('Breadcrumb')"
        >
            <Link
                href="/"
                class="hover:text-[var(--hs-green)] hover:underline"
                >{{ $t('Home') }}</Link
            >
            <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
            <Link
                href="/services"
                class="hover:text-[var(--hs-green)] hover:underline"
                >{{ $t('Services') }}</Link
            >
            <template v-if="service.category">
                <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                <Link
                    :href="`/services?category=${service.category.slug}`"
                    class="hover:text-[var(--hs-green)] hover:underline"
                >
                    {{ service.category.name }}
                </Link>
            </template>
            <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
            <span class="font-semibold text-[var(--hs-ink)]">{{
                service.name
            }}</span>
        </nav>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1.25fr_0.75fr]">
            <div class="grid gap-6">
                <MotionReveal as="article" class="hs-card overflow-hidden">
                    <MediaThumb
                        :src="service.image_url"
                        :alt="service.name"
                        :category-slug="service.category?.slug"
                        aspect="video"
                    />

                    <div class="p-6">
                        <div class="flex flex-wrap items-center gap-2">
                            <span v-if="service.category" class="hs-pill">
                                {{ service.category.name }}
                            </span>
                            <span class="hs-badge">
                                <Clock
                                    class="h-3.5 w-3.5 text-[var(--hs-green)]"
                                    aria-hidden="true"
                                />
                                ~{{
                                    formatDuration(
                                        service.estimated_duration_minutes,
                                    )
                                }}
                            </span>
                        </div>

                        <h1 class="hs-h1 mt-3 text-2xl sm:text-3xl">
                            {{ service.name }}
                        </h1>
                        <p
                            v-if="service.description"
                            class="hs-muted mt-3 max-w-prose text-base"
                        >
                            {{ service.description }}
                        </p>

                        <!-- Sheba-style anchor pill tabs -->
                        <div
                            class="mt-6 flex flex-wrap gap-2 border-t border-[var(--hs-line)] pt-4"
                            role="tablist"
                            :aria-label="$t('Service sections')"
                        >
                            <button
                                v-for="sec in sections"
                                :key="sec.id"
                                type="button"
                                role="tab"
                                :aria-selected="activeSection === sec.id"
                                class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                :class="
                                    activeSection === sec.id
                                        ? 'bg-[var(--hs-green)] text-[var(--hs-green-ink)]'
                                        : 'bg-[var(--hs-bg-alt)] text-[var(--hs-muted)] hover:text-[var(--hs-ink)]'
                                "
                                @click="jumpTo(sec.id)"
                            >
                                {{ sec.label }}
                            </button>
                        </div>
                    </div>
                </MotionReveal>

                <!-- Overview & What's Included -->
                <section id="section-overview" class="hs-card scroll-mt-20 p-6">
                    <h2 class="hs-h2">{{ $t('Service Overview') }}</h2>
                    <p class="hs-muted mt-2 text-sm leading-relaxed">
                        {{
                            service.description ||
                            'Fixed-price service delivered by an NID-verified technician in your Dhaka neighborhood.'
                        }}
                    </p>

                    <div
                        id="section-included"
                        class="mt-6 scroll-mt-20 border-t border-[var(--hs-line)] pt-5"
                    >
                        <h3 class="text-base font-bold">
                            {{ $t('What is included in this booking') }}
                        </h3>
                        <ul class="mt-3 grid gap-2.5 text-sm sm:grid-cols-2">
                            <li class="flex items-start gap-2">
                                <CheckCircle2
                                    class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    $t(
                                        'NID-verified & admin-approved technician',
                                    )
                                }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <CheckCircle2
                                    class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    $t(
                                        'Price & visiting fee locked at checkout',
                                    )
                                }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <ShieldCheck
                                    class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    $t('Zone-matched to your Dhaka address')
                                }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <CalendarCheck
                                    class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    $t('2-hour scheduled arrival window')
                                }}</span>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- How to Order -->
                <section id="section-how" class="hs-card scroll-mt-20 p-6">
                    <h2 class="hs-h2">{{ $t('How to order') }}</h2>
                    <ol class="mt-4 grid gap-3 sm:grid-cols-3">
                        <li
                            class="rounded-lg border border-[var(--hs-line)] bg-[var(--hs-bg-alt)] p-3.5"
                        >
                            <span
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-[var(--hs-green)] text-xs font-bold text-[var(--hs-green-ink)]"
                                >1</span
                            >
                            <p class="mt-2 text-sm font-semibold">
                                {{ $t('Pick service & address') }}
                            </p>
                            <p class="hs-muted mt-1 text-xs">
                                {{
                                    $t(
                                        'Select quantity and your serviceable Dhaka address.',
                                    )
                                }}
                            </p>
                        </li>
                        <li
                            class="rounded-lg border border-[var(--hs-line)] bg-[var(--hs-bg-alt)] p-3.5"
                        >
                            <span
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-[var(--hs-green)] text-xs font-bold text-[var(--hs-green-ink)]"
                                >2</span
                            >
                            <p class="mt-2 text-sm font-semibold">
                                {{ $t('Choose date & 2-hr slot') }}
                            </p>
                            <p class="hs-muted mt-1 text-xs">
                                {{
                                    $t(
                                        'See instant provider availability before placing the order.',
                                    )
                                }}
                            </p>
                        </li>
                        <li
                            class="rounded-lg border border-[var(--hs-line)] bg-[var(--hs-bg-alt)] p-3.5"
                        >
                            <span
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-[var(--hs-green)] text-xs font-bold text-[var(--hs-green-ink)]"
                                >3</span
                            >
                            <p class="mt-2 text-sm font-semibold">
                                {{ $t('Track live progress') }}
                            </p>
                            <p class="hs-muted mt-1 text-xs">
                                {{
                                    $t(
                                        'Follow status logs from assignment through completion.',
                                    )
                                }}
                            </p>
                        </li>
                    </ol>
                </section>

                <!-- FAQ -->
                <section id="section-faq" class="hs-card scroll-mt-20 p-6">
                    <h2 class="hs-h2">
                        {{ $t('Frequently asked questions') }}
                    </h2>
                    <div class="mt-3 divide-y divide-[var(--hs-line)]">
                        <details
                            v-for="item in faqs"
                            :key="item.q"
                            class="group py-3"
                        >
                            <summary
                                class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold"
                            >
                                <span>{{ item.q }}</span>
                                <span
                                    class="hs-muted text-base transition-transform group-open:rotate-45"
                                    aria-hidden="true"
                                    >+</span
                                >
                            </summary>
                            <p class="hs-muted mt-2 text-sm leading-relaxed">
                                {{ item.a }}
                            </p>
                        </details>
                    </div>
                </section>
            </div>

            <!-- Sticky Pricing Sidebar -->
            <MotionReveal
                as="aside"
                :delay="0.06"
                class="hs-card h-fit p-6 lg:sticky lg:top-20"
            >
                <span class="hs-eyebrow">{{ $t('Upfront Quote') }}</span>
                <h2 class="hs-h2 mt-1">{{ $t('Pricing summary') }}</h2>
                <p class="hs-muted mt-1 text-sm">
                    {{
                        $t(
                            'Final total (including any coupon) is calculated by the server at checkout.',
                        )
                    }}
                </p>

                <dl
                    class="mt-4 grid grid-cols-2 gap-y-2.5 border-y border-[var(--hs-line)] py-4 text-sm"
                >
                    <dt class="hs-muted">{{ $t('Service price') }}</dt>
                    <dd
                        class="text-right text-lg font-bold text-[var(--hs-green)] tabular-nums"
                    >
                        {{ formatMoney(service.base_price) }}
                    </dd>
                    <dt class="hs-muted">
                        {{ $t('Visiting fee (once per line)') }}
                    </dt>
                    <dd class="text-right font-medium tabular-nums">
                        {{ formatMoney(service.visiting_fee) }}
                    </dd>
                    <dt class="hs-muted">{{ $t('Estimated duration') }}</dt>
                    <dd class="text-right font-medium">
                        {{ formatDuration(service.estimated_duration_minutes) }}
                    </dd>
                </dl>

                <div class="mt-5 grid gap-2.5">
                    <Link
                        v-if="canBook"
                        :href="`/book?service=${service.id}`"
                        class="hs-btn hs-btn-accent w-full"
                    >
                        <span>{{ $t('Book this service') }}</span>
                        <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </Link>
                    <p v-else class="hs-muted text-sm">
                        {{ $t('Sign in with a customer account to book.') }}
                    </p>
                    <Link href="/services" class="hs-btn w-full">
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        <span>{{ $t('Browse other services') }}</span>
                    </Link>
                </div>
            </MotionReveal>
        </div>

        <!-- Related services -->
        <section
            v-if="related && related.length"
            class="mt-10 border-t border-[var(--hs-line)] pt-8"
        >
            <div class="flex items-center justify-between gap-4">
                <h2 class="hs-h2 text-xl">
                    {{ $t('More in') }}
                    {{ service.category?.name ?? 'this category' }}
                </h2>
                <Link
                    v-if="service.category"
                    :href="`/services?category=${service.category.slug}`"
                    class="hs-link text-sm"
                >
                    {{ $t('View all') }}
                </Link>
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <MotionReveal
                    v-for="(item, i) in related"
                    :key="item.id"
                    :index="i"
                    in-view
                >
                    <ServiceTile :service="item" class="h-full" />
                </MotionReveal>
            </div>
        </section>
    </MarketplaceLayout>
</template>
