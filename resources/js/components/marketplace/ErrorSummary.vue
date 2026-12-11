<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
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
    <div
        v-if="messages.length"
        class="hs-alert"
        data-tone="danger"
        role="alert"
    >
        <p v-for="m in messages" :key="m">{{ m }}</p>
    </div>
</template>
