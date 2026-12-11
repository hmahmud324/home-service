<script setup lang="ts">
import { Motion } from 'motion-v';
import { computed } from 'vue';
import {
    staggerDelay,
    subtleFadeAnimate,
    subtleFadeInitial,
    subtleLiftAnimate,
    subtleLiftInitial,
    subtleTransition,
    subtleViewport,
} from '@/lib/motion';

const props = withDefaults(
    defineProps<{
        delay?: number;
        index?: number;
        inView?: boolean;
        as?: 'div' | 'section' | 'article' | 'aside';
        fadeOnly?: boolean;
    }>(),
    {
        delay: 0,
        index: undefined,
        inView: false,
        as: 'div',
        fadeOnly: false,
    },
);

const initialState = computed(() =>
    props.fadeOnly ? subtleFadeInitial : subtleLiftInitial,
);
const animateState = computed(() =>
    props.fadeOnly ? subtleFadeAnimate : subtleLiftAnimate,
);
const transition = computed(() =>
    subtleTransition(
        props.delay +
            (props.index !== undefined ? staggerDelay(props.index) : 0),
    ),
);
</script>

<template>
    <Motion
        v-if="!inView"
        :as="as"
        :initial="initialState"
        :animate="animateState"
        :transition="transition"
    >
        <slot />
    </Motion>
    <Motion
        v-else
        :as="as"
        :initial="initialState"
        :while-in-view="animateState"
        :in-view-options="subtleViewport"
        :transition="transition"
    >
        <slot />
    </Motion>
</template>
