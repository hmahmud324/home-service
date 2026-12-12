<script setup lang="ts">
import '../../../css/marketplace.css';
import { Link } from '@inertiajs/vue3';
import { CheckCircle2, MapPin, ShieldCheck } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const highlights = [
    'NID-verified technicians across Dhaka service zones',
    'Upfront BDT pricing and visiting fees before you book',
    'Live booking status updates from assignment to completion',
];
</script>

<template>
    <div class="hs-root">
        <div class="hs-stripe" aria-hidden="true" />

        <header class="hs-header">
            <div
                class="hs-container flex flex-wrap items-center justify-between gap-3 py-3"
            >
                <Link
                    :href="home()"
                    class="hs-brand flex items-center gap-2.5 text-lg"
                >
                    <AppLogoIcon class="h-8 w-8 shrink-0" />
                    <span class="flex flex-col leading-none">
                        <span>KariGor</span>
                        <span
                            class="hs-muted mt-0.5 text-[11px] font-medium tracking-normal"
                        >
                            {{ $t('Home Services') }}
                        </span>
                    </span>
                </Link>

                <div class="flex items-center gap-2 text-sm">
                    <LanguageSwitcher />
                    <Link href="/services" class="hs-btn">{{
                        $t('Browse services')
                    }}</Link>
                    <Link
                        href="/become-a-provider"
                        class="hs-btn hidden sm:inline-flex"
                    >
                        {{ $t('Become a provider') }}
                    </Link>
                </div>
            </div>
        </header>

        <main
            class="hs-container flex w-full flex-1 items-center justify-center py-8 sm:py-12"
        >
            <div
                class="hs-card grid w-full max-w-4xl overflow-hidden lg:grid-cols-[1.05fr_1fr]"
            >
                <aside
                    class="hs-hero relative hidden flex-col justify-between border-r border-[var(--hs-line)] p-8 lg:flex"
                >
                    <div>
                        <span class="hs-pill">
                            <ShieldCheck
                                class="h-3.5 w-3.5"
                                aria-hidden="true"
                            />
                            {{ $t('Trusted Dhaka Home Services') }}
                        </span>

                        <h2 class="hs-h1 mt-4 text-2xl leading-snug">
                            {{
                                $t('Skilled help at your door, priced upfront.')
                            }}
                        </h2>
                        <p class="hs-muted mt-2 text-sm leading-relaxed">
                            {{
                                $t(
                                    'Book AC repair, deep cleaning, plumbing, and electrical work with vetted local professionals.',
                                )
                            }}
                        </p>

                        <div
                            class="hs-media-frame mt-5 aspect-[16/10] w-full rounded-xl border border-[var(--hs-line)]"
                        >
                            <img
                                src="/images/marketplace/hero-home-service.jpg"
                                :alt="
                                    $t(
                                        'Verified KariGor technician ready with a tool bag inside a modern apartment',
                                    )
                                "
                                class="h-full w-full object-cover object-top"
                            />
                        </div>
                    </div>

                    <div class="mt-6 space-y-2.5">
                        <div
                            v-for="item in highlights"
                            :key="item"
                            class="flex items-start gap-2 text-sm"
                        >
                            <CheckCircle2
                                class="mt-0.5 h-4 w-4 shrink-0 text-[var(--hs-green)]"
                                aria-hidden="true"
                            />
                            <span>{{ $t(item) }}</span>
                        </div>
                        <p
                            class="hs-muted flex items-center gap-1.5 pt-2 text-xs"
                        >
                            <MapPin class="h-3.5 w-3.5" aria-hidden="true" />
                            {{
                                $t(
                                    'Serving Gulshan, Banani, Dhanmondi, Uttara & Mirpur',
                                )
                            }}
                        </p>
                    </div>
                </aside>

                <section
                    class="flex flex-col justify-center bg-[var(--hs-surface)] p-6 sm:p-10"
                >
                    <div class="mx-auto w-full max-w-sm">
                        <div class="mb-6">
                            <div class="mb-3 flex items-center gap-2 lg:hidden">
                                <AppLogoIcon class="h-7 w-7 shrink-0" />
                                <span
                                    class="text-sm font-bold tracking-tight text-[var(--hs-green)]"
                                >
                                    KariGor
                                </span>
                            </div>

                            <h1
                                v-if="title"
                                class="hs-h1 text-2xl tracking-tight"
                            >
                                {{ $t(title ?? '') }}
                            </h1>
                            <p
                                v-if="description"
                                class="hs-muted mt-1.5 text-sm leading-relaxed"
                            >
                                {{ $t(description ?? '') }}
                            </p>
                        </div>

                        <slot />
                    </div>
                </section>
            </div>
        </main>

        <footer class="border-t border-[var(--hs-line)] bg-[var(--hs-surface)]">
            <div
                class="hs-container hs-muted flex flex-wrap items-center justify-between gap-3 py-4 text-xs sm:text-sm"
            >
                <div class="flex items-center gap-2">
                    <AppLogoIcon class="h-5 w-5 shrink-0" />
                    <span>{{ $t('KariGor Home Services · Dhaka') }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <Link href="/services" class="hover:underline">{{
                        $t('Services')
                    }}</Link>
                    <Link href="/become-a-provider" class="hover:underline">{{
                        $t('Become a provider')
                    }}</Link>
                </div>
            </div>
        </footer>
    </div>
</template>
