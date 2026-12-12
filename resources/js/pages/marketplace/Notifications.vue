<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { NotificationRow, Paginated } from '@/types/marketplace';

defineProps<{
    notifications: Paginated<NotificationRow>;
    unread: number;
}>();

function markAsRead(row: NotificationRow): void {
    router.post(
        `/notifications/${row.id}/read`,
        {},
        { preserveScroll: true, preserveState: true },
    );
}

function markAllRead(): void {
    router.post('/notifications/read-all', {}, { preserveScroll: true });
}
</script>

<template>
    <MarketplaceLayout :title="$t('Notifications')">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="hs-h1">{{ $t('Notifications') }}</h1>
                <p class="hs-muted mt-1 text-sm">
                    {{
                        $t(
                            'Booking updates and account messages. The same events are also emailed to you.',
                        )
                    }}
                </p>
            </div>
            <button
                v-if="unread > 0"
                type="button"
                class="hs-btn"
                @click="markAllRead"
            >
                {{ $t('Mark all as read (') }}{{ unread }})
            </button>
        </div>

        <div v-if="notifications.data.length" class="mt-4 grid gap-3">
            <article
                v-for="row in notifications.data"
                :key="row.id"
                class="hs-card p-4"
                :class="row.read ? '' : 'border-l-4 border-[var(--hs-green)]'"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p
                            class="flex flex-wrap items-center gap-2"
                            :class="row.read ? '' : 'font-semibold'"
                        >
                            {{ row.title }}
                            <span
                                v-if="!row.read"
                                class="hs-badge"
                                data-tone="info"
                                >{{ $t('New') }}</span
                            >
                        </p>
                        <p class="hs-muted mt-1 text-sm">{{ row.message }}</p>
                        <time
                            v-if="row.created_at"
                            :datetime="row.created_at"
                            class="hs-muted mt-1 block text-xs"
                            >{{ formatDateTime(row.created_at) }}</time
                        >
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <Link v-if="row.url" :href="row.url" class="hs-btn">{{
                            $t('Open')
                        }}</Link>
                        <button
                            v-if="!row.read"
                            type="button"
                            class="hs-btn"
                            :aria-label="`Mark '${row.title}' as read`"
                            @click="markAsRead(row)"
                        >
                            {{ $t('Mark read') }}
                        </button>
                    </div>
                </div>
            </article>
        </div>
        <EmptyState
            v-else
            class="mt-4"
            :title="$t('No notifications yet')"
            hint="Booking updates will appear here and in your email."
        />

        <Pagination :links="notifications.links" />
    </MarketplaceLayout>
</template>
