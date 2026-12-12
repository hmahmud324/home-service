import bengaliMessages from '../../../lang/bn.json';
import { ref } from 'vue';

type SupportedLocale = 'en' | 'bn';

const translations = bengaliMessages as Record<string, string>;
const activeLocale = ref<SupportedLocale>('en');

export function setActiveLocale(locale: unknown): void {
    activeLocale.value = locale === 'bn' ? 'bn' : 'en';
}

export function getActiveLocale(): SupportedLocale {
    return activeLocale.value;
}

export function translate(
    key: string,
    replacements: Record<string, string | number> = {},
): string {
    let message =
        activeLocale.value === 'bn' ? (translations[key] ?? key) : key;

    for (const [name, value] of Object.entries(replacements)) {
        message = message.replaceAll(`:${name}`, String(value));
    }

    return message;
}
