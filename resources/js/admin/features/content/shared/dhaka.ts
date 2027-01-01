export { fromDhakaInput, toDhakaInput } from '@/lib/dhaka';

/** "15 Dec 2026, 18:00" in Dhaka time, Western digits in both locales (rule 36). */
export function formatDhakaDateTime(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', {
        timeZone: 'Asia/Dhaka',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        numberingSystem: 'latn',
    }).format(new Date(iso));
}

/** "08 Nov" in Dhaka time. */
export function formatDhakaDayMonth(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', {
        timeZone: 'Asia/Dhaka',
        day: '2-digit',
        month: 'short',
        numberingSystem: 'latn',
    }).format(new Date(iso));
}

/** Compare two schedule inputs (both Dhaka): true when `end` is not after `start`. */
export function endsBeforeStart(start: string, end: string): boolean {
    return start.trim() !== '' && end.trim() !== '' && end <= start;
}
