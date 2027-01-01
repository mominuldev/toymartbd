<?php

declare(strict_types=1);

use App\Domain\Content\Blocks\Enums\BlockType;
use App\Domain\Content\Blocks\Services\LayoutComparer;

/** @param  array<string, mixed>  $content */
function lcBlock(string $uuid, array $content = [], array $settings = [], string $type = 'faq'): array
{
    $schema = BlockType::from($type)->schema();

    return [
        'uuid' => $uuid, 'type' => $type, 'label' => null,
        'content' => $schema->normalize([...$schema->defaults(), ...$content]),
        'is_enabled' => true, 'show_en' => true, 'show_bn' => true, 'show_mobile' => true, 'show_desktop' => true,
        'starts_at' => null, 'ends_at' => null, ...$settings,
    ];
}

it('reports added, removed and changed sections down to the field', function (): void {
    $result = (new LayoutComparer)->compare(
        [lcBlock('a'), lcBlock('b', ['title' => 'Old']), lcBlock('c', [], ['label' => 'Gone'])],
        [lcBlock('a'), lcBlock('b', ['title' => 'New'], ['is_enabled' => false, 'starts_at' => '2027-02-01T00:00:00Z']), lcBlock('d')],
    );

    expect($result['added'])->toBe([['uuid' => 'd', 'type' => 'faq', 'label' => null]])
        ->and($result['removed'])->toBe([['uuid' => 'c', 'type' => 'faq', 'label' => 'Gone']])
        ->and($result['moved'])->toBe([])
        ->and($result['changed'])->toBe([['uuid' => 'b', 'type' => 'faq', 'label' => null, 'changes' => [
            ['path' => 'is_enabled', 'from' => true, 'to' => false],
            ['path' => 'starts_at', 'from' => null, 'to' => '2027-02-01T00:00:00Z'],
            ['path' => 'content.title', 'from' => 'Old', 'to' => 'New'],
        ]]]);
});

it('names a list item by its index, and gives a whole item when one side has none', function (): void {
    $row = static fn (string $q): array => ['question' => $q, 'question_bn' => null, 'answer' => 'Yes', 'answer_bn' => null];
    $result = (new LayoutComparer)->compare(
        [lcBlock('a', ['items' => [$row('One')]])],
        [lcBlock('a', ['items' => [$row('Uno'), $row('Two')]])],
    );

    expect($result['changed'][0]['changes'])->toBe([
        ['path' => 'content.items.0.question', 'from' => 'One', 'to' => 'Uno'],
        ['path' => 'content.items.1', 'from' => null, 'to' => $row('Two')],
    ]);
});

it('reports the fewest moves', function (array $from, array $to, array $moved): void {
    $blocks = static fn (array $uuids): array => array_map(static fn (string $uuid): array => lcBlock($uuid), $uuids);
    $result = (new LayoutComparer)->compare($blocks($from), $blocks($to));

    expect(array_map(static fn (array $m): array => [$m['uuid'], $m['from'], $m['to']], $result['moved']))->toBe($moved)
        ->and($result['changed'])->toBe([]);
})->with([
    'nothing' => [['a', 'b', 'c'], ['a', 'b', 'c'], []],
    'the last to the top moves one, not all' => [['a', 'b', 'c', 'd'], ['d', 'a', 'b', 'c'], [['d', 4, 1]]],
    'the first to the end' => [['a', 'b', 'c', 'd'], ['b', 'c', 'd', 'a'], [['a', 1, 4]]],
    'removing one moves nothing' => [['a', 'b', 'c'], ['b', 'c'], []],
    'adding one moves nothing' => [['a', 'b'], ['x', 'a', 'b'], []],
]);

it('ignores key order, whole-number floats and keys a block type gained later', function (): void {
    $new = lcBlock('a', ['proof' => ['rating' => 4.0, 'label' => 'Loved']], [], 'hero');
    $new['content']['slides'][0]['cta2_label'] = null;
    $old = $new;
    unset($old['content']['slider'], $old['content']['slides'][0]['cta2_label']);
    $old['content']['slides'][0] = array_reverse($old['content']['slides'][0], true);
    $old['content']['proof']['rating'] = 4;
    $old = array_reverse($old, true);

    expect((new LayoutComparer)->compare([$old], [$new])['changed'])->toBe([])
        ->and((new LayoutComparer)->touched([$old], [$new]))->toBe([]);
});

it('still reports a field that was emptied', function (): void {
    $old = lcBlock('a', [], [], 'usp_band');
    $new = $old;
    $new['content']['items'][0]['icon'] = null;

    expect((new LayoutComparer)->compare([$old], [$new])['changed'][0]['changes'])
        ->toBe([['path' => 'content.items.0.icon', 'from' => 'cod', 'to' => null]]);
});
