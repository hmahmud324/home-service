<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/marketplace/Field.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatMoney } from '@/lib/format';

interface CategoryRow {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
}
interface ServiceRow {
    id: number;
    category_id: number;
    name: string;
    slug: string;
    description: string | null;
    base_price: string;
    visiting_fee: string;
    estimated_duration_minutes: number;
    is_active: boolean;
    category?: { id: number; name: string };
}
interface AreaRow {
    id: number;
    name: string;
    code: string;
    city: string | null;
    is_active: boolean;
}

defineProps<{
    categories: CategoryRow[];
    services: ServiceRow[];
    areas: AreaRow[];
}>();

type Tab = 'services' | 'categories' | 'areas';
const tab = ref<Tab>('services');
const tabs: { key: Tab; label: string }[] = [
    { key: 'services', label: 'Services' },
    { key: 'categories', label: 'Categories' },
    { key: 'areas', label: 'Service areas' },
];

const editing = ref<{ kind: Tab; id: number } | null>(null);

const serviceForm = useForm({
    category_id: null as number | null,
    name: '',
    description: '',
    base_price: '',
    visiting_fee: '0.00',
    estimated_duration_minutes: 60,
    is_active: true,
});
const categoryForm = useForm({
    name: '',
    description: '',
    sort_order: 0,
    is_active: true,
});
const areaForm = useForm({
    name: '',
    code: '',
    city: 'Dhaka',
    is_active: true,
});

function reset(): void {
    editing.value = null;
    serviceForm
        .defaults({
            category_id: null,
            name: '',
            description: '',
            base_price: '',
            visiting_fee: '0.00',
            estimated_duration_minutes: 60,
            is_active: true,
        })
        .reset()
        .clearErrors();
    categoryForm
        .defaults({ name: '', description: '', sort_order: 0, is_active: true })
        .reset()
        .clearErrors();
    areaForm
        .defaults({ name: '', code: '', city: 'Dhaka', is_active: true })
        .reset()
        .clearErrors();
}

function editService(s: ServiceRow): void {
    editing.value = { kind: 'services', id: s.id };
    serviceForm
        .defaults({
            category_id: s.category_id,
            name: s.name,
            description: s.description ?? '',
            base_price: s.base_price,
            visiting_fee: s.visiting_fee,
            estimated_duration_minutes: s.estimated_duration_minutes,
            is_active: s.is_active,
        })
        .reset()
        .clearErrors();
}

function editCategory(c: CategoryRow): void {
    editing.value = { kind: 'categories', id: c.id };
    categoryForm
        .defaults({
            name: c.name,
            description: c.description ?? '',
            sort_order: c.sort_order,
            is_active: c.is_active,
        })
        .reset()
        .clearErrors();
}

function editArea(a: AreaRow): void {
    editing.value = { kind: 'areas', id: a.id };
    areaForm
        .defaults({
            name: a.name,
            code: a.code,
            city: a.city ?? '',
            is_active: a.is_active,
        })
        .reset()
        .clearErrors();
}

const done = { preserveScroll: true, onSuccess: () => reset() };

function saveService(): void {
    if (editing.value) {
        serviceForm.put(`/admin/services/${editing.value.id}`, done);
    } else {
        serviceForm.post('/admin/services', done);
    }
}

function saveCategory(): void {
    if (editing.value) {
        categoryForm.put(`/admin/categories/${editing.value.id}`, done);
    } else {
        categoryForm.post('/admin/categories', done);
    }
}

function saveArea(): void {
    if (editing.value) {
        areaForm.put(`/admin/areas/${editing.value.id}`, done);
    } else {
        areaForm.post('/admin/areas', done);
    }
}

function switchTab(next: Tab): void {
    reset();
    tab.value = next;
}
</script>

<template>
    <MarketplaceLayout title="Catalogue">
        <h1 class="hs-h1">Catalogue</h1>
        <p class="hs-muted mt-1 text-sm">
            Items are deactivated, not deleted, so past orders stay intact.
            Price changes never alter existing orders.
        </p>

        <nav class="hs-nav mt-4" aria-label="Catalogue sections">
            <a
                v-for="t in tabs"
                :key="t.key"
                href="#"
                :aria-current="tab === t.key ? 'page' : undefined"
                @click.prevent="switchTab(t.key)"
                >{{ t.label }}</a
            >
        </nav>

        <!-- Services -->
        <div
            v-if="tab === 'services'"
            class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]"
        >
            <div class="hs-card">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>Service</th>
                                <th>Price</th>
                                <th>Visit fee</th>
                                <th>Status</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in services" :key="s.id">
                                <td>
                                    {{ s.name
                                    }}<span class="hs-muted block text-xs"
                                        >{{ s.category?.name }} ·
                                        {{ s.estimated_duration_minutes }}
                                        min</span
                                    >
                                </td>
                                <td>{{ formatMoney(s.base_price) }}</td>
                                <td>{{ formatMoney(s.visiting_fee) }}</td>
                                <td>
                                    <StatusBadge
                                        :status="
                                            s.is_active
                                                ? 'approved'
                                                : 'suspended'
                                        "
                                        :label="
                                            s.is_active ? 'Active' : 'Inactive'
                                        "
                                    />
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="hs-btn"
                                        @click="editService(s)"
                                    >
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <form
                class="hs-card grid h-fit gap-3 p-5"
                @submit.prevent="saveService"
            >
                <h2 class="hs-h2">
                    {{ editing ? 'Edit service' : 'New service' }}
                </h2>
                <Field
                    label="Category"
                    for-id="s-cat"
                    :error="serviceForm.errors.category_id"
                >
                    <select
                        id="s-cat"
                        v-model="serviceForm.category_id"
                        class="hs-input"
                    >
                        <option :value="null" disabled>
                            Choose a category
                        </option>
                        <option
                            v-for="c in categories"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.name }}
                        </option>
                    </select>
                </Field>
                <Field
                    label="Name"
                    for-id="s-name"
                    :error="serviceForm.errors.name"
                    ><input
                        id="s-name"
                        v-model="serviceForm.name"
                        class="hs-input"
                        maxlength="160"
                /></Field>
                <Field
                    label="Description"
                    for-id="s-desc"
                    :error="serviceForm.errors.description"
                >
                    <textarea
                        id="s-desc"
                        v-model="serviceForm.description"
                        class="hs-input"
                        rows="2"
                    />
                </Field>
                <div class="grid grid-cols-2 gap-3">
                    <Field
                        label="Price"
                        for-id="s-price"
                        :error="serviceForm.errors.base_price"
                        ><input
                            id="s-price"
                            v-model="serviceForm.base_price"
                            class="hs-input"
                            inputmode="decimal"
                    /></Field>
                    <Field
                        label="Visiting fee"
                        for-id="s-fee"
                        :error="serviceForm.errors.visiting_fee"
                        ><input
                            id="s-fee"
                            v-model="serviceForm.visiting_fee"
                            class="hs-input"
                            inputmode="decimal"
                    /></Field>
                </div>
                <Field
                    label="Duration (minutes)"
                    for-id="s-dur"
                    :error="serviceForm.errors.estimated_duration_minutes"
                    ><input
                        id="s-dur"
                        v-model.number="serviceForm.estimated_duration_minutes"
                        type="number"
                        min="1"
                        class="hs-input"
                /></Field>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="serviceForm.is_active" type="checkbox" />
                    Active (customers can book it)</label
                >
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="serviceForm.processing"
                    >
                        {{ editing ? 'Save changes' : 'Create service' }}
                    </button>
                    <button
                        v-if="editing"
                        type="button"
                        class="hs-btn"
                        @click="reset"
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </div>

        <!-- Categories -->
        <div
            v-else-if="tab === 'categories'"
            class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]"
        >
            <div class="hs-card">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Order</th>
                                <th>Status</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in categories" :key="c.id">
                                <td>
                                    {{ c.name
                                    }}<span class="hs-muted block text-xs">{{
                                        c.slug
                                    }}</span>
                                </td>
                                <td>{{ c.sort_order }}</td>
                                <td>
                                    <StatusBadge
                                        :status="
                                            c.is_active
                                                ? 'approved'
                                                : 'suspended'
                                        "
                                        :label="
                                            c.is_active ? 'Active' : 'Inactive'
                                        "
                                    />
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="hs-btn"
                                        @click="editCategory(c)"
                                    >
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <form
                class="hs-card grid h-fit gap-3 p-5"
                @submit.prevent="saveCategory"
            >
                <h2 class="hs-h2">
                    {{ editing ? 'Edit category' : 'New category' }}
                </h2>
                <Field
                    label="Name"
                    for-id="c-name"
                    :error="categoryForm.errors.name"
                    ><input
                        id="c-name"
                        v-model="categoryForm.name"
                        class="hs-input"
                        maxlength="120"
                /></Field>
                <Field
                    label="Description"
                    for-id="c-desc"
                    :error="categoryForm.errors.description"
                >
                    <textarea
                        id="c-desc"
                        v-model="categoryForm.description"
                        class="hs-input"
                        rows="2"
                    />
                </Field>
                <Field
                    label="Sort order"
                    for-id="c-sort"
                    :error="categoryForm.errors.sort_order"
                    ><input
                        id="c-sort"
                        v-model.number="categoryForm.sort_order"
                        type="number"
                        class="hs-input"
                /></Field>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="categoryForm.is_active" type="checkbox" />
                    Active (shown to customers)</label
                >
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="categoryForm.processing"
                    >
                        {{ editing ? 'Save changes' : 'Create category' }}
                    </button>
                    <button
                        v-if="editing"
                        type="button"
                        class="hs-btn"
                        @click="reset"
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </div>

        <!-- Areas -->
        <div v-else class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="hs-card">
                <div class="hs-table-wrap">
                    <table class="hs-table">
                        <thead>
                            <tr>
                                <th>Area</th>
                                <th>Code</th>
                                <th>Status</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="a in areas" :key="a.id">
                                <td>
                                    {{ a.name
                                    }}<span class="hs-muted block text-xs">{{
                                        a.city
                                    }}</span>
                                </td>
                                <td>{{ a.code }}</td>
                                <td>
                                    <StatusBadge
                                        :status="
                                            a.is_active
                                                ? 'approved'
                                                : 'suspended'
                                        "
                                        :label="
                                            a.is_active ? 'Active' : 'Inactive'
                                        "
                                    />
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="hs-btn"
                                        @click="editArea(a)"
                                    >
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <form
                class="hs-card grid h-fit gap-3 p-5"
                @submit.prevent="saveArea"
            >
                <h2 class="hs-h2">
                    {{ editing ? 'Edit service area' : 'New service area' }}
                </h2>
                <Field
                    label="Name"
                    for-id="a-name"
                    :error="areaForm.errors.name"
                    ><input
                        id="a-name"
                        v-model="areaForm.name"
                        class="hs-input"
                        maxlength="120"
                /></Field>
                <Field
                    label="Code"
                    for-id="a-code"
                    :error="areaForm.errors.code"
                    hint="Short unique code, e.g. GUL"
                    ><input
                        id="a-code"
                        v-model="areaForm.code"
                        class="hs-input"
                        maxlength="30"
                /></Field>
                <Field
                    label="City"
                    for-id="a-city"
                    :error="areaForm.errors.city"
                    ><input
                        id="a-city"
                        v-model="areaForm.city"
                        class="hs-input"
                        maxlength="120"
                /></Field>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="areaForm.is_active" type="checkbox" />
                    Active (customers can book here)</label
                >
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="hs-btn hs-btn-primary"
                        :disabled="areaForm.processing"
                    >
                        {{ editing ? 'Save changes' : 'Create area' }}
                    </button>
                    <button
                        v-if="editing"
                        type="button"
                        class="hs-btn"
                        @click="reset"
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </MarketplaceLayout>
</template>
