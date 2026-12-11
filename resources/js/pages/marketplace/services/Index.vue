<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import ServiceTile from '@/components/marketplace/ServiceTile.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import type { Paginated, ServiceCard } from '@/types/marketplace';

const props = defineProps<{
    services: Paginated<ServiceCard>;
    categories: { id: number; name: string; slug: string }[];
    filters: { q: string; category: string };
}>();

const form = reactive({ q: props.filters.q, category: props.filters.category });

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
    <MarketplaceLayout title="Services">
        <h1 class="hs-h1">Services</h1>

        <form
            class="hs-card mt-4 flex flex-col gap-3 p-4 sm:flex-row sm:items-end"
            role="search"
            @submit.prevent="apply"
        >
            <div class="flex-1">
                <label class="hs-label" for="q">Search</label>
                <input
                    id="q"
                    v-model="form.q"
                    class="hs-input"
                    type="search"
                    placeholder="e.g. AC, leak, cleaning"
                />
            </div>
            <div class="sm:w-56">
                <label class="hs-label" for="category">Category</label>
                <select id="category" v-model="form.category" class="hs-input">
                    <option value="">All categories</option>
                    <option v-for="c in categories" :key="c.id" :value="c.slug">
                        {{ c.name }}
                    </option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="hs-btn hs-btn-primary">
                    Search
                </button>
                <button type="button" class="hs-btn" @click="clear">
                    Clear
                </button>
            </div>
        </form>

        <div
            v-if="services.data.length"
            class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
        >
            <ServiceTile v-for="s in services.data" :key="s.id" :service="s" />
        </div>
        <EmptyState
            v-else
            class="mt-4"
            title="No services match your search"
            hint="Try a different word or clear the filters."
        />

        <Pagination :links="services.links" />
    </MarketplaceLayout>
</template>
