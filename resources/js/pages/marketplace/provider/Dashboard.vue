<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import MotionReveal from '@/components/marketplace/MotionReveal.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { OrderSummary } from '@/types/marketplace';

defineProps<{
    profile: {
        status: string;
        notes: string | null;
        has_nid: boolean;
        avg_rating: string;
        wallet_balance: string;
        services_count: number;
        areas_count: number;
    };
    activeJobs: OrderSummary[];
    pastJobs: OrderSummary[];
}>();
</script>

<template>
    <MarketplaceLayout :title="$t('Provider dashboard')">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="hs-h1">{{ $t('Your jobs') }}</h1>
            <StatusBadge :status="profile.status" />
        </div>

        <div
            v-if="profile.status === 'pending'"
            class="hs-alert mt-4"
            data-tone="warn"
            role="status"
        >
            <p v-if="!profile.has_nid">
                <strong>{{ $t('Next step:') }}</strong>
                {{ $t('add your NID, services and areas on') }}
                <Link href="/provider/profile" class="hs-link">{{
                    $t('your profile')
                }}</Link>
                {{ $t('so an admin can verify you.') }}
            </p>
            <p v-else>
                {{
                    $t(
                        'Your details are with our team for verification. You will receive jobs once you are approved.',
                    )
                }}
            </p>
        </div>
        <div
            v-else-if="profile.status === 'rejected'"
            class="hs-alert mt-4"
            data-tone="danger"
            role="alert"
        >
            <p>
                {{ $t('Verification was not approved.')
                }}<span v-if="profile.notes">
                    {{ $t('Reason:') }} {{ profile.notes }}</span
                >
            </p>
            <p>
                <Link href="/provider/profile" class="hs-link">{{
                    $t('Update your profile')
                }}</Link>
                {{ $t('and save to submit it again.') }}
            </p>
        </div>
        <div
            v-else-if="profile.status === 'suspended'"
            class="hs-alert mt-4"
            data-tone="danger"
            role="alert"
        >
            {{
                $t(
                    'Your account is suspended and you will not receive new jobs.',
                )
            }}<span v-if="profile.notes">
                {{ $t('Reason:') }} {{ profile.notes }}</span
            >
        </div>

        <dl
            class="mt-4 grid max-w-2xl grid-cols-2 gap-3 text-sm sm:grid-cols-4"
        >
            <div class="hs-card p-3">
                <dt class="hs-muted">{{ $t('Services') }}</dt>
                <dd class="text-xl font-bold">{{ profile.services_count }}</dd>
            </div>
            <div class="hs-card p-3">
                <dt class="hs-muted">{{ $t('Areas') }}</dt>
                <dd class="text-xl font-bold">{{ profile.areas_count }}</dd>
            </div>
            <div class="hs-card p-3">
                <dt class="hs-muted">{{ $t('Rating') }}</dt>
                <dd class="text-xl font-bold">{{ profile.avg_rating }}</dd>
            </div>
            <div class="hs-card p-3">
                <dt class="hs-muted">{{ $t('Commission due') }}</dt>
                <dd class="text-xl font-bold">
                    <Link href="/provider/wallet" class="hs-link">
                        {{ formatMoney(profile.wallet_balance) }}
                    </Link>
                </dd>
            </div>
        </dl>

        <section class="mt-6" aria-labelledby="active">
            <h2 id="active" class="hs-h2">{{ $t('Active jobs') }}</h2>
            <div v-if="activeJobs.length" class="mt-3 grid gap-3">
                <MotionReveal
                    v-for="(o, i) in activeJobs"
                    :key="o.order_number"
                    :index="i"
                >
                    <Link
                        :href="`/provider/jobs/${o.order_number}`"
                        class="hs-card hs-card-interactive block p-4 no-underline"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="font-semibold">{{ o.order_number }}</p>
                            <StatusBadge
                                :status="o.status.value"
                                :label="o.status.label"
                            />
                        </div>
                        <p class="mt-1 text-sm">
                            {{ formatDate(o.scheduled_date) }},
                            {{ o.time_slot }}
                        </p>
                        <p class="hs-muted text-sm">
                            {{ o.area }} ·
                            {{ formatMoney(o.total_amount, o.currency) }}
                        </p>
                    </Link>
                </MotionReveal>
            </div>
            <EmptyState
                v-else
                class="mt-3"
                :title="$t('No active jobs')"
                hint="Assigned jobs appear here for you to accept."
            />
        </section>

        <section v-if="pastJobs.length" class="mt-6" aria-labelledby="past">
            <h2 id="past" class="hs-h2">{{ $t('Job history') }}</h2>
            <div class="hs-card mt-3">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>{{ $t('Order') }}</th>
                                <th>{{ $t('Date') }}</th>
                                <th>{{ $t('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in pastJobs" :key="o.order_number">
                                <td>
                                    <Link
                                        :href="`/provider/jobs/${o.order_number}`"
                                        class="hs-link"
                                        >{{ o.order_number }}</Link
                                    >
                                </td>
                                <td>{{ formatDate(o.scheduled_date) }}</td>
                                <td>
                                    <StatusBadge
                                        :status="o.status.value"
                                        :label="o.status.label"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </MarketplaceLayout>
</template>
