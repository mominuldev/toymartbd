import { configure } from '@testing-library/react';
import { loadLocale } from '@/i18n/I18nProvider';

// AUDIT F-5: under CPU contention (a shared 2-vCPU CI runner, or a parallel local run) the
// default 1 s for findBy*/waitFor timed out 28 of 1,013 tests that pass on an idle machine.
// 3 s still fails fast on a real regression.
configure({ asyncUtilTimeout: 3000 });

// The Bangla catalog is a lazily loaded chunk in the app (AUDIT F-3). Tests render Bangla
// synchronously, as the app does once main.tsx has loaded it before the first render.
await loadLocale('bn');
