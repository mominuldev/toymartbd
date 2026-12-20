<?php

declare(strict_types=1);

use App\Http\Controllers\Controller;

/*
 * The response contract (CLAUDE.md rules 15 and 18, audit S-10).
 *
 *  1. An error body is an RFC 9457 problem (ProblemDetails / an exception the handler maps),
 *     never a hand-built `response()->json([...], 4xx/5xx)`. A status that is not a literal
 *     below 400 counts as an error status: that is how the redirect import's 422 slipped in.
 *  2. A controller action answers a Resource, a ResourceCollection, a 204, a ProblemDetails or a
 *     stream — not a bare `array` and not `response()->json(...)`. The actions below did so
 *     before this test existed; the list may only shrink. Converting one: wrap its payload in an
 *     ApiResource (same fields, `$wrap` is already null), then delete its line here.
 */

/** Actions that predate the rule (Api\V1\…). Shrink only. */
const LEGACY_AD_HOC_RESPONSES = [
    'Admin\Blog\BlogPostController@previewLink',
    'Admin\CapitalHolderController@staff',
    'Admin\CartRecoveryController@summary',
    'Admin\Content\CmsHomeController@versions',
    'Admin\Content\CmsPageLayoutController@versions',
    'Admin\CouponController@report',
    'Admin\Inbox\InboxBroadcastController@reach',
    'Admin\Inbox\InboxConversationController@assignees',
    'Admin\Inbox\InboxFollowUpController@stats',
    'Admin\Inbox\InboxSavedReplyController@blanks',
    'Admin\MarketingLookupController@names',
    'Admin\MediaBulkController@delete',
    'Admin\MediaBulkController@move',
    'Admin\MediaController@counts',
    'Admin\MediaController@storage',
    'Admin\ProductPricingController@marginPreview',
    'Admin\ProductSeoController@measure',
    'Admin\PromotionController@report',
    'Admin\PurchaseController@counts',
    'Admin\ReportScheduleController@recipients',
    'Admin\RetargetingController@options',
    'Admin\RetargetingController@overview',
    'Admin\RetargetingController@reach',
    'Admin\RetargetingController@test',
    'Admin\Seo\SeoMetaController@preview',
    'Admin\Seo\SitemapController@regenerate',
    'Admin\UnfinishedOrderController@summary',
    'Storefront\BkashPaymentController@return',
    'Storefront\CartRecoveryController@contact',
    'Storefront\ContactMessageController@store',
    'Storefront\FlashSaleController@index',
    'Storefront\PaymentController@methods',
    'Storefront\PaymentController@paystationReturn',
    'Storefront\PaymentController@sslcommerzReturn',
    'Storefront\PaymentController@start',
    'Storefront\Seo\SeoController@redirects',
    'Storefront\Seo\SeoController@settings',
    'Webhooks\CourierWebhookController@__invoke',
    'Webhooks\InboxWebhookController@receive',
    'Webhooks\PaystationWebhookController@ipn',
    'Webhooks\SslcommerzWebhookController@ipn',
];

/** @return array<string, string> controller class => file */
function apiControllerFiles(): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Http/Controllers'), FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        $relative = substr($file->getPathname(), strlen(app_path()) + 1, -4);
        $class = 'App\\'.str_replace('/', '\\', $relative);
        if (class_exists($class) && is_subclass_of($class, Controller::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $files[$class] = $file->getPathname();
        }
    }
    ksort($files);

    return $files;
}

/**
 * Every `response()->json(` call in a file with its argument list's top-level arguments.
 *
 * @return list<array{line: int, args: list<string>}>
 */
function jsonResponseCalls(string $source): array
{
    $tokens = token_get_all($source);
    $calls = [];
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        if (! is_array($tokens[$i]) || $tokens[$i][1] !== 'response') {
            continue;
        }
        // response ( ) -> json (
        $sequence = '';
        $j = $i + 1;
        while ($j < $count && strlen($sequence) < 12) {
            $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
            if (trim($text) !== '') {
                $sequence .= $text;
            }
            if ($sequence === '()->json(') {
                break;
            }
            $j++;
        }
        if ($sequence !== '()->json(') {
            continue;
        }

        $args = [''];
        $depth = 0;
        for ($k = $j + 1; $k < $count; $k++) {
            $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
            if (in_array($text, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    break;
                }
                $depth--;
            } elseif ($text === ',' && $depth === 0) {
                $args[] = '';

                continue;
            }
            $args[array_key_last($args)] .= $text;
        }

        $calls[] = ['line' => $tokens[$i][2], 'args' => array_values(array_filter(array_map('trim', $args), static fn (string $a): bool => $a !== ''))];
    }

    return $calls;
}

/** Non-literal statuses known to be success codes: the courier webhook's ack is the driver's own 2xx (webhookAckStatus). */
const SUCCESS_STATUS_EXPRESSIONS = [
    'Webhooks/CourierWebhookController.php' => "\$ack['status']",
];

it('never hand-builds an error body with response()->json', function (): void {
    $offenders = [];
    foreach (apiControllerFiles() as $file) {
        foreach (jsonResponseCalls((string) file_get_contents($file)) as $call) {
            $status = $call['args'][1] ?? null;
            $known = array_filter(SUCCESS_STATUS_EXPRESSIONS, static fn (string $expr, string $suffix): bool => str_ends_with($file, $suffix) && $expr === $status, ARRAY_FILTER_USE_BOTH);
            if ($status !== null && $known === [] && ! (ctype_digit($status) && (int) $status < 400)) {
                $offenders[] = str_replace(base_path().'/', '', $file).':'.$call['line']." (status {$status})";
            }
        }
    }

    expect($offenders)->toBe([], 'Throw an exception or return a ProblemDetails instead (rule 18).');
});

it('answers Resources, not bare arrays or response()->json, outside the shrinking legacy list', function (): void {
    $found = [];
    foreach (apiControllerFiles() as $class => $file) {
        $callLines = array_column(jsonResponseCalls((string) file_get_contents($file)), 'line');
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $class || $method->isConstructor() || $method->isStatic()) {
                continue;
            }
            $type = $method->getReturnType();
            $inMethod = array_filter($callLines, static fn (int $line): bool => $line >= $method->getStartLine() && $line <= $method->getEndLine());
            if (($type instanceof ReflectionNamedType && $type->getName() === 'array') || $inMethod !== []) {
                $found[] = substr($class, strlen('App\\Http\\Controllers\\Api\\V1\\')).'@'.$method->getName();
            }
        }
    }

    expect(array_values(array_diff($found, LEGACY_AD_HOC_RESPONSES)))
        ->toBe([], 'New actions answer an ApiResource (rule 15); see the comment at the top of this file.')
        ->and(array_values(array_diff(LEGACY_AD_HOC_RESPONSES, $found)))
        ->toBe([], 'These now answer a Resource: delete them from LEGACY_AD_HOC_RESPONSES.');
});
