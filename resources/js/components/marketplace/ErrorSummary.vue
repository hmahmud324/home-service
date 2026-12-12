<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { AnimatePresence, motion } from 'motion-v';
import { computed } from 'vue';
import {
    alertAnimate,
    alertExit,
    alertInitial,
    subtleTransition,
} from '@/lib/motion';
import type { SharedProps } from '@/types/marketplace';

/** Shows server errors that are not tied to a form field (e.g. booking rule failures). Key: "order". */
const props = withDefaults(defineProps<{ keys?: string[] }>(), {
    keys: () => ['order'],
});

const page = usePage();
const messages = computed(() => {
    const errors = (page.props as unknown as SharedProps).errors ?? {};

    return props.keys
        .map((k) => errors[k])
        .filter((m): m is string => Boolean(m));
});
</script>

<template>
    <AnimatePresence>
        <motion.div
            v-if="messages.length"
            key="error-summary"
            class="hs-alert"
            data-tone="danger"
            role="alert"
            :initial="alertInitial"
            :animate="alertAnimate"
            :exit="alertExit"
            :transition="subtleTransition(0, 0.18)"
        >
            <p v-for="m in messages" :key="m">{{ $t(m) }}</p>
        </motion.div>
    </AnimatePresence>
</template>
