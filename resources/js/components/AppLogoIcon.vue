<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        fill="none"
        :class="className"
        v-bind="$attrs"
    >
        <!-- Bottle-green brand tile -->
        <rect width="40" height="40" rx="10" fill="#0E5A43" />
        <rect
            x="0.75"
            y="0.75"
            width="38.5"
            height="38.5"
            rx="9.25"
            stroke="#FFFFFF"
            stroke-opacity="0.14"
            stroke-width="1.5"
        />

        <!-- House roofline -->
        <path
            d="M8.5 19.25L20 9.75L31.5 19.25"
            stroke="#FFFFFF"
            stroke-width="2.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        />

        <!-- Marigold craftsmanship spark / chimney accent -->
        <circle cx="29.5" cy="11.5" r="3" fill="#F2A900" />

        <!-- House base & integrated KariGori "K" / tool emblem -->
        <path
            d="M12.5 19.5V29.25C12.5 30.08 13.17 30.75 14 30.75H26C26.83 30.75 27.5 30.08 27.5 29.25V19.5"
            stroke="#FFFFFF"
            stroke-width="2.5"
            stroke-linecap="round"
            stroke-linejoin="round"
        />

        <!-- Stylized craft wrench / K inside home -->
        <path
            d="M17.25 18.5V26.25M22.75 18.5L18 22.75L23 26.25"
            stroke="#F2A900"
            stroke-width="2.4"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
