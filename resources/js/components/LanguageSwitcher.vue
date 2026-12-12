<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { SharedProps } from '@/types/marketplace';

const page = usePage();
const shared = computed(() => page.props as unknown as SharedProps);
const locale = computed(() => shared.value.locale ?? 'en');
const targetLocale = computed(() => (locale.value === 'en' ? 'bn' : 'en'));
const label = computed(() => (targetLocale.value === 'bn' ? 'বাংলা' : 'English'));

function switchLocale(): void {
    router.post(
        '/locale',
        { locale: targetLocale.value, _token: shared.value.csrfToken },
        { preserveScroll: true },
    );
}
</script>

<template>
    <button
        type="button"
        class="inline-flex min-h-9 items-center rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent hover:text-accent-foreground"
        :aria-label="
            locale === 'en'
                ? $t('Switch language to Bengali')
                : $t('Switch language to English')
        "
        @click="switchLocale"
    >
        {{ label }}
    </button>
</template>
