<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import Field from '@/components/marketplace/Field.vue';
import MediaThumb from '@/components/marketplace/MediaThumb.vue';
import StatusBadge from '@/components/marketplace/StatusBadge.vue';
import MarketplaceLayout from '@/layouts/MarketplaceLayout.vue';
import { formatMoney } from '@/lib/format';

interface CategoryRow {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    image_url: string | null;
    sort_order: number;
    is_active: boolean;
}
interface ServiceRow {
    id: number;
    category_id: number;
    name: string;
    slug: string;
    description: string | null;
    image_url: string | null;
    base_price: string;
    visiting_fee: string;
    estimated_duration_minutes: number;
    is_active: boolean;
    category?: { id: number; name: string } | null;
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
    image: null as File | null,
    remove_image: false,
});
const categoryForm = useForm({
    name: '',
    description: '',
    sort_order: 0,
    is_active: true,
    image: null as File | null,
    remove_image: false,
});
const areaForm = useForm({
    name: '',
    code: '',
    city: 'Dhaka',
    is_active: true,
});

const servicePreview = ref<string | null>(null);
const categoryPreview = ref<string | null>(null);
const serviceFileInput = ref<HTMLInputElement | null>(null);
const categoryFileInput = ref<HTMLInputElement | null>(null);

function revokeObjectUrl(url: string | null): void {
    if (url && url.startsWith('blob:')) {
        URL.revokeObjectURL(url);
    }
}

onBeforeUnmount(() => {
    revokeObjectUrl(servicePreview.value);
    revokeObjectUrl(categoryPreview.value);
});

function reset(): void {
    editing.value = null;
    revokeObjectUrl(servicePreview.value);
    revokeObjectUrl(categoryPreview.value);
    servicePreview.value = null;
    categoryPreview.value = null;
    if (serviceFileInput.value) serviceFileInput.value.value = '';
    if (categoryFileInput.value) categoryFileInput.value.value = '';

    serviceForm
        .defaults({
            category_id: null,
            name: '',
            description: '',
            base_price: '',
            visiting_fee: '0.00',
            estimated_duration_minutes: 60,
            is_active: true,
            image: null,
            remove_image: false,
        })
        .reset()
        .clearErrors();
    categoryForm
        .defaults({
            name: '',
            description: '',
            sort_order: 0,
            is_active: true,
            image: null,
            remove_image: false,
        })
        .reset()
        .clearErrors();
    areaForm
        .defaults({ name: '', code: '', city: 'Dhaka', is_active: true })
        .reset()
        .clearErrors();
}

function editService(s: ServiceRow): void {
    editing.value = { kind: 'services', id: s.id };
    revokeObjectUrl(servicePreview.value);
    servicePreview.value = s.image_url;
    if (serviceFileInput.value) serviceFileInput.value.value = '';

    serviceForm
        .defaults({
            category_id: s.category_id,
            name: s.name,
            description: s.description ?? '',
            base_price: s.base_price,
            visiting_fee: s.visiting_fee,
            estimated_duration_minutes: s.estimated_duration_minutes,
            is_active: s.is_active,
            image: null,
            remove_image: false,
        })
        .reset()
        .clearErrors();
}

function editCategory(c: CategoryRow): void {
    editing.value = { kind: 'categories', id: c.id };
    revokeObjectUrl(categoryPreview.value);
    categoryPreview.value = c.image_url;
    if (categoryFileInput.value) categoryFileInput.value.value = '';

    categoryForm
        .defaults({
            name: c.name,
            description: c.description ?? '',
            sort_order: c.sort_order,
            is_active: c.is_active,
            image: null,
            remove_image: false,
        })
        .reset()
        .clearErrors();
}

function onServiceFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    revokeObjectUrl(servicePreview.value);
    serviceForm.image = file;
    serviceForm.remove_image = false;
    servicePreview.value = file ? URL.createObjectURL(file) : null;
}

function onCategoryFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    revokeObjectUrl(categoryPreview.value);
    categoryForm.image = file;
    categoryForm.remove_image = false;
    categoryPreview.value = file ? URL.createObjectURL(file) : null;
}

function clearServiceImage(): void {
    revokeObjectUrl(servicePreview.value);
    servicePreview.value = null;
    serviceForm.image = null;
    serviceForm.remove_image = true;
    if (serviceFileInput.value) serviceFileInput.value.value = '';
}

function clearCategoryImage(): void {
    revokeObjectUrl(categoryPreview.value);
    categoryPreview.value = null;
    categoryForm.image = null;
    categoryForm.remove_image = true;
    if (categoryFileInput.value) categoryFileInput.value.value = '';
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
        serviceForm
            .transform((data) => ({ ...data, _method: 'put' }))
            .post(`/admin/services/${editing.value.id}`, {
                ...done,
                forceFormData: true,
            });
    } else {
        serviceForm.post('/admin/services', { ...done, forceFormData: true });
    }
}

function saveCategory(): void {
    if (editing.value) {
        categoryForm
            .transform((data) => ({ ...data, _method: 'put' }))
            .post(`/admin/categories/${editing.value.id}`, {
                ...done,
                forceFormData: true,
            });
    } else {
        categoryForm.post('/admin/categories', {
            ...done,
            forceFormData: true,
        });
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
    <MarketplaceLayout :title="$t('Catalogue')">
        <h1 class="hs-h1">{{ $t('Catalogue') }}</h1>
        <p class="hs-muted mt-1 text-sm">
            {{
                $t(
                    'Items are deactivated, not deleted, so past orders stay intact. Price changes never alter existing orders.',
                )
            }}
        </p>

        <nav class="hs-nav mt-4" :aria-label="$t('Catalogue sections')">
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
                                <th>{{ $t('Service') }}</th>
                                <th>{{ $t('Price') }}</th>
                                <th>{{ $t('Visit fee') }}</th>
                                <th>{{ $t('Status') }}</th>
                                <th>
                                    <span class="sr-only">{{
                                        $t('Actions')
                                    }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in services" :key="s.id">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="h-10 w-10 shrink-0 overflow-hidden rounded-md border border-[var(--hs-line)]"
                                        >
                                            <MediaThumb
                                                :src="s.image_url"
                                                :alt="s.name"
                                                aspect="square"
                                            />
                                        </div>
                                        <div>
                                            {{ s.name }}
                                            <span class="hs-muted block text-xs"
                                                >{{ s.category?.name }} ·
                                                {{
                                                    s.estimated_duration_minutes
                                                }}
                                                {{ $t('min') }}</span
                                            >
                                        </div>
                                    </div>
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
                                        {{ $t('Edit') }}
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
                    :label="$t('Category')"
                    for-id="s-cat"
                    :error="serviceForm.errors.category_id"
                >
                    <select
                        id="s-cat"
                        v-model="serviceForm.category_id"
                        class="hs-input"
                    >
                        <option :value="null" disabled>
                            {{ $t('Choose a category') }}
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
                    :label="$t('Name')"
                    for-id="s-name"
                    :error="serviceForm.errors.name"
                    ><input
                        id="s-name"
                        v-model="serviceForm.name"
                        class="hs-input"
                        maxlength="160"
                /></Field>
                <Field
                    :label="$t('Description')"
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
                        :label="$t('Price')"
                        for-id="s-price"
                        :error="serviceForm.errors.base_price"
                        ><input
                            id="s-price"
                            v-model="serviceForm.base_price"
                            class="hs-input"
                            inputmode="decimal"
                    /></Field>
                    <Field
                        :label="$t('Visiting fee')"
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
                    :label="$t('Duration (minutes)')"
                    for-id="s-dur"
                    :error="serviceForm.errors.estimated_duration_minutes"
                    ><input
                        id="s-dur"
                        v-model.number="serviceForm.estimated_duration_minutes"
                        type="number"
                        min="1"
                        class="hs-input"
                /></Field>
                <Field
                    :label="$t('Service photo (optional)')"
                    for-id="s-img"
                    :error="serviceForm.errors.image"
                    hint="JPG, PNG, or WebP up to 2 MB."
                >
                    <div
                        v-if="servicePreview"
                        class="mb-2 overflow-hidden rounded-lg border border-[var(--hs-line)]"
                    >
                        <img
                            :src="servicePreview"
                            :alt="$t('Service preview')"
                            class="aspect-[4/3] w-full object-cover"
                        />
                    </div>
                    <input
                        id="s-img"
                        ref="serviceFileInput"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="hs-input"
                        @change="onServiceFile"
                    />
                    <button
                        v-if="servicePreview"
                        type="button"
                        class="hs-link mt-1 text-xs"
                        @click="clearServiceImage"
                    >
                        {{ $t('Remove photo') }}
                    </button>
                </Field>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="serviceForm.is_active" type="checkbox" />
                    {{ $t('Active (customers can book it)') }}</label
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
                        {{ $t('Cancel') }}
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
                                <th>{{ $t('Category') }}</th>
                                <th>{{ $t('Order') }}</th>
                                <th>{{ $t('Status') }}</th>
                                <th>
                                    <span class="sr-only">{{
                                        $t('Actions')
                                    }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in categories" :key="c.id">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="h-10 w-10 shrink-0 overflow-hidden rounded-md border border-[var(--hs-line)]"
                                        >
                                            <MediaThumb
                                                :src="c.image_url"
                                                :alt="c.name"
                                                :category-slug="c.slug"
                                                aspect="square"
                                            />
                                        </div>
                                        <div>
                                            {{ c.name }}
                                            <span
                                                class="hs-muted block text-xs"
                                                >{{ c.slug }}</span
                                            >
                                        </div>
                                    </div>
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
                                        {{ $t('Edit') }}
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
                    :label="$t('Name')"
                    for-id="c-name"
                    :error="categoryForm.errors.name"
                    ><input
                        id="c-name"
                        v-model="categoryForm.name"
                        class="hs-input"
                        maxlength="120"
                /></Field>
                <Field
                    :label="$t('Description')"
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
                    :label="$t('Sort order')"
                    for-id="c-sort"
                    :error="categoryForm.errors.sort_order"
                    ><input
                        id="c-sort"
                        v-model.number="categoryForm.sort_order"
                        type="number"
                        class="hs-input"
                /></Field>
                <Field
                    :label="$t('Category photo (optional)')"
                    for-id="c-img"
                    :error="categoryForm.errors.image"
                    hint="JPG, PNG, or WebP up to 2 MB."
                >
                    <div
                        v-if="categoryPreview"
                        class="mb-2 overflow-hidden rounded-lg border border-[var(--hs-line)]"
                    >
                        <img
                            :src="categoryPreview"
                            :alt="$t('Category preview')"
                            class="aspect-[4/3] w-full object-cover"
                        />
                    </div>
                    <input
                        id="c-img"
                        ref="categoryFileInput"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="hs-input"
                        @change="onCategoryFile"
                    />
                    <button
                        v-if="categoryPreview"
                        type="button"
                        class="hs-link mt-1 text-xs"
                        @click="clearCategoryImage"
                    >
                        {{ $t('Remove photo') }}
                    </button>
                </Field>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="categoryForm.is_active" type="checkbox" />
                    {{ $t('Active (shown to customers)') }}</label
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
                        {{ $t('Cancel') }}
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
                                <th>{{ $t('Area') }}</th>
                                <th>{{ $t('Code') }}</th>
                                <th>{{ $t('Status') }}</th>
                                <th>
                                    <span class="sr-only">{{
                                        $t('Actions')
                                    }}</span>
                                </th>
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
                                        {{ $t('Edit') }}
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
                    :label="$t('Name')"
                    for-id="a-name"
                    :error="areaForm.errors.name"
                    ><input
                        id="a-name"
                        v-model="areaForm.name"
                        class="hs-input"
                        maxlength="120"
                /></Field>
                <Field
                    :label="$t('Code')"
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
                    :label="$t('City')"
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
                    {{ $t('Active (customers can book here)') }}</label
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
                        {{ $t('Cancel') }}
                    </button>
                </div>
            </form>
        </div>
    </MarketplaceLayout>
</template>
