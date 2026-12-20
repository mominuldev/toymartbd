<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Product;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Actions\SendReviewRequests;
use App\Domain\Notification\Actions\SetNotificationPreference;
use App\Domain\Notification\Contracts\SmsGateway;
use App\Domain\Notification\DTOs\SmsResult;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\ShortLinkPurpose;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Models\ShortLink;
use App\Domain\Notification\Services\SmsLinkShortener;
use App\Domain\Notification\Services\TemplateMeasurer;
use App\Domain\Notification\Support\ShortLinkBase;
use App\Domain\Notification\Support\SmsSegments;
use App\Domain\Notification\Support\TemplateCatalog;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Events\OrderPlaced;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderItem;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
 * SMS short links (docs/api/short-links.md, rule 39): every storefront URL in an outbound SMS
 * goes out as `tmbd.co/{code}`, resolved by the API with a counted 302. A short link never
 * stands in for the order number + phone check (rule 22) and logs no PII (rule 20).
 */

final class ShortLinkRecordingSms implements SmsGateway
{
    /** @var list<array{to: string, body: string, template: string}> */
    public array $sent = [];

    public function send(string $e164Phone, string $body, string $template): SmsResult
    {
        $this->sent[] = ['to' => $e164Phone, 'body' => $body, 'template' => $template];

        return SmsResult::accepted('sl-'.count($this->sent), SmsSegments::count($body), Money::of('0.26'));
    }
}

function shortLinkSms(): ShortLinkRecordingSms
{
    $fake = new ShortLinkRecordingSms;
    app()->bind(App\Domain\Notification\Drivers\NullSmsGateway::class, fn () => $fake);
    config(['notifications.sms.driver' => 'null', 'notifications.whatsapp.enabled' => false]);

    return $fake;
}

/** The one code in a body, from `tmbd.co/{code}`. */
function shortCodeIn(string $body): string
{
    expect(preg_match('~tmbd\.co/([a-z0-9]+)~', $body, $m))->toBe(1);

    return $m[1];
}

/** Sets NOTIFICATION_SHORT_LINK_BASE's config and registers the routes as a boot with it would. */
function useShortLinkBase(?string $base): void
{
    config(['notifications.short_links.base' => $base]);
    Route::group([], base_path('routes/short_links.php'));
    Route::getRoutes()->refreshNameLookups();
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'services.storefront.url' => 'https://smartjunior.com.bd',
        'services.storefront.revalidate_secret' => '',
    ]);
    useShortLinkBase('tmbd.co'); // the owner has set it; the default (off) has its own tests
});

it('shortens the Bangla review SMS from 3 segments to 2 and the link resolves to the review form', function (): void {
    $sms = shortLinkSms();
    $now = Carbon::parse('2026-11-13 06:00:00'); // 12:00 Dhaka
    $customer = Customer::factory()->create(['name' => 'নুসরাত জাহান', 'preferred_language' => 'bn']);
    $product = Product::factory()->create(['slug' => 'montessori-wooden-rainbow-stacking-puzzle-set']);
    $order = Order::factory()->status(OrderStatus::Delivered)->create(['customer_id' => $customer->id, 'delivered_at' => $now->copy()->subDays(3)->subHour(), 'shipping_phone' => $customer->phone]);
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id]);
    app(SetNotificationPreference::class)->handle($customer->id, NotificationChannel::Sms, NotificationCategory::Marketing, true, 'admin');

    expect(app(SendReviewRequests::class)->handle($now))->toBe(['queued' => 1, 'skipped' => 0]);

    $longUrl = 'https://smartjunior.com.bd/products/montessori-wooden-rainbow-stacking-puzzle-set#reviews';
    $template = NotificationTemplate::for('review.request', NotificationChannel::Sms);
    $before = $template?->render('bn', ['order_number' => $order->refresh()->number, 'review_url' => $longUrl]) ?? '';
    $after = $sms->sent[0]['body'];

    // Before: UCS-2 (Bangla), the 87-character product URL pushes it to 3 × 67. After: 2.
    expect(SmsSegments::encoding($before))->toBe('ucs2')
        ->and(SmsSegments::count($before))->toBe(3)
        ->and(SmsSegments::encoding($after))->toBe('ucs2')
        ->and(SmsSegments::count($after))->toBe(2)
        ->and($after)->not->toContain('https://')
        ->and(NotificationLog::query()->where('template', 'review.request')->sole()->segments)->toBe(2);

    $link = ShortLink::query()->sole();
    expect($link->code)->toBe(shortCodeIn($after))
        ->and($link->purpose)->toBe(ShortLinkPurpose::Review)
        ->and($link->target)->toBe($longUrl)
        ->and($link->expires_at->toDateString())->toBe(now()->addDays(60)->toDateString());

    $this->get('/s/'.$link->code)->assertStatus(302)->assertRedirect($longUrl);
});

it('measures the English review SMS too: GSM-7, 2 segments down to 1 with a long slug', function (): void {
    $template = NotificationTemplate::for('review.request', NotificationChannel::Sms);
    $long = $template?->render('en', ['order_number' => 'TMB-26-00482', 'review_url' => 'https://smartjunior.com.bd/en/products/montessori-wooden-rainbow-stacking-puzzle-set#reviews']) ?? '';
    $short = SmsLinkShortener::preview($long);

    expect(SmsSegments::encoding($long))->toBe('gsm7')
        ->and(SmsSegments::count($long))->toBe(2)
        ->and(SmsSegments::count($short))->toBe(1);
});

it('counts template segments in the admin as sent, with the short link', function (): void {
    $body = TemplateCatalog::find('review.request')['channels']['sms']['body_bn'];
    $measured = app(TemplateMeasurer::class)->measure('review.request', NotificationChannel::Sms, 'bn', $body);

    expect($measured['rendered'])->toContain('tmbd.co/xxxxxxxxxx')->not->toContain('https://')
        ->and($measured['segments'])->toBe(2)
        ->and(ShortLink::query()->count())->toBe(0); // a preview mints nothing
});

it('sends order updates with a tracking short link that only pre-fills the order number (rule 22)', function (): void {
    $sms = shortLinkSms();
    $customer = Customer::factory()->create(['name' => 'নুসরাত জাহান', 'preferred_language' => 'bn']);
    $order = Order::factory()->create(['customer_id' => $customer->id, 'grand_total' => '2450.00', 'due_total' => '2450.00']);
    OrderItem::factory()->create(['order_id' => $order->id]);
    $order->refresh();

    OrderPlaced::dispatch($order->id, $order->customer_id);

    $body = $sms->sent[0]['body'];
    $link = ShortLink::query()->where('code', shortCodeIn($body))->sole();
    $digits = (string) preg_replace('/\D/', '', $order->shipping_phone);
    expect($link->purpose)->toBe(ShortLinkPurpose::Tracking)
        ->and($link->target)->toBe('https://smartjunior.com.bd/track?number='.rawurlencode($order->number).'&code='.$order->tracking_code)
        ->and($link->target)->not->toContain(substr($digits, -4))
        ->and($link->notification_log_id)->toBe(NotificationLog::query()->where('notifiable_id', $order->id)->sole()->id)
        ->and(SmsSegments::count($body))->toBe(2);
});

it('redirects on the short domain, counts the click and logs no code, IP or phone', function (): void {
    $link = ShortLink::query()->create(['code' => ShortLink::generateCode(), 'target' => 'https://smartjunior.com.bd/cart/restore/'.str_repeat('a', 24), 'purpose' => ShortLinkPurpose::CartRecovery, 'expires_at' => now()->addDay()]);
    Log::spy();

    $response = $this->get('http://tmbd.co/'.$link->code);
    $response->assertStatus(302)
        ->assertRedirect('https://smartjunior.com.bd/cart/restore/'.str_repeat('a', 24))
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->getCookies())->toBe([]);

    $this->get('/s/'.strtoupper($link->code))->assertStatus(302); // typed in capitals still works

    $link->refresh();
    expect($link->clicks)->toBe(2)
        ->and($link->first_clicked_at)->not->toBeNull()
        ->and($link->last_clicked_at)->not->toBeNull();

    Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context) use ($link): bool {
        return $message === 'short_link.clicked'
            && $context === ['short_link_id' => $link->id, 'purpose' => 'cart_recovery']
            && ! str_contains((string) json_encode($context), $link->code);
    })->twice();
});

it('sends unknown and expired codes to the storefront home, and an old order-number link to tracking', function (): void {
    $expired = ShortLink::query()->create(['code' => ShortLink::generateCode(), 'target' => 'https://smartjunior.com.bd/products/x', 'purpose' => ShortLinkPurpose::Review, 'expires_at' => now()->subMinute()]);

    $this->get('/s/'.$expired->code)->assertRedirect('https://smartjunior.com.bd');
    $this->get('/s/'.str_repeat('z', ShortLink::CODE_LENGTH))->assertRedirect('https://smartjunior.com.bd');
    $this->get('/s/nonsense')->assertRedirect('https://smartjunior.com.bd');
    // The pre-short-link form `tmbd.co/{order number}`: tracking page, number pre-filled, phone still asked.
    $this->get('http://tmbd.co/TMB-26-00482')->assertRedirect('https://smartjunior.com.bd/track?number=TMB-26-00482');
    expect($expired->refresh()->clicks)->toBe(0);
});

it('never points a short link off the storefront and reuses a log\'s links on retry', function (): void {
    $shortener = app(SmsLinkShortener::class);
    $log = NotificationLog::query()->create([
        'channel' => NotificationChannel::Sms, 'template' => 'review.request', 'category' => NotificationCategory::Marketing,
        'locale' => 'en', 'recipient' => '017****5678', 'notifiable_type' => NotificationLog::NOTIFIABLE_ORDER, 'notifiable_id' => 1,
        'payload' => [], 'status' => App\Domain\Notification\Enums\NotificationStatus::Queued,
    ]);
    $body = 'See https://smartjunior.com.bd/products/remote-control-racing-car-red#reviews. Or https://evil.example/phish';

    $first = $shortener->shorten($body, ShortLinkPurpose::Review, $log->id);
    $second = $shortener->shorten($body, ShortLinkPurpose::Review, $log->id);

    expect($first)->toBe($second)
        ->and($first)->toContain('https://evil.example/phish')
        ->and($first)->toMatch('~^See tmbd\.co/[a-z0-9]{10}\. Or~') // the full stop is given back
        ->and(ShortLink::query()->count())->toBe(1);

    // A row whose target is not first-party (hand-edited) never redirects there.
    $bad = ShortLink::query()->create(['code' => ShortLink::generateCode(), 'target' => 'https://evil.example/', 'purpose' => ShortLinkPurpose::Other, 'expires_at' => now()->addDay()]);
    $this->get('/s/'.$bad->code)->assertRedirect('https://smartjunior.com.bd');
});

it('mints unguessable codes and keeps the target encrypted at rest', function (): void {
    $codes = collect(range(1, 300))->map(fn (): string => ShortLink::generateCode());
    expect($codes->unique())->toHaveCount(300);
    $codes->each(fn (string $code) => expect(ShortLink::looksLikeCode($code))->toBeTrue()->and(strlen($code))->toBe(10));

    $link = ShortLink::query()->create(['code' => $codes->first(), 'target' => 'https://smartjunior.com.bd/cart/restore/secret-token', 'purpose' => ShortLinkPurpose::CartRecovery, 'expires_at' => now()->addDay()]);
    expect(DB::table('short_links')->where('id', $link->id)->value('target'))->not->toContain('secret-token');
});

it('prunes expired links on the schedule and keeps live ones', function (): void {
    $live = ShortLink::query()->create(['code' => ShortLink::generateCode(), 'target' => 'https://smartjunior.com.bd/', 'purpose' => ShortLinkPurpose::Campaign, 'expires_at' => now()->addDay()]);
    ShortLink::query()->create(['code' => ShortLink::generateCode(), 'target' => 'https://smartjunior.com.bd/', 'purpose' => ShortLinkPurpose::Campaign, 'expires_at' => now()->subDay()]);

    $this->artisan('model:prune', ['--model' => [ShortLink::class]])->assertSuccessful();

    expect(ShortLink::query()->pluck('id')->all())->toBe([$live->id]);

    $events = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e): bool => str_contains((string) $e->command, 'model:prune') && str_contains((string) $e->command, 'ShortLink'));
    expect($events)->toHaveCount(1);
});

it('maps templates to purposes and trusts only the storefront hosts', function (): void {
    expect(ShortLinkPurpose::forTemplate('order.shipped'))->toBe(ShortLinkPurpose::Tracking)
        ->and(ShortLinkPurpose::forTemplate('cart.recovery'))->toBe(ShortLinkPurpose::CartRecovery)
        ->and(ShortLinkPurpose::forTemplate('custom.winback', NotificationCategory::Marketing))->toBe(ShortLinkPurpose::Campaign)
        ->and(SmsLinkShortener::isFirstParty('https://smartjunior.com.bd/x'))->toBeTrue()
        ->and(SmsLinkShortener::isFirstParty('javascript:alert(1)'))->toBeFalse();
});

it('is off until the owner sets a base: full, working URLs and no rows', function (?string $base): void {
    config(['notifications.short_links.base' => $base]);
    $sms = shortLinkSms();
    $customer = Customer::factory()->create(['preferred_language' => 'bn']);
    $order = Order::factory()->create(['customer_id' => $customer->id]);
    OrderItem::factory()->create(['order_id' => $order->id]);

    OrderPlaced::dispatch($order->id, $customer->id);

    $review = 'Rate: https://smartjunior.com.bd/products/x-long-enough#reviews';
    expect($sms->sent[0]['body'])->toContain('https://smartjunior.com.bd/track?number='.$order->number)->not->toContain('tmbd.co')
        ->and(app(SmsLinkShortener::class)->shorten($review, ShortLinkPurpose::Review))->toBe($review)
        ->and(SmsLinkShortener::preview($review))->toBe($review)
        ->and(ShortLink::query()->count())->toBe(0);
})->with(['unset' => [null], 'empty' => [''], 'blank' => ['  ']]);

it('ships with no default base', function (): void {
    $source = (string) file_get_contents(config_path('notifications.php'));
    expect($source)->toContain("'base' => env('NOTIFICATION_SHORT_LINK_BASE'),");
});

it('still resolves links already sent after shortening is switched off', function (): void {
    $link = ShortLink::query()->create(['code' => ShortLink::generateCode(), 'target' => 'https://smartjunior.com.bd/x', 'purpose' => ShortLinkPurpose::Other, 'expires_at' => now()->addDay()]);
    config(['notifications.short_links.base' => null]);

    $this->get('/s/'.$link->code)->assertRedirect('https://smartjunior.com.bd/x');
});

it('accepts only a dedicated domain or this host\'s /s path, and stays off for anything else', function (string $base, ?string $current, ?string $host): void {
    config([
        'app.url' => 'https://portal.example.com', 'sanctum.stateful' => ['admin.example.com:8443'],
        'notifications.short_links.base' => $base,
    ]);

    expect(ShortLinkBase::current())->toBe($current)->and(ShortLinkBase::dedicatedHost())->toBe($host);
})->with([
    'short domain' => ['tmbd.co', 'tmbd.co', 'tmbd.co'],
    'scheme, case and slash' => ['https://TMBD.co/', 'https://tmbd.co', 'tmbd.co'],
    'this host, /s' => ['portal.example.com/s', 'portal.example.com/s', null],
    'this host, bare' => ['portal.example.com', null, null],
    'this host, capitals' => ['PORTAL.example.com', null, null],
    'this host, with www' => ['www.portal.example.com', null, null],
    'admin host' => ['admin.example.com', null, null],
    'storefront' => ['smartjunior.com.bd', null, null],
    'storefront, with www' => ['www.smartjunior.com.bd', null, null],
    'storefront, /s' => ['smartjunior.com.bd/s', null, null],
    'a path no route answers' => ['tmbd.co/go', null, null],
    'a port' => ['tmbd.co:8443', null, null],
    'not a domain' => ['tmbd', null, null],
    'another scheme' => ['ftp://tmbd.co', null, null],
]);

it('registers no bare route on a host we already serve', function (): void {
    config(['app.url' => 'https://portal.example.com']);
    useShortLinkBase('portal.example.com');

    expect(collect(Route::getRoutes()->getRoutes())->filter(fn ($r): bool => $r->getDomain() === 'portal.example.com'))->toHaveCount(0);
    $this->get('http://portal.example.com/up')->assertOk();
});

it('never shadows an app route, even on a host alias the config does not know', function (bool $cached): void {
    // `tmbd.co` stands in for such an alias: the bare route IS registered on it, and Laravel
    // matches domain routes first. Both the live and the compiled (route:cache) matcher.
    $routes = Route::getRoutes();
    $matcher = $cached ? $routes->toCompiledRouteCollection(app('router'), app()) : $routes;
    $name = fn (string $path): ?string => $matcher->match(Request::create('http://tmbd.co'.$path))->getName();

    expect($name('/admin'))->toBe('admin')
        ->and($name('/admin/orders'))->toBe('admin')
        ->and($name('/api/v1/health'))->toBe('api.v1.health')
        ->and($matcher->match(Request::create('http://tmbd.co/up'))->uri())->toBe('up')
        ->and($name('/'))->toBe('short-link.home')
        ->and($name('/abcdefghjk'))->toBe('short-link.domain')
        ->and($name('/TMB-26-00482'))->toBe('short-link.domain')
        ->and($name('/s/abcdefghjk'))->toBe('short-link');

    // Every literal one-segment GET route in the app, now and later.
    $literals = collect($routes->getRoutes())
        ->filter(fn ($r): bool => $r->getDomain() === null && in_array('GET', $r->methods(), true) && preg_match('~^[^/{}]+$~', $r->uri()) === 1)
        ->map(fn ($r): string => $r->uri())->unique();
    expect($literals)->toContain('up');
    foreach ($literals as $uri) {
        expect($matcher->match(Request::create('http://tmbd.co/'.$uri))->getDomain())->toBeNull($uri);
    }
})->with(['live routes' => [false], 'cached routes' => [true]]);

it('opens the shop from the bare short domain and leaves the app root alone', function (): void {
    $this->get('http://tmbd.co/')->assertRedirect('https://smartjunior.com.bd');
    $this->get('http://localhost/')->assertRedirect('http://localhost/admin');
});

it('has a unique index on the code and retries a collision', function (): void {
    expect(collect(Schema::getIndexes('short_links'))->contains(fn (array $i): bool => $i['columns'] === ['code'] && $i['unique']))->toBeTrue();

    $row = ['code' => 'abcdefghjk', 'target' => 'https://smartjunior.com.bd/', 'purpose' => ShortLinkPurpose::Other, 'expires_at' => now()->addDay()];
    ShortLink::query()->create($row);
    expect(fn () => ShortLink::query()->create($row))->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);

    // The first mint is forced onto the taken code; the retry draws a fresh one.
    $attempts = 0;
    ShortLink::creating(function (ShortLink $link) use (&$attempts): void {
        if (++$attempts === 1) {
            $link->code = 'abcdefghjk';
        }
    });
    $body = app(SmsLinkShortener::class)->shorten('https://smartjunior.com.bd/products/long-enough', ShortLinkPurpose::Other);
    ShortLink::flushEventListeners();

    expect($attempts)->toBe(2)->and(shortCodeIn($body))->not->toBe('abcdefghjk')->and(ShortLink::query()->count())->toBe(2);
});
