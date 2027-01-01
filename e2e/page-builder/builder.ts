import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, type BrowserContext, type FrameLocator, type Locator, type Page } from '@playwright/test';

export const API = `http://localhost:${process.env.PB_API_PORT ?? 8125}`;
export const SHOP = `http://localhost:${process.env.PB_STOREFRONT_PORT ?? 3825}`;
export const OWNER = 'mominulfed@gmail.com';
/** DemoStaffSeeder: may change content. */
export const EDITOR = 'content_editor@toymart.test';
/** The storefront's invisible field marks (lib/content/canvas/marks.ts). */
export const MARKS = /[\u2060-\u2064\u200b\ufeff]/;

export interface Block {
    uuid: string;
    type: string;
    label: string | null;
    content: Record<string, any>; // eslint-disable-line @typescript-eslint/no-explicit-any
    is_enabled: boolean;
    show_en: boolean;
    show_bn: boolean;
    show_mobile: boolean;
    show_desktop: boolean;
    starts_at: string | null;
    ends_at: string | null;
}
export interface Draft {
    lock_version: number;
    blocks: Block[];
    live: { id: number; version: number } | null;
    schedule: { publish_at: string } | null;
    schedule_failure: { reason: string } | null;
    has_unpublished_changes: boolean;
}

export interface Layout {
    name: string;
    base: string;
    url: string;
    /** Path on the storefront, English without its prefix. */
    path: string;
}
export const HOME: Layout = { name: 'home', base: '/content/home', url: '/admin/store/home', path: '/' };
/** Seeded by StaticPagesSeeder in this order. */
export const pageLayout = (id: number, slug: string): Layout => ({ name: slug, base: `/content/pages/${id}/layout`, url: `/admin/store/pages/${id}/build`, path: `/${slug}` });
export const DELIVERY = pageLayout(3, 'delivery-policy');
export const RETURNS = pageLayout(4, 'returns-policy');

export const artisan = (...args: string[]): string => {
    const script = path.join(path.dirname(fileURLToPath(import.meta.url)), 'artisan.sh');
    try {
        return execFileSync('sh', [script, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
    } catch (error) {
        return String((error as { stdout?: string }).stdout ?? ''); // a command may fail on purpose
    }
};

/** A tab that vanished without letting go (the one before this test) holds its page for 90 seconds. */
export const dropLocks = (): void => void artisan('tinker', "--execute=DB::table('cms_layout_drafts')->update(['locked_by' => null, 'lock_token' => null, 'locked_until' => null]);");

/** Signs in through the API, as the sign-in form does. */
export async function signIn(context: BrowserContext, email = OWNER): Promise<void> {
    await context.request.get(`${API}/sanctum/csrf-cookie`);
    const answer = await send(context, 'POST', '/auth/login', { email, password: 'password' });
    expect(answer.ok(), `sign in as ${email}: ${answer.status()}`).toBe(true);
}

export async function send(context: BrowserContext, method: string, url: string, data?: object) {
    const token = (await context.cookies(API)).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
    return context.request.fetch(`${API}/api/v1/admin${url}`, {
        method,
        data,
        headers: { Accept: 'application/json', Origin: API, Referer: `${API}/admin`, 'X-XSRF-TOKEN': decodeURIComponent(token) },
    });
}

export async function readDraft(context: BrowserContext, layout: Layout): Promise<Draft> {
    const answer = await send(context, 'GET', layout.base);
    expect(answer.status()).toBe(200);
    const body = (await answer.json()) as { data?: Draft } & Draft;
    return body.data ?? body;
}

/** Replaces the draft behind the editor's back. */
export async function writeDraft(context: BrowserContext, layout: Layout, blocks: Block[]): Promise<Draft> {
    const { lock_version } = await readDraft(context, layout);
    const answer = await send(context, 'PUT', `${layout.base}/draft`, { lock_version, blocks });
    expect(answer.status(), await answer.text()).toBe(200);
    return readDraft(context, layout);
}

/** Puts back the sections the seeder published (version 1), whatever an interrupted test left. */
export async function restoreSeed(context: BrowserContext, layout: Layout): Promise<Draft> {
    const placement = layout === HOME ? 'home' : `page:${/pages\/(\d+)/.exec(layout.base)![1]}`;
    const json = artisan('tinker', `--execute=echo DB::table('cms_layout_versions')->where('placement', '${placement}')->where('version', 1)->value('blocks');`);
    return writeDraft(context, layout, JSON.parse(json.slice(json.indexOf('['), json.lastIndexOf(']') + 1)) as Block[]);
}

export const block = (type: string, content: object, extra: Partial<Block> = {}): Block => ({
    uuid: crypto.randomUUID(),
    type,
    label: null,
    content: content as Block['content'],
    is_enabled: true,
    show_en: true,
    show_bn: true,
    show_mobile: true,
    show_desktop: true,
    starts_at: null,
    ends_at: null,
    ...extra,
});

/** A small page whose every text is known: a band, questions, tiles and formatted text. */
export function sample(): { band: Block; faq: Block; why: Block; text: Block; all: Block[] } {
    const band = block('cta_band', {
        title: 'Talk to us', title_bn: 'আমাদের সাথে কথা বলুন', body: 'We answer every day.', body_bn: 'আমরা প্রতিদিন উত্তর দিই।',
        primary_label: 'Contact us', primary_label_bn: 'যোগাযোগ করুন', primary_href: '/contact', primary_icon: null,
        secondary_label: null, secondary_label_bn: null, secondary_href: null, secondary_icon: null, tone: 'mint',
    });
    const faq = block('faq', {
        title: 'Common questions', title_bn: 'সাধারণ প্রশ্ন', icon: null,
        items: [{ question: 'Is it safe?', question_bn: 'এটা কি নিরাপদ?', answer: 'Yes.', answer_bn: 'হ্যাঁ।' }],
    });
    // No Bangla on purpose: the Bangla page shows the English text.
    const why = block('numbered_cards', {
        title: 'How to order', title_bn: null,
        items: [{ title: 'Choose a toy', title_bn: null, body: 'Any toy.', body_bn: null }, { title: 'Pay on delivery', title_bn: null, body: 'In cash.', body_bn: null }],
    });
    const text = block('rich_text', { html: '<h3>Our promise</h3><p>Real toys only.</p>', html_bn: '<h3>আমাদের কথা</h3><p>শুধু আসল খেলনা।</p>' });
    return { band, faq, why, text, all: [band, faq, why, text] };
}

/** What the browser complained about, in the admin and in the frame. */
export function watch(page: Page): string[] {
    const found: string[] = [];
    page.on('console', (message) => (message.type() === 'error' || message.type() === 'warning') && found.push(`${message.type()}: ${message.text()} @ ${message.location().url}`));
    page.on('pageerror', (error) => found.push(`pageerror: ${error.message}`));
    return found;
}

export class Builder {
    readonly canvas: FrameLocator;
    constructor(readonly page: Page, readonly layout: Layout) {
        this.canvas = page.frameLocator('main iframe:not([hidden])');
    }

    async open({ language = 'EN' as 'EN' | 'বাং' | null } = {}): Promise<this> {
        await this.page.goto(this.layout.url);
        if (language) await this.language(language);
        await this.ready();
        return this;
    }
    async language(name: 'EN' | 'বাং'): Promise<void> {
        const button = this.page.getByRole('button', { name, exact: true });
        if ((await button.getAttribute('aria-pressed')) !== 'true') await button.click();
        await expect(button).toHaveAttribute('aria-pressed', 'true');
    }
    /** The canvas has its tools. */
    async ready(): Promise<void> {
        await expect(this.canvas.locator('.tm-canvas')).toBeAttached({ timeout: 30_000 });
        await expect(this.canvas.locator('[data-tm-frame][data-kind="selected"]')).toBeAttached();
    }
    section(uuid: string): Locator {
        return this.canvas.locator(`[data-block-id="${uuid}"]`);
    }
    get toolbar(): Locator {
        return this.canvas.getByRole('toolbar');
    }
    tool(action: 'up' | 'down' | 'duplicate' | 'toggle' | 'remove'): Locator {
        return this.canvas.locator(`[data-action="${action}"]`);
    }
    get rows(): Locator {
        return this.page.locator('#sections-panel ol > li');
    }
    /** Chooses a section in the outline. */
    async pick(name: string): Promise<void> {
        await this.rows.filter({ hasText: name }).locator('button.flex-1').click();
    }
    get status(): Locator {
        return this.page.locator('main [aria-live="polite"]').first();
    }
    async saved(): Promise<void> {
        await expect(this.status).toHaveText(/autosaved|unpublished changes/, { timeout: 20_000 });
    }
    /** The frame has stopped scrolling to the chosen section. */
    async still(): Promise<void> {
        await this.canvas.locator('html').evaluate(async () => {
            for (let last = -1, same = 0; same < 12; ) {
                await new Promise((next) => setTimeout(next, 30));
                same = scrollY === last ? same + 1 : 0;
                last = scrollY;
            }
        });
    }
    /** Clicks in the middle of the frame, clear of the shop's sticky bars. */
    async click(target: Locator): Promise<void> {
        await this.still();
        await target.evaluate((el) => el.scrollIntoView({ block: 'center', behavior: 'instant' }));
        await target.click();
    }
    /** Types over a text on the page. */
    async type(field: Locator, text: string): Promise<void> {
        await this.click(field);
        await expect(this.canvas.locator('[contenteditable]')).toHaveCount(1);
        await this.page.keyboard.press('ControlOrMeta+a');
        await this.page.keyboard.type(text, { delay: 15 });
    }
    async shot(name: string): Promise<void> {
        await shot(this.page, `${this.layout.name}-${name}`);
    }
}

export async function shot(page: Page, name: string): Promise<void> {
    if (process.env.SHOTS_DIR) await page.screenshot({ path: `${process.env.SHOTS_DIR}/${name}.png` });
}
