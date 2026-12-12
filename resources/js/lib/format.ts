/** Display-only helpers. Amounts are decimal strings from the server; never calculate money in the browser. */
import { getActiveLocale, translate } from '@/lib/i18n';

export function formatMoney(
    amount: string | number | null | undefined,
    currency = 'BDT',
): string {
    const value = Number(amount ?? 0);

    try {
        return new Intl.NumberFormat(
            getActiveLocale() === 'bn' ? 'bn-BD' : 'en-BD',
            {
                style: 'currency',
                currency,
                maximumFractionDigits: 2,
            },
        ).format(value);
    } catch {
        return `${currency} ${value.toFixed(2)}`;
    }
}

/** "2026-12-01" -> "Tue, 1 Dec 2026" (no timezone shifting: it is a calendar date). */
export function formatDate(isoDate: string | null | undefined): string {
    if (!isoDate) return '';
    const [y, m, d] = isoDate.slice(0, 10).split('-').map(Number);

    return new Date(y, m - 1, d).toLocaleDateString(
        getActiveLocale() === 'bn' ? 'bn-BD' : 'en-GB',
        {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        },
    );
}

/** ISO timestamp -> local time in the marketplace's timezone. */
export function formatDateTime(
    iso: string | null | undefined,
    timeZone = 'Asia/Dhaka',
): string {
    if (!iso) return '';

    return new Date(iso).toLocaleString(
        getActiveLocale() === 'bn' ? 'bn-BD' : 'en-GB',
        {
            timeZone,
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        },
    );
}

export function humanize(value: string): string {
    const text = value.replace(/_/g, ' ');

    return translate(text.charAt(0).toUpperCase() + text.slice(1));
}

export function formatDuration(minutes: number): string {
    if (minutes < 60) {
        return translate(':minutes min', { minutes });
    }

    const h = Math.floor(minutes / 60);
    const m = minutes % 60;

    return m === 0
        ? translate(':hours h', { hours: h })
        : translate(':hours h :minutes min', { hours: h, minutes: m });
}
