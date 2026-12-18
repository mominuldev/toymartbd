<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Contracts\MessengerUtilityAccount;
use App\Domain\Notification\DTOs\MessengerTemplateResult;
use App\Domain\Notification\Enums\WhatsAppApprovalStatus;
use App\Domain\Notification\Exceptions\MessengerTemplateSyncFailed;
use App\Domain\Notification\Models\MessengerTemplate;
use App\Domain\Notification\Services\MessengerTemplates;
use App\Domain\Notification\Support\MessengerTemplateBody;
use App\Domain\Notification\Support\TemplateCatalog;

/**
 * "Sync to Messenger" (Admin › Integrations › Messaging): makes sure every order update has an
 * approved Messenger utility template on the Page, made from the WhatsApp copy in both languages.
 *
 * For each eligible template and language ({@see MessengerTemplates::eligible()}): a body version
 * we have never sent is CREATED on the Page (`category: UTILITY`, named parameters, an example per
 * parameter from {@see TemplateCatalog::sampleValues()}); one we already know is re-read, so a
 * template Meta later paused or disabled stops being used. A create that Meta refuses because the
 * name exists (after a database restore) is answered by reading it instead.
 *
 * Every Meta call happens outside a transaction (rule 4); each result is one row upsert. A token
 * Meta refuses (401/403) stops the sync with a 409; one template refused for its content is
 * recorded on its row and the sync goes on.
 */
final readonly class SyncMessengerTemplates
{
    public function __construct(private MessengerUtilityAccount $account, private MessengerTemplates $templates) {}

    /**
     * @return array{templates: int, approved: int, pending: int, rejected: int, failed: int, problems: list<array{key: string, locale: string, error: string}>}
     *
     * @throws MessengerTemplateSyncFailed
     */
    public function handle(): array
    {
        if (! $this->account->canSend()) {
            throw MessengerTemplateSyncFailed::notConfigured();
        }

        $counts = ['templates' => 0, 'approved' => 0, 'pending' => 0, 'rejected' => 0, 'failed' => 0];
        $problems = [];

        foreach ($this->templates->eligible() as $row) {
            foreach (MessengerTemplateBody::LANGUAGES as $locale => $language) {
                $counts['templates']++;
                $body = MessengerTemplateBody::fromWhatsApp($row->body($locale));
                $name = MessengerTemplateBody::name((string) $row->provider_template, $body);

                $known = MessengerTemplate::query()->where('meta_name', $name)->where('meta_language', $language)->first();
                $result = $known !== null ? $this->account->findTemplate($name, $language) : null;
                if ($result === null || $result->missing) {
                    $result = $this->account->createTemplate($name, $language, $body, self::examples($body, $locale));
                    if ($result->error !== null && ! $result->configuration) {
                        // Already on the Page (a restored database): read it rather than fail.
                        $existing = $this->account->findTemplate($name, $language);
                        $result = $existing->status !== null ? $existing : $result;
                    }
                }
                if ($result->configuration) {
                    throw $result->error === 'not_configured'
                        ? MessengerTemplateSyncFailed::notConfigured()
                        : MessengerTemplateSyncFailed::provider((string) $result->error);
                }

                $status = $result->status === null ? null : (WhatsAppApprovalStatus::fromMeta($result->status) ?? WhatsAppApprovalStatus::Submitted);
                MessengerTemplate::query()->updateOrCreate(
                    ['meta_name' => $name, 'meta_language' => $language],
                    [
                        'template_key' => $row->key,
                        'locale' => $locale,
                        'meta_template_id' => $result->id ?? $known?->meta_template_id,
                        'status' => ($status ?? WhatsAppApprovalStatus::Draft)->value,
                        'body' => $body,
                        'error' => $result->error === null ? null : mb_substr($result->error, 0, 500),
                        'synced_at' => now(),
                    ],
                );

                match ($status) {
                    WhatsAppApprovalStatus::Approved => $counts['approved']++,
                    WhatsAppApprovalStatus::Submitted => $counts['pending']++,
                    WhatsAppApprovalStatus::Rejected, WhatsAppApprovalStatus::Paused, WhatsAppApprovalStatus::Disabled => $counts['rejected']++,
                    WhatsAppApprovalStatus::Draft, null => $counts['failed']++,
                };
                if ($status !== WhatsAppApprovalStatus::Approved && count($problems) < 50) {
                    $problems[] = ['key' => $row->key, 'locale' => $locale, 'error' => self::problem($result, $status)];
                }
            }
        }

        return $counts + ['problems' => $problems];
    }

    /**
     * One example per named parameter (Meta requires them). A sample that is empty
     * (`refund_sentence`) gets a placeholder word, since an empty example is not an example.
     *
     * @return array<string, string>
     */
    private static function examples(string $body, string $locale): array
    {
        $samples = TemplateCatalog::sampleValues($locale);
        $examples = [];
        foreach (MessengerTemplateBody::parameters($body) as $param) {
            $value = trim($samples[$param] ?? '');
            $examples[$param] = $value !== '' ? $value : 'Example';
        }

        return $examples;
    }

    private static function problem(MessengerTemplateResult $result, ?WhatsAppApprovalStatus $status): string
    {
        if ($result->error !== null) {
            return mb_substr($result->error, 0, 300);
        }

        return 'status:'.($status ?? WhatsAppApprovalStatus::Draft)->value;
    }
}
