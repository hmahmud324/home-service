<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { MapPin, Search, X } from '@lucide/vue';
import { computed, reactive } from 'vue';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import MotionReveal from '@/components/marketplace/MotionReveal.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import ServiceTile from '@/components/marketplace/ServiceTile.vue';
import { useSelectedArea } from '@/composables/useSelectedArea';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import type { Paginated, ServiceCard } from '@/types/marketplace';

interface CategoryFilter {
    id: number;
    name: string;
    slug: string;
    services_count?: number;
}

const props = defineProps<{
    services: Paginated<ServiceCard>;
    categories: CategoryFilter[];
    filters: { q: string; category: string };
}>();

const form = reactive({ q: props.filters.q, category: props.filters.category });
const { currentArea } = useSelectedArea();

const activeCategoryName = computed(
    () =>
        props.categories.find((c) => c.slug === props.filters.category)?.name ??
        null,
);

function selectCategory(slug: string): void {
    form.category = slug;
    const query: Record<string, string> = {};
    if (form.q) query.q = form.q;
    if (slug) query.category = slug;
    router.get('/services', query, {
        preserveState: true,
        preserveScroll: true,
    });
}

function apply(): void {
    const query: Record<string, string> = {};
    if (form.q) query.q = form.q;
    if (form.category) query.category = form.category;
    router.get('/services', query, { preserveState: true });
}

function clear(): void {
    form.q = '';
    form.category = '';
    router.get('/services');
}
</script>

<template>
    <MarketplaceLayout :title="$t('All Services')">
        <div
            class="flex flex-wrap items-end justify-between gap-3 border-b border-[var(--hs-line)] pb-4"
        >
            <div>
                <span class="hs-eyebrow">{{ $t('Service Directory') }}</span>
                <h1 class="hs-h1 mt-1">
                    {{ activeCategoryName ?? 'All Services' }}
                </h1>
                <p class="hs-muted mt-1 text-sm">
                    {{
                        $t(
                            'Browse fixed-price home services available across Dhaka.',
                        )
                    }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span v-if="currentArea" class="hs-badge">
                    <MapPin
                        class="h-3.5 w-3.5 text-[var(--hs-green)]"
                        aria-hidden="true"
                    />
                    {{ currentArea.name }}
                </span>
                <span class="hs-pill"
                    >{{ services.total }} {{ $t('available') }}</span
                >
            </div>
        </div>

        <div class="mt-6 grid items-start gap-6 lg:grid-cols-[15.5rem_1fr]">
            <!-- Sticky Category Sidebar (Sheba /all-services pattern) -->
            <aside
                class="hs-card p-3 lg:sticky lg:top-20"
                :aria-label="$t('Service categories')"
            >
                <p
                    class="hs-muted px-3 pt-1 pb-2 text-xs font-bold tracking-wider uppercase"
                >
                    {{ $t('Categories') }}
                </p>
                <nav class="grid gap-1">
                    <Link
                        href="/services"
                        class="hs-sidebar-link"
                        :aria-current="!filters.category ? 'page' : undefined"
                        @click.prevent="selectCategory('')"
                    >
                        <span>{{ $t('All services') }}</span>
                    </Link>
                    <Link
                        v-for="c in categories"
                        :key="c.id"
                        :href="`/services?category=${c.slug}`"
                        class="hs-sidebar-link"
                        :aria-current="
                            filters.category === c.slug ? 'page' : undefined
                        "
                        @click.prevent="selectCategory(c.slug)"
                    >
                        <span>{{ c.name }}</span>
                        <span
                            v-if="c.services_count !== undefined"
                            class="text-xs tabular-nums opacity-75"
                        >
                            {{ c.services_count }}
                        </span>
                    </Link>
                </nav>
            </aside>

            <div>
                <form
                    class="hs-card flex flex-col gap-3 p-3.5 sm:flex-row sm:items-center"
                    role="search"
                    @submit.prevent="apply"
                >
                    <div class="relative flex-1">
                        <label class="sr-only" for="q">{{
                            $t('Search services')
                        }}</label>
                        <Search
                            class="hs-muted pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2"
                            aria-hidden="true"
                        />
                        <input
                            id="q"
                            v-model="form.q"
                            class="hs-input pl-9"
                            type="search"
                            :placeholder="
                                $t(
                                    'Search by service name or issue (e.g. AC, leak, cleaning)',
                                )
                            "
                        />
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="hs-btn hs-btn-primary">
                            {{ $t('Search') }}
                        </button>
                        <button
                            v-if="filters.q || filters.category"
                            type="button"
                            class="hs-btn"
                            @click="clear"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                            <span>{{ $t('Reset') }}</span>
                        </button>
                    </div>
                </form>

                <div
                    v-if="services.data.length"
                    class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <MotionReveal
                        v-for="(s, i) in services.data"
                        :key="s.id"
                        :index="i"
                    >
                        <ServiceTile :service="s" class="h-full" />
                    </MotionReveal>
                </div>
                <EmptyState
                    v-else
                    class="mt-5"
                    :title="$t('No services match your search')"
                    hint="Try another keyword or switch categories in the left menu."
                >
                    <button
                        type="button"
                        class="hs-btn hs-btn-primary"
                        @click="clear"
                    >
                        {{ $t('Show all services') }}
                    </button>
                </EmptyState>

                <Pagination :links="services.links" />
            </div>
        </div>
    </MarketplaceLayout>
</template>
