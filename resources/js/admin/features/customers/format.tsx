import { TakaAmount } from '@/components/ui/TakaAmount';
import { TAKA, formatCount, formatMoney, takaText } from '@/lib/money';

/* Money and counts: the admin's one formatter (lakh grouping, owner decision 2026-11-16). */
export { TAKA, formatMoney, takaText };

/** A taka amount as Figma sets it: the sign in the currency face, figures in the surrounding style. */
export function Taka({ amount, signClass = 't-admin-currency-num' }: { amount: string; signClass?: string }) {
    return (
        <span className="tabular whitespace-nowrap">
            <TakaAmount amount={amount} signClass={signClass} />
        </span>
    );
}

/** A count, lakh-grouped with Western digits in both locales (rule 36). */
export const count = formatCount;

/** A server percentage string ("66.67") as "66.67%"; trailing zeros dropped ("100.00" → "100%"). */
export function percentText(value: string): string {
    const [whole = '0', fraction = ''] = value.split('.');
    const trimmed = fraction.replace(/0+$/, '');
    return `${whole}${trimmed ? `.${trimmed}` : ''}%`;
}

const tag = (locale: string) => (locale === 'bn' ? 'bn-BD' : 'en-GB');
const latn = { timeZone: 'Asia/Dhaka', numberingSystem: 'latn' } as const;

/** "12 Mar" — a birthday (month + day, no year), Western digits (rule 36). 29 Feb formats in any locale. */
export const dayMonth = (month: number, day: number, locale: string): string =>
    new Intl.DateTimeFormat(tag(locale), { timeZone: 'UTC', numberingSystem: 'latn', day: '2-digit', month: 'short' }).format(new Date(Date.UTC(2000, month - 1, day)));

/** "March" / "মার্চ" — a month name for the birthday picker. */
export const monthName = (month: number, locale: string): string => new Intl.DateTimeFormat(tag(locale), { timeZone: 'UTC', month: 'long' }).format(new Date(Date.UTC(2000, month - 1, 1)));

/** "02 Nov" — a Dhaka day, Western digits (rules 11, 36). */
export const dhakaDay = (iso: string, locale: string): string => new Intl.DateTimeFormat(tag(locale), { ...latn, day: '2-digit', month: 'short' }).format(new Date(iso));

/** "12 Feb 2026". */
export const dhakaDayYear = (iso: string, locale: string): string => new Intl.DateTimeFormat(tag(locale), { ...latn, day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(iso));

/** "04 Nov, 9:27 am". */
export const dhakaDayTime = (iso: string, locale: string): string =>
    new Intl.DateTimeFormat(tag(locale), { ...latn, day: '2-digit', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date(iso));

/** "2026-10" → "Oct 2026" (a calendar month the server already bucketed in Dhaka time). */
export const monthLabel = (month: string, locale: string): string =>
    new Intl.DateTimeFormat(tag(locale), { timeZone: 'UTC', numberingSystem: 'latn', month: 'short', year: 'numeric' }).format(new Date(`${month}-01T00:00:00Z`));

/** "04 Nov 2026, 9:27 am" — a Dhaka moment with its year (consent provenance). */
export const dhakaMoment = (iso: string, locale: string): string =>
    new Intl.DateTimeFormat(tag(locale), { ...latn, day: '2-digit', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date(iso));

/** "1990-05-04" → "04 May 1990": a calendar date with no time or zone (a birth date), never shifted. */
export const calendarDay = (date: string, locale: string): string =>
    new Intl.DateTimeFormat(tag(locale), { timeZone: 'UTC', numberingSystem: 'latn', day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(`${date}T00:00:00Z`));

/** A Dhaka calendar date (YYYY-MM-DD) `daysBack` days before today — filters are Dhaka dates (rule 11). */
export function dhakaDate(daysBack: number, now: Date = new Date()): string {
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
    const day = new Date(`${today}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() - daysBack);
    return day.toISOString().slice(0, 10);
}

/** Two initials from a name; works for Latin and Bangla names. */
export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    const letters = parts.length > 1 ? [parts[0], parts[parts.length - 1]] : parts;
    return letters.map((part) => Array.from(part ?? '')[0] ?? '').join('').toUpperCase();
}

/* ── Customer details: phone display and quick-action links (rule 20 — only for a full E.164 number). ── */

/** "+8801711258482" → "01711258482", the way staff read a Bangladeshi number. Anything else is returned as is. */
export function localPhone(phone: string): string {
    return /^\+8801\d{9}$/.test(phone) ? `0${phone.slice(4)}` : phone;
}

/** "+8801711258482" → "01711•••482": the profile hides a number it may show until staff press Show. */
export function hiddenPhone(phone: string): string {
    const local = localPhone(phone);
    return /^01\d{9}$/.test(local) ? `${local.slice(0, 5)}•••${local.slice(-3)}` : local;
}

/** "f***@gmail.com" — the same shape the server masks with, for an address the viewer may reveal. */
export function hiddenEmail(email: string): string {
    const at = email.lastIndexOf('@');
    return at <= 0 ? '***' : `${Array.from(email)[0] ?? ''}***${email.slice(at)}`;
}

/** `tel:` and `https://wa.me/` targets for a full E.164 number; null for a masked one. */
export function callLink(phone: string): string | null {
    return /^\+\d{8,15}$/.test(phone) ? `tel:${phone}` : null;
}

export function whatsAppLink(phone: string): string | null {
    return /^\+\d{8,15}$/.test(phone) ? `https://wa.me/${phone.slice(1)}` : null;
}

/**
 * When an activity line happened, as the design writes it: "1 hour ago" within a day, "28 Nov,
 * 10:02 am" within a month, "05 Sep" this year, "05 Sep 2025" before. Dhaka time, Western digits.
 */
export function activityTime(iso: string, locale: string, now: Date = new Date()): string {
    const at = new Date(iso);
    const minutes = Math.round((now.getTime() - at.getTime()) / 60000);
    if (minutes >= 0 && minutes < 24 * 60) {
        const rtf = new Intl.RelativeTimeFormat(`${tag(locale)}-u-nu-latn`, { numeric: 'auto' });
        return minutes < 60 ? rtf.format(-Math.max(1, minutes), 'minute') : rtf.format(-Math.round(minutes / 60), 'hour');
    }
    if (minutes >= 0 && minutes < 30 * 24 * 60) return dhakaDayTime(iso, locale);
    const year = (d: Date) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka', year: 'numeric' }).format(d);
    return year(at) === year(now) ? dhakaDay(iso, locale) : dhakaDayYear(iso, locale);
}
