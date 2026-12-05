<?php

declare(strict_types=1);

namespace App\Domain\Seo\Services;

use App\Domain\Seo\Contracts\SeoSubject;
use App\Domain\Seo\Models\SeoMeta;

/**
 * `/llms.txt` (llmstxt.org; docs/api/seo.md §5a): a Markdown summary of the shop for AI agents,
 * linking its key pages. Built per request from the same SEO subjects as the sitemap and held
 * to the same rule ({@see SeoDocuments::inSitemap()}), so it never links a page that is not
 * live, is noindex, excluded, canonicalised elsewhere or blocked by robots.txt.
 *
 * Links are English (`/en/...`): agents read it in English; the Bangla twin of every URL is the
 * same path without the prefix, which the header says. Products are not listed one by one —
 * there can be thousands, and the sitemap already lists them.
 */
final class LlmsTxt
{
    /** At most this many links per section; the sitemap carries the rest. */
    public const int SECTION_LIMIT = 40;

    /** Partition (the path's first segment) → section heading, in output order. */
    private const array SECTIONS = [
        'categories' => 'Categories',
        'brands' => 'Brands',
        'guides' => 'Buying guides',
        'blog' => 'Blog',
        'pages' => 'About the shop',
    ];

    public function __construct(private readonly SeoSubjects $subjects, private readonly SeoDocuments $documents) {}

    public function render(): string
    {
        $home = null;
        /** @var array<string, list<array{0: SeoSubject, 1: string}>> $sections */
        $sections = [];

        foreach ($this->subjects->all() as $type => $provider) {
            $metas = SeoMeta::query()->where('seoable_type', $type)->get()->keyBy('seoable_id');
            foreach ($provider->live() as $subject) {
                /** @var SeoMeta|null $meta */
                $meta = $metas->get($subject->id);
                if (! $this->documents->inSitemap($subject, $meta)) {
                    continue;
                }
                $description = $this->documents->effective($subject, $meta)['en']['description'];
                if ($subject->path === '/') {
                    $home = $description;

                    continue;
                }
                $partition = SitemapBuilder::partition($subject->path);
                if (isset(self::SECTIONS[$partition])) {
                    $sections[$partition][] = [$subject, $description];
                }
            }
        }

        $site = SiteTitle::siteName();
        $lines = ['# '.$site, ''];
        if ($home !== null && trim($home) !== '') {
            $lines[] = '> '.self::oneLine($home);
            $lines[] = '';
        }
        $lines[] = "{$site} is an online shop in Bangladesh for children's toys and educational products. "
            .'The site is in Bangla at the root ('.SiteUrl::localized('/', 'bn').') and in English under /en/. '
            .'The links below are the English pages; drop the /en prefix for the Bangla version of any of them.';
        $lines[] = '';

        $lines[] = '## Shop';
        $lines[] = '';
        $lines[] = self::link('All toys', '/toys', 'Every product in the catalogue.');
        $lines[] = self::link('Categories', '/categories', 'All toy categories.');
        $lines[] = self::link('Brands', '/brands', 'All brands we stock.');
        $lines[] = self::link('Flash sale', '/flash-sale', 'Time-limited offers currently running.');
        $lines[] = '';

        foreach (self::SECTIONS as $partition => $heading) {
            $entries = $sections[$partition] ?? [];
            if ($entries === []) {
                continue;
            }
            // Newest first, so a capped section keeps the fresh pages.
            usort($entries, static fn (array $a, array $b): int => ($b[0]->updatedAt?->getTimestamp() ?? 0) <=> ($a[0]->updatedAt?->getTimestamp() ?? 0));
            $lines[] = '## '.$heading;
            $lines[] = '';
            foreach (array_slice($entries, 0, self::SECTION_LIMIT) as [$subject, $description]) {
                $lines[] = self::link($subject->name, $subject->path, $description);
            }
            $lines[] = '';
        }

        $lines[] = '## Help';
        $lines[] = '';
        $lines[] = self::link('Track an order', '/track', 'Order status by order number and phone number.');
        $lines[] = self::link('Delivery charges', '/delivery-charge', 'Delivery charge and time by area.');
        $lines[] = '';

        $lines[] = '## Optional';
        $lines[] = '';
        $lines[] = '- [Sitemap]('.RobotsTxt::sitemapUrl().'): every indexable page, products included, in both languages.';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private static function link(string $title, string $path, ?string $description): string
    {
        $line = '- ['.self::escape(self::oneLine($title)).']('.SiteUrl::localized($path, 'en').')';
        $description = $description === null ? '' : self::oneLine($description);

        return $description === '' ? $line : $line.': '.$description;
    }

    /** Collapse whitespace and newlines: a Markdown list item is one line. */
    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    }

    private static function escape(string $text): string
    {
        return str_replace(['[', ']'], ['\\[', '\\]'], $text);
    }
}
