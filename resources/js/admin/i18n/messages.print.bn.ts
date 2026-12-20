// Bangla half of messages.print.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { printEn } from './messages.print';

export const printBn: Record<keyof typeof printEn, string> = {
    'print.tabs.label': 'প্রিন্ট করা কাগজ',
    'print.tab.invoice': 'A4 ইনভয়েস',
    'print.tab.receipt': 'থার্মাল রসিদ',
    'print.tab.labels': 'বারকোড লেবেল',
};
