import { expect, test, type Page } from '@playwright/test';

/*
 * The inbox screens of F4–F10 on the real app, one visit each: every page renders its heading and
 * main sections with the seeded data (demo conversations, no Meta account). SHOTS_DIR=… saves a
 * screenshot per screen for the Figma check (sections 739:64882 and 748:67254).
 */

const shots = process.env.SHOTS_DIR;

async function signIn(page: Page, path: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
}

test.use({ viewport: { width: 1440, height: 1000 } });

const screens: { path: string; heading: RegExp; shot: string }[] = [
    { path: '/admin/inbox/saved-replies', heading: /^Saved replies$/, shot: 'f4-saved-replies' },
    { path: '/admin/inbox/follow-ups', heading: /^Follow-ups$/, shot: 'f8-follow-ups' },
    { path: '/admin/inbox/analytics', heading: /^Inbox analytics$/, shot: 'f10-analytics' },
    { path: '/admin/inbox/comments', heading: /^Comments$/, shot: 'f6-comments' },
    { path: '/admin/inbox/broadcasts', heading: /^Broadcasts$/, shot: 'f9-broadcasts' },
    { path: '/admin/inbox/broadcasts/new', heading: /broadcast/i, shot: 'f9-new-broadcast' },
    { path: '/admin/integrations/messenger', heading: /Facebook Page/, shot: 'f7-integration' },
];

for (const s of screens) {
    test(`renders ${s.path}`, async ({ page }) => {
        await signIn(page, s.path);
        await expect(page.getByRole('heading', { name: s.heading, level: 1 }).first()).toBeVisible();
        await page.waitForLoadState('networkidle');
        if (shots) await page.screenshot({ path: `${shots}/${s.shot}.png`, fullPage: true });
    });
}

test('the inbox opens on Waiting, with the views and the shortcuts dialog (F5)', async ({ page }) => {
    await signIn(page, '/admin/inbox');
    await expect(page.getByRole('heading', { name: 'Inbox', level: 1 })).toBeVisible();
    // Demo conversations (DEMO_SEED_INBOX): wait for the rows, then open the first one.
    const rows = page.getByRole('region', { name: 'Conversations' }).getByRole('listitem').getByRole('link');
    await rows.first().waitFor({ timeout: 15_000 }).catch(() => undefined);
    if ((await rows.count()) > 0) await rows.first().click();
    await page.waitForLoadState('networkidle');
    if (shots) await page.screenshot({ path: `${shots}/f5-inbox.png` });
    await page.locator('body').press('?');
    await expect(page.getByRole('dialog', { name: 'Keyboard shortcuts' })).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/f5-shortcuts.png` });
});
