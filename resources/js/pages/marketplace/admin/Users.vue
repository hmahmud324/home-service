<script setup lang="ts">
import { reactive, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import EmptyState from '@/components/marketplace/EmptyState.vue';
import ErrorSummary from '@/components/marketplace/ErrorSummary.vue';
import Field from '@/components/marketplace/Field.vue';
import Pagination from '@/components/marketplace/Pagination.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import type { Paginated, Role } from '@/types/marketplace';

interface UserRow {
    id: number;
    name: string;
    email: string;
    role: Role;
    is_active: boolean;
    is_provider_profile: boolean;
    created_at: string | null;
    is_current_admin: boolean;
}

interface UserEdit {
    role: Role;
    is_active: boolean;
    processing: boolean;
}

const props = defineProps<{
    users: Paginated<UserRow>;
    filters: { role: string; status: string; q: string };
    roles: { value: Role; label: string }[];
}>();

const filters = useForm({ ...props.filters });
const edits = reactive<Record<number, UserEdit>>({});

function editFor(user: UserRow): UserEdit {
    return (edits[user.id] ??= {
        role: user.role,
        is_active: user.is_active,
        processing: false,
    });
}

watch(
    () => props.users.data,
    (users) => {
        for (const user of users) {
            edits[user.id] ??= {
                role: user.role,
                is_active: user.is_active,
                processing: false,
            };
        }
    },
    { immediate: true },
);

function filter(): void {
    filters.get('/admin/users', {
        preserveState: true,
        replace: true,
    });
}

function save(user: UserRow): void {
    const edit = edits[user.id];
    if (
        !edit ||
        (edit.role === user.role && edit.is_active === user.is_active)
    ) {
        return;
    }

    if (
        !window.confirm(
            `Save role "${edit.role}" and ${edit.is_active ? 'activate' : 'deactivate'} access for ${user.name}?`,
        )
    ) {
        return;
    }

    edit.processing = true;
    router.put(
        `/admin/users/${user.id}`,
        { role: edit.role, is_active: edit.is_active },
        {
            preserveScroll: true,
            onFinish: () => (edit.processing = false),
        },
    );
}
</script>

<template>
    <MarketplaceLayout :title="$t('User management')">
        <h1 class="hs-h1">{{ $t('User management') }}</h1>
        <p class="hs-muted mt-1 text-sm">
            {{
                $t(
                    'Change roles and deactivate accounts; accounts with history are retained. Provider access requires a provider profile.',
                )
            }}
        </p>
        <ErrorSummary class="mt-4" />

        <form
            class="hs-card mt-4 grid gap-3 p-4 sm:grid-cols-4"
            @submit.prevent="filter"
        >
            <Field :label="$t('Search')" for-id="user-search">
                <input
                    id="user-search"
                    v-model="filters.q"
                    class="hs-input"
                    :placeholder="$t('Name or email')"
                />
            </Field>
            <Field :label="$t('Role')" for-id="user-role-filter">
                <select
                    id="user-role-filter"
                    v-model="filters.role"
                    class="hs-input"
                >
                    <option value="all">{{ $t('All roles') }}</option>
                    <option
                        v-for="role in roles"
                        :key="role.value"
                        :value="role.value"
                    >
                        {{ role.label }}
                    </option>
                </select>
            </Field>
            <Field :label="$t('Account status')" for-id="user-status-filter">
                <select
                    id="user-status-filter"
                    v-model="filters.status"
                    class="hs-input"
                >
                    <option value="all">{{ $t('All statuses') }}</option>
                    <option value="active">{{ $t('Active') }}</option>
                    <option value="inactive">{{ $t('Inactive') }}</option>
                </select>
            </Field>
            <button type="submit" class="hs-btn hs-btn-primary self-end">
                {{ $t('Apply filters') }}
            </button>
        </form>

        <div v-if="users.data.length" class="hs-card mt-4">
            <div class="hs-table-wrap">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>{{ $t('User') }}</th>
                            <th>{{ $t('Role') }}</th>
                            <th>{{ $t('Account access') }}</th>
                            <th>{{ $t('Save') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in users.data" :key="user.id">
                            <td>
                                <span class="font-medium">{{ user.name }}</span>
                                <span class="hs-muted block text-xs">{{
                                    user.email
                                }}</span>
                            </td>
                            <td>
                                <label class="sr-only" :for="`role-${user.id}`"
                                    >{{ $t('Role for') }} {{ user.name }}</label
                                >
                                <select
                                    :id="`role-${user.id}`"
                                    v-model="editFor(user).role"
                                    class="hs-input min-w-32"
                                    :disabled="user.is_current_admin"
                                >
                                    <option
                                        v-for="role in roles"
                                        :key="role.value"
                                        :value="role.value"
                                        :disabled="
                                            role.value === 'provider' &&
                                            !user.is_provider_profile
                                        "
                                    >
                                        {{ role.label }}
                                    </option>
                                </select>
                            </td>
                            <td>
                                <label
                                    class="sr-only"
                                    :for="`active-${user.id}`"
                                    >{{ $t('Account access for') }}
                                    {{ user.name }}</label
                                >
                                <select
                                    :id="`active-${user.id}`"
                                    v-model="editFor(user).is_active"
                                    class="hs-input min-w-32"
                                    :disabled="user.is_current_admin"
                                >
                                    <option :value="true">
                                        {{ $t('Active') }}
                                    </option>
                                    <option :value="false">
                                        {{ $t('Inactive') }}
                                    </option>
                                </select>
                            </td>
                            <td>
                                <button
                                    type="button"
                                    class="hs-btn hs-btn-secondary"
                                    :disabled="
                                        user.is_current_admin ||
                                        editFor(user).processing ||
                                        (editFor(user).role === user.role &&
                                            editFor(user).is_active ===
                                                user.is_active)
                                    "
                                    @click="save(user)"
                                >
                                    {{ $t('Save') }}
                                </button>
                                <span
                                    v-if="user.is_current_admin"
                                    class="hs-muted ml-2 text-xs"
                                    >{{ $t('Current admin') }}</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <EmptyState v-else class="mt-4" :title="$t('No users found')" />
        <Pagination :links="users.links" />
        <Link href="/admin/activity-log" class="hs-link mt-5 inline-block">
            {{ $t('View admin activity log') }}
        </Link>
    </MarketplaceLayout>
</template>
