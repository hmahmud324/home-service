<script setup lang="ts">
import { Droplets, Home, Sparkles, Wind, Wrench, Zap } from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        src?: string | null;
        alt: string;
        categorySlug?: string | null;
        aspect?: 'video' | 'card' | 'square';
    }>(),
    {
        src: null,
        categorySlug: null,
        aspect: 'card',
    },
);

const aspectClass = computed(() => {
    switch (props.aspect) {
        case 'video':
            return 'aspect-video';
        case 'square':
            return 'aspect-square';
        default:
            return 'aspect-[4/3]';
    }
});

const FallbackIcon = computed(() => {
    const slug = (props.categorySlug ?? '').toLowerCase();

    if (slug.includes('ac')) return Wind;
    if (slug.includes('clean')) return Sparkles;
    if (slug.includes('plumb')) return Droplets;
    if (slug.includes('electr')) return Zap;
    if (slug.includes('home')) return Home;

    return Wrench;
});
</script>

<template>
    <div
        class="hs-media-frame flex w-full items-center justify-center"
        :class="aspectClass"
    >
        <img
            v-if="src"
            :src="src"
            :alt="alt"
            loading="lazy"
            class="h-full w-full object-cover"
        />
        <div
            v-else
            class="flex flex-col items-center justify-center gap-1.5 text-[var(--hs-green)] opacity-80"
            aria-hidden="true"
        >
            <component :is="FallbackIcon" class="h-8 w-8" />
        </div>
    </div>
</template>
