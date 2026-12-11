<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ServiceTile from '@/components/marketplace/ServiceTile.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import type { CategoryCard, ServiceCard } from '@/types/marketplace';

defineProps<{ categories: CategoryCard[]; featured: ServiceCard[] }>();

const q = ref('');

function search(): void {
    router.get('/services', q.value ? { q: q.value } : {});
}
</script>

<template>
    <MarketplaceLayout title="Trusted home services in Dhaka">
        <section class="hs-card p-6 sm:p-10">
            <h1 class="hs-h1 max-w-xl text-3xl sm:text-4xl">
                A verified pro at your door, at a price you see first.
            </h1>
            <p class="hs-muted mt-3 max-w-lg">
                AC repair, cleaning, plumbing and electrical work. Pick a time
                that suits you and book in a few taps.
            </p>

            <form
                class="mt-6 flex max-w-lg flex-col gap-2 sm:flex-row"
                role="search"
                @submit.prevent="search"
            >
                <label for="home-search" class="sr-only">Search services</label>
                <input
                    id="home-search"
                    v-model="q"
                    class="hs-input"
                    type="search"
                    placeholder="What needs fixing?"
                />
                <button type="submit" class="hs-btn hs-btn-accent">
                    Find a service
                </button>
            </form>
        </section>

        <section class="mt-8" aria-labelledby="cats">
            <h2 id="cats" class="hs-h2">Browse by category</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Link
                    v-for="c in categories"
                    :key="c.id"
                    :href="`/services?category=${c.slug}`"
                    class="hs-card block p-4 no-underline"
                >
                    <p class="font-semibold">{{ c.name }}</p>
                    <p class="hs-muted mt-1 text-sm">{{ c.description }}</p>
                    <p class="hs-muted mt-2 text-xs">
                        {{ c.services_count }} services
                    </p>
                </Link>
            </div>
        </section>

        <section class="mt-8" aria-labelledby="popular">
            <h2 id="popular" class="hs-h2">Popular services</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <ServiceTile v-for="s in featured" :key="s.id" :service="s" />
            </div>
        </section>

        <section
            class="hs-card mt-8 flex flex-wrap items-center justify-between gap-3 p-5"
        >
            <div>
                <p class="font-semibold">
                    Are you a plumber, electrician, cleaner or AC technician?
                </p>
                <p class="hs-muted text-sm">
                    Apply to join. An admin verifies every provider before they
                    receive jobs.
                </p>
            </div>
            <Link href="/become-a-provider" class="hs-btn hs-btn-primary"
                >Apply as a provider</Link
            >
        </section>
    </MarketplaceLayout>
</template>
