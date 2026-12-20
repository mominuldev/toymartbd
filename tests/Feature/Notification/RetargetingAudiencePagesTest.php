<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerChild;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingTiming;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Retargeting\RetargetingAudienceQuery;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;

/*
 * Audit A-5: an audience used to be the first 20,000 rows by id, filtered in PHP — a child
 * whose id came later was never considered. It is now read in keyset pages with the birthday
 * window in SQL.
 */

function pagesChild(int $month, int $day): CustomerChild
{
    return CustomerChild::query()->create(['customer_id' => Customer::factory()->create()->id, 'birth_month' => $month, 'birth_day' => $day]);
}

function pagesBirthdayCampaign(int $lead): RetargetingCampaign
{
    return (new RetargetingCampaign)->forceFill(['id' => 999, 'audience' => RetargetingAudience::Birthday, 'timing' => RetargetingTiming::Trigger, 'delay' => $lead]);
}

it('reaches every child in the birthday window across pages, however many come before them', function (): void {
    $now = CarbonImmutable::parse('2026-12-21 06:00:00', 'UTC');
    foreach (range(1, 5) as $_) {
        pagesChild(6, 15); // far away, lower ids
    }
    $due = collect(range(1, 5))->map(fn () => pagesChild(12, 24)->id)->all();

    $pages = iterator_to_array(app(RetargetingAudienceQuery::class)->pages(pagesBirthdayCampaign(7), $now, 2), false);
    $subjects = collect($pages)->flatten(1)->pluck('subject')->all();

    expect($pages)->toHaveCount(3)
        ->and($subjects)->toBe(array_map(fn (int $id): string => "child:{$id}:2026", $due));
});

it('narrows birthdays in SQL exactly as the PHP rule does, 29 February and the new year included', function (string $today, int $lead, array $in, array $out): void {
    $children = [];
    foreach ([...$in, ...$out] as [$m, $d]) {
        $children["{$m}-{$d}"] = pagesChild($m, $d);
    }
    $date = CarbonImmutable::parse($today, DhakaDate::zone());

    $found = CustomerChild::query()->birthdayWithin($date, $lead)->get()
        ->filter(fn (CustomerChild $c): bool => (int) round($date->diffInDays($c->nextBirthday($date))) <= $lead)
        ->map(fn (CustomerChild $c): string => $c->birth_month.'-'.$c->birth_day)->sort()->values()->all();

    // Every child the exact rule accepts is in the SQL pre-filter.
    $exact = collect($children)->filter(fn (CustomerChild $c): bool => (int) round($date->diffInDays($c->nextBirthday($date))) <= $lead)
        ->map(fn (CustomerChild $c): string => $c->birth_month.'-'.$c->birth_day)->sort()->values()->all();

    expect($found)->toBe($exact)
        ->and($found)->toBe(collect($in)->map(fn (array $p): string => $p[0].'-'.$p[1])->sort()->values()->all());
})->with([
    'turn of the year' => ['2026-12-29', 7, [[12, 29], [1, 2], [1, 5]], [[1, 6], [12, 28]]],
    '29 Feb in a common year' => ['2027-02-25', 3, [[2, 28], [2, 29]], [[3, 1]]],
    '29 Feb in a leap year' => ['2028-02-27', 2, [[2, 28], [2, 29]], [[3, 1]]],
]);
