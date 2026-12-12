<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Clock } from '@lucide/vue';
import MediaThumb from '@/components/marketplace/MediaThumb.vue';
import { formatDuration, formatMoney } from '@/lib/format';
import type { ServiceCard } from '@/types/marketplace';

defineProps<{ service: ServiceCard }>();
</script>

<template>
    <Link
        :href="`/services/${service.slug}`"
        class="hs-card hs-card-interactive group flex flex-col overflow-hidden no-underline active:scale-[0.99] motion-reduce:active:scale-100"
    >
        <div class="relative">
            <MediaThumb
                :src="service.image_url"
                :alt="service.name"
                :category-slug="service.category?.slug"
            />
            <span
                class="absolute right-2.5 bottom-2.5 inline-flex items-center gap-1 rounded-full bg-[var(--hs-surface)]/92 px-2.5 py-0.5 text-[11px] font-semibold text-[var(--hs-ink)] shadow-xs backdrop-blur-xs"
            >
                <Clock
                    class="h-3 w-3 text-[var(--hs-green)]"
                    aria-hidden="true"
                />
                {{ formatDuration(service.estimated_duration_minutes) }}
            </span>
        </div>

        <div class="flex flex-1 flex-col p-4">
            <div class="flex items-center justify-between gap-2">
                <span v-if="service.category" class="hs-pill">
                    {{ service.category.name }}
                </span>
            </div>

            <h3
                class="mt-2.5 text-base leading-snug font-semibold group-hover:text-[var(--hs-green)]"
            >
                {{ service.name }}
            </h3>
            <p
                v-if="service.description"
                class="hs-muted mt-1 line-clamp-2 text-sm"
            >
                {{ service.description }}
            </p>

            <div
                class="mt-auto flex items-end justify-between gap-2 border-t border-[var(--hs-line)] pt-3"
            >
                <div class="mt-1">
                    <p
                        class="text-[11px] font-medium tracking-wide text-[var(--hs-muted)] uppercase"
                    >
                        {{ $t('Starts from') }}
                    </p>
                    <p
                        class="text-lg leading-tight font-bold text-[var(--hs-green)] tabular-nums"
                    >
                        {{ formatMoney(service.base_price) }}
                    </p>
                    <p class="hs-muted text-xs tabular-nums">
                        + {{ formatMoney(service.visiting_fee) }}
                        {{ $t('visiting fee') }}
                    </p>
                </div>
                <span
                    class="inline-flex items-center gap-1 rounded-md bg-[var(--hs-green-soft)] px-2.5 py-1.5 text-xs font-semibold text-[var(--hs-green)]"
                >
                    {{ $t('View') }}
                    <ArrowRight
                        class="h-3.5 w-3.5 transition-transform duration-150 group-hover:translate-x-0.5 motion-reduce:transform-none"
                        aria-hidden="true"
                    />
                </span>
            </div>
        </div>
    </Link>
</template>
