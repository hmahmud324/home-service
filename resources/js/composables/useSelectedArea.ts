import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import type { AreaOption, SharedProps } from '@/types/marketplace';

const STORAGE_KEY = 'karigor:selected-area';
const LEGACY_STORAGE_KEY = 'karigori:selected-area';
const selectedAreaName = ref<string | null>(null);
let initialized = false;

/** Keeps the user's chosen Dhaka neighborhood synced across header, hero, and catalogue views. */
export function useSelectedArea() {
    const page = usePage();
    const areas = computed<AreaOption[]>(
        () => (page.props as unknown as SharedProps).marketplace?.areas ?? [],
    );

    onMounted(() => {
        if (initialized) {
            return;
        }
        initialized = true;
        try {
            let saved = window.localStorage.getItem(STORAGE_KEY);
            if (!saved) {
                saved = window.localStorage.getItem(LEGACY_STORAGE_KEY);
                if (saved) {
                    window.localStorage.setItem(STORAGE_KEY, saved);
                    window.localStorage.removeItem(LEGACY_STORAGE_KEY);
                }
            }
            if (saved) {
                selectedAreaName.value = saved;
            }
        } catch {
            // Storage may be unavailable in restricted contexts.
        }
    });

    const currentArea = computed<AreaOption | null>(() => {
        if (areas.value.length === 0) {
            return null;
        }

        return (
            areas.value.find((a) => a.name === selectedAreaName.value) ??
            areas.value[0]
        );
    });

    function selectArea(name: string): void {
        selectedAreaName.value = name;
        try {
            window.localStorage.setItem(STORAGE_KEY, name);
        } catch {
            // Ignore storage write errors.
        }
    }

    return {
        areas,
        currentArea,
        selectArea,
    };
}
