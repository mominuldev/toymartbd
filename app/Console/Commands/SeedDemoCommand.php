<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Requests\Admin\Staff\StoreStaffRequest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Seeds a deployed host with the demo catalogue and CMS (owner requests 2026-11-18, narrowed
 * 2026-12-21): run it over SSH on Hostinger. It runs DatabaseSeeder with `demo.live_seed` on —
 * reference data, the owner login (mominulfed@gmail.com), categories, brands, products with
 * images and opening stock, the home page, static pages, blog, banners, menus, testimonials
 * and SEO. No staff, customers, orders, sales, purchasing, finance, marketing, reviews or
 * inbox. Refused when any order exists. Every live setting is snapshotted to
 * storage/app/backups/ and restored afterwards.
 *
 * The owner login gets the password typed at a hidden prompt, never the factory "password":
 * a known password on an internet-facing host is a back door. Interactive only, like
 * toymart:owner:create, so the password never lands in shell history.
 */
#[Signature('toymart:demo:seed {--no-images : Skip the product photos (if the host\'s GD cannot encode WebP/AVIF)}')]
#[Description('Seed this host with the demo catalogue and CMS content; live settings kept.')]
final class SeedDemoCommand extends Command
{
    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->components->error('Run this in an interactive terminal: the demo password is only read from a hidden prompt.');

            return self::FAILURE;
        }

        $env = (string) app()->environment();
        $this->components->warn("This fills the {$env} database with the demo catalogue (products, categories, brands, opening stock) and CMS content, plus the owner login. No customers, orders, sales or finance.");
        if (! $this->confirm('Seed the demo catalogue and content here?')) {
            return self::FAILURE;
        }

        $password = (string) $this->secret('Password for the owner login (min '.StoreStaffRequest::PASSWORD_MIN.' characters)');
        if (mb_strlen($password) < StoreStaffRequest::PASSWORD_MIN || $password !== (string) $this->secret('Confirm password')) {
            $this->components->error('Passwords must match and be at least '.StoreStaffRequest::PASSWORD_MIN.' characters.');

            return self::FAILURE;
        }

        config([
            'demo.live_seed' => true,
            'demo.password' => $password,
            'media.demo_seed_images' => ! $this->option('no-images'),
        ]);

        $status = $this->call('db:seed', ['--force' => true]);

        if ($status === self::SUCCESS) {
            $this->components->info('Done. Sign in as mominulfed@gmail.com (owner) with the password you typed.');
            $this->line('Then run: php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache');
        }

        return $status;
    }
}
