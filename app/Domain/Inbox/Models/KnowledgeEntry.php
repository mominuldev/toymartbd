<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One article of the AI auto-reply's knowledge base (Integrations › AI › Auto-reply). Written only
 * by the Inbox knowledge Actions; read by the AI as facts — the shop's own words, so figures in an
 * article may be quoted (FigureGuard sees them as facts).
 *
 * @property int $id
 * @property string $title
 * @property string|null $keywords
 * @property string $body
 * @property bool $is_active
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table(name: 'inbox_knowledge_entries')]
final class KnowledgeEntry extends Model
{
    public const int MAX_BODY = 4000;

    public const int MAX_ENTRIES = 200;

    /** @var list<string> */
    protected $fillable = ['title', 'keywords', 'body', 'is_active', 'updated_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'updated_by' => 'integer'];
    }
}
