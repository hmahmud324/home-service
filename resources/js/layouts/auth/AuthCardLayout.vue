<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MotionConfig, motion } from 'motion-v';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import {
    subtleLiftAnimate,
    subtleLiftInitial,
    subtleTransition,
} from '@/lib/motion';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <MotionConfig reduced-motion="user">
        <div
            class="flex min-h-svh flex-col items-center justify-center gap-6 bg-muted p-6 md:p-10"
        >
            <motion.div
                class="flex w-full max-w-md flex-col gap-6"
                :initial="subtleLiftInitial"
                :animate="subtleLiftAnimate"
                :transition="subtleTransition(0, 0.22)"
            >
                <Link
                    :href="home()"
                    class="flex items-center gap-2 self-center font-semibold"
                >
                    <AppLogoIcon class="size-9" />
                    <span>KariGori</span>
                </Link>

                <div class="flex flex-col gap-6">
                    <Card class="rounded-xl">
                        <CardHeader class="px-10 pt-8 pb-0 text-center">
                            <CardTitle class="text-xl">{{ title }}</CardTitle>
                            <CardDescription>
                                {{ description }}
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="px-10 py-8">
                            <slot />
                        </CardContent>
                    </Card>
                </div>
            </motion.div>
        </div>
    </MotionConfig>
</template>
