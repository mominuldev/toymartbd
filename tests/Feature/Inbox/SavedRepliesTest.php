<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Product;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Inbox saved replies, F1 (docs/_design/10-inbox-free-replies.md; Figma B · 48 / B · 49): answers
 * staff send with `/`, shared with the team or private, whose blanks the server fills per chat.
 */

const SAVED = '/api/v1/admin/inbox/saved-replies';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
});

function savedStaff(Role $role = Role::SuperAdmin): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole($role)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** @param  list<Permission>  $permissions */
function savedStaffWith(array $permissions): User
{
    (new RolesAndPermissionsSeeder)->run();
    $role = RoleModel::findOrCreate('saved_replies_'.implode('_', array_map(static fn (Permission $p): string => str_replace('.', '_', $p->value), $permissions)), 'web');
    $role->syncPermissions(array_map(static fn (Permission $p): string => $p->value, $permissions));
    $user = User::factory()->create()->refresh();
    $user->assignRole($role);
    auth()->forgetGuards();
    test()->actingAs($user->refresh(), 'web');

    return $user;
}

/** @return array<string, mixed> */
function savedPayload(array $overrides = []): array
{
    return [
        'name' => 'Delivery charge',
        'shortcut' => 'delivery',
        'folder' => 'Delivery',
        'shared' => true,
        'messages' => [['kind' => 'text', 'body' => 'ঢাকার ভিতরে ডেলিভারি চার্জ {delivery_inside_dhaka}, ঢাকার বাইরে {delivery_outside_dhaka}।']],
        ...$overrides,
    ];
}

/** A saved reply written straight to the database (shared unless an owner is given). */
function savedReply(array $attributes = [], array $messages = [['kind' => 'text', 'body' => 'Hello {customer_name}!']]): SavedReply
{
    $reply = SavedReply::query()->create(['name' => 'Greeting', 'shortcut' => 'hi-'.random_int(1000, 9999), ...$attributes]);
    foreach ($messages as $i => $m) {
        $reply->messages()->create(['position' => $i, 'kind' => $m['kind'], 'body' => $m['body'] ?? null, 'product_id' => $m['product_id'] ?? null]);
    }

    return $reply->refresh();
}

describe('role matrix', function (): void {
    it('guards every saved-reply route', function (): void {
        $c = InboxFixtures::conversation();
        $shared = savedReply(['shortcut' => 'shared-one']);
        $n = 0;

        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(SAVED));
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(SAVED.'/blanks'));
        // A closure, not an arrow function: each role's reply needs its own shortcut.
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, function () use (&$n) {
            return $this->postJson(SAVED, savedPayload(['shortcut' => 'team-'.++$n]));
        }, 201);
        RoleMatrix::assert($this, Permission::InboxReply, function () use (&$n) {
            return $this->postJson(SAVED, savedPayload(['shortcut' => 'own-'.++$n, 'shared' => false]));
        }, 201);
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, fn () => $this->putJson(SAVED.'/'.$shared->id, savedPayload(['shortcut' => 'shared-one'])));
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, fn () => $this->postJson(SAVED.'/'.$shared->id.'/archive'));
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, fn () => $this->postJson(SAVED.'/'.$shared->id.'/restore'));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies'));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$shared->id.'/send', ['text' => 'Hello']), 202);
    });

    it('gives the shared-reply right to the owner (super admin) and manager by default only', function (): void {
        $holders = array_values(array_filter(Role::cases(), static fn (Role $r): bool => in_array(Permission::InboxManageSavedReplies, $r->permissions(), true)));

        expect($holders)->toContain(Role::SuperAdmin, Role::Manager)->not->toContain(Role::OrderOperator);
    });
});

describe('writing', function (): void {
    it('creates, lists, edits, archives and restores a shared reply', function (): void {
        $me = savedStaff();

        $id = $this->postJson(SAVED, savedPayload(['shortcut' => '/Delivery']))
            ->assertCreated()
            ->assertJsonPath('shortcut', 'delivery')
            ->assertJsonPath('shared', true)
            ->assertJsonPath('editable', true)
            ->assertJsonPath('messages.0.kind', 'text')
            ->assertJsonPath('updated_by.id', $me->id)
            ->json('id');

        $this->getJson(SAVED)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.can_manage_shared', true);

        $this->putJson(SAVED.'/'.$id, savedPayload(['name' => 'Delivery charge & time', 'folder' => null]))
            ->assertOk()->assertJsonPath('name', 'Delivery charge & time')->assertJsonPath('folder', null);

        $this->postJson(SAVED.'/'.$id.'/archive')->assertOk()->assertJsonPath('archived', true);
        $this->getJson(SAVED)->assertJsonCount(0, 'data');
        $this->getJson(SAVED.'?filter[archived]=1')->assertJsonCount(1, 'data');

        $this->postJson(SAVED.'/'.$id.'/restore')->assertOk()->assertJsonPath('archived', false);
        $this->getJson(SAVED.'?filter[search]='.urlencode('ঢাকার'))->assertJsonCount(1, 'data');
    });

    it('keeps a product message as a product card, with its current name', function (): void {
        savedStaff();
        $product = Product::factory()->create(['name' => 'LEGO Classic 11005']);

        $this->postJson(SAVED, savedPayload(['messages' => [
            ['kind' => 'text', 'body' => 'Here it is:'],
            ['kind' => 'product', 'product_id' => $product->id],
        ]]))->assertCreated()
            ->assertJsonPath('messages.1.kind', 'product')
            ->assertJsonPath('messages.1.body', null)
            ->assertJsonPath('messages.1.product.name', 'LEGO Classic 11005');
    });

    it('refuses an unknown blank, a bad or taken shortcut, a reply with no text and too many products', function (): void {
        savedStaff();
        savedReply(['shortcut' => 'taken']);
        $products = Product::factory()->count(4)->create();
        $cards = $products->map(static fn (Product $p): array => ['kind' => 'product', 'product_id' => $p->id])->all();

        $this->postJson(SAVED, savedPayload(['messages' => [['kind' => 'text', 'body' => 'Price {product_price}']]]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'messages.0.body');
        $this->postJson(SAVED, savedPayload(['shortcut' => 'has space']))->assertUnprocessable();
        $this->postJson(SAVED, savedPayload(['shortcut' => 'taken']))->assertUnprocessable();
        $this->postJson(SAVED, savedPayload(['messages' => [$cards[0]]]))->assertUnprocessable();
        $this->postJson(SAVED, savedPayload(['messages' => [['kind' => 'text', 'body' => 'Hi'], ...$cards]]))->assertUnprocessable();
        $this->postJson(SAVED, savedPayload(['messages' => [['kind' => 'text', 'body' => '   ']]]))->assertUnprocessable();
        expect(SavedReply::query()->count())->toBe(1);
    });

    it('refuses an unlisted filter', function (): void {
        savedStaff();

        $this->getJson(SAVED.'?filter[owner]=5')->assertStatus(400);
        $this->getJson(SAVED.'?filter[archived]=yes')->assertStatus(400);
    });
});

describe('private replies', function (): void {
    it("lets a replier keep their own replies, hidden from everyone else's lists and picker", function (): void {
        $c = InboxFixtures::conversation();
        $alice = savedStaffWith([Permission::InboxView, Permission::InboxReply]);
        $this->postJson(SAVED, savedPayload(['shared' => true]))->assertForbidden();
        $id = $this->postJson(SAVED, savedPayload(['shortcut' => 'mine', 'shared' => false]))
            ->assertCreated()->assertJsonPath('shared', false)->assertJsonPath('mine', true)->json('id');
        $teamReply = savedReply(['shortcut' => 'team']);

        $this->getJson(SAVED)->assertJsonCount(2, 'data')->assertJsonPath('meta.can_manage_shared', false);
        // Alice cannot change the team's reply, nor turn her own into a shared one.
        $this->putJson(SAVED.'/'.$teamReply->id, savedPayload(['shortcut' => 'team']))->assertForbidden();
        $this->putJson(SAVED.'/'.$id, savedPayload(['shortcut' => 'mine', 'shared' => true]))->assertForbidden();

        $bob = savedStaffWith([Permission::InboxView, Permission::InboxReply, Permission::CustomersView]);
        expect($bob->id)->not->toBe($alice->id);
        $this->getJson(SAVED)->assertJsonCount(1, 'data')->assertJsonPath('data.0.shortcut', 'team');
        $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies?filter[search]=mine')->assertJsonCount(0, 'data');
        $this->putJson(SAVED.'/'.$id, savedPayload(['shortcut' => 'mine', 'shared' => false]))->assertForbidden();
        $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$id.'/send', ['text' => 'x'])->assertForbidden();
    });
});

describe('the / picker', function (): void {
    it('fills the blanks for this customer, on the server', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        savedStaff();
        $customer = Customer::factory()->create(['name' => 'Rahim Uddin', 'preferred_language' => 'bn']);
        Order::factory()->create(['customer_id' => $customer->id, 'number' => 'TMB-26-00100', 'status' => OrderStatus::Delivered, 'created_at' => now()->subWeek()]);
        Order::factory()->create(['customer_id' => $customer->id, 'number' => 'TMB-26-00121', 'status' => OrderStatus::Shipped, 'tracking_code' => 'K7M3QX']);
        $c = InboxFixtures::conversation(['customer_id' => $customer->id]);
        savedReply(['name' => 'Order status', 'shortcut' => 'status'], [['kind' => 'text', 'body' => '{customer_name}, আপনার অর্ডার {order_number} এখন {order_status}। ট্র্যাক করুন: {tracking_link}']]);
        savedReply(['name' => 'Delivery charge', 'shortcut' => 'delivery'], [['kind' => 'text', 'body' => 'ঢাকার ভিতরে {delivery_inside_dhaka}, বাইরে {delivery_outside_dhaka}। {store_name}']]);

        $rows = $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies?filter[search]=/del')->assertOk()->json('data');
        expect($rows[0]['shortcut'])->toBe('delivery')
            ->and($rows[0]['text'])->toBe('ঢাকার ভিতরে ৳70, বাইরে ৳130। Smart Junior')
            ->and($rows[0]['ready'])->toBeTrue();

        $status = $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies?filter[search]=status')->json('data.0');
        expect($status['text'])->toBe('Rahim, আপনার অর্ডার TMB-26-00121 এখন '.__('ai_inbox.order.shipped', [], 'bn').'। ট্র্যাক করুন: '.rtrim((string) config('inbox.storefront_url'), '/').'/track?number=TMB-26-00121&code=K7M3QX')
            ->and($status['missing'])->toBe([]);
    });

    it('leaves order blanks and the matched name unfilled on live chat, where the match is a typed phone (audit FU-X1)', function (): void {
        savedStaff();
        $customer = Customer::factory()->create(['name' => 'Rahima Begum', 'preferred_language' => 'bn']);
        Order::factory()->create(['customer_id' => $customer->id, 'number' => 'TMB-26-00121', 'tracking_code' => 'K7M3QX']);
        $c = InboxFixtures::conversation(['channel' => InboxChannel::LiveChat, 'customer_id' => $customer->id, 'contact_name' => 'Visitor']);
        savedReply(['shortcut' => 'track'], [['kind' => 'text', 'body' => '{customer_name}: {order_number} {tracking_link}']]);

        $row = $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies?filter[search]=track')->json('data.0');

        expect($row['text'])->toBe('Visitor: {order_number} {tracking_link}')
            ->and($row['missing'])->toBe(['order_number', 'tracking_link'])
            ->and($row['ready'])->toBeFalse();
    });

    it('leaves an order blank unfilled in a chat with no linked customer, and delivery blanks with no rate card', function (): void {
        savedStaff();
        $c = InboxFixtures::conversation(['channel' => InboxChannel::Messenger, 'contact_phone' => null, 'customer_id' => null]);
        savedReply(['shortcut' => 'status'], [['kind' => 'text', 'body' => 'Hi {customer_name}, order {order_number}: {delivery_inside_dhaka}']]);

        $row = $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies')->json('data.0');

        expect($row['text'])->toBe('Hi Nusrat, order {order_number}: {delivery_inside_dhaka}')
            ->and($row['missing'])->toBe(['order_number', 'delivery_inside_dhaka'])
            ->and($row['ready'])->toBeFalse();
    });

    it('puts a shortcut match before a name match, and leaves archived replies out', function (): void {
        savedStaff();
        $c = InboxFixtures::conversation();
        savedReply(['name' => 'Returns and refunds', 'shortcut' => 'policy']);
        savedReply(['name' => 'Return address', 'shortcut' => 'return']);
        savedReply(['name' => 'Return (old)', 'shortcut' => 'return-old', 'archived_at' => now()]);

        $shortcuts = array_column($this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies?filter[search]=return')->json('data'), 'shortcut');

        expect($shortcuts)->toBe(['return', 'policy']);
    });

    it('lists the blanks with the shop’s current values', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        savedStaff();

        $blanks = collect($this->getJson(SAVED.'/blanks')->assertOk()->json('data'))->keyBy('key');

        expect($blanks['delivery_inside_dhaka'])->toBe(['key' => 'delivery_inside_dhaka', 'group' => 'shop', 'example' => '৳70'])
            ->and($blanks['order_number']['group'])->toBe('order')
            ->and($blanks['order_number']['example'])->toBeNull()
            ->and($blanks->has('product_price'))->toBeFalse();
    });
});

describe('sending', function (): void {
    it('sends the composer text, then the product cards, and counts the use', function (): void {
        savedStaff();
        $product = Product::factory()->create(['name' => 'Baby Activity Gym Mat', 'name_bn' => 'বেবি অ্যাক্টিভিটি জিম ম্যাট', 'slug' => 'baby-activity-gym-mat']);
        $c = InboxFixtures::conversation();
        $reply = savedReply(['shortcut' => 'mat'], [['kind' => 'text', 'body' => 'Hi {customer_name}!'], ['kind' => 'product', 'product_id' => $product->id]]);

        $sent = $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$reply->id.'/send', ['text' => 'Hi Nusrat! Here is the mat.'])
            ->assertStatus(202)->json('data');

        $link = rtrim((string) config('inbox.storefront_url'), '/').'/products/baby-activity-gym-mat';
        expect(array_column($sent, 'body'))->toBe(['Hi Nusrat! Here is the mat.', "বেবি অ্যাক্টিভিটি জিম ম্যাট\n".$link]);
        Queue::assertPushed(SendInboxMessage::class, 2);
        expect($reply->refresh()->use_count)->toBe(1)->and($reply->last_used_at)->not->toBeNull();
    });

    it('sends the filled-in text when the composer sends none', function (): void {
        savedStaff();
        $c = InboxFixtures::conversation();
        $reply = savedReply(['shortcut' => 'hi']);

        $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$reply->id.'/send', [])
            ->assertStatus(202)->assertJsonPath('data.0.body', 'Hello Nusrat!');
    });

    it('sends nothing while a blank is unfilled, a product is off the store, or the reply is archived', function (): void {
        savedStaff();
        $c = InboxFixtures::conversation();
        $draft = Product::factory()->draft()->create();
        $base = '/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/';
        $order = savedReply(['shortcut' => 'status'], [['kind' => 'text', 'body' => 'Order {order_number}']]);
        $card = savedReply(['shortcut' => 'card'], [['kind' => 'text', 'body' => 'Look:'], ['kind' => 'product', 'product_id' => $draft->id]]);
        $old = savedReply(['shortcut' => 'old', 'archived_at' => now()]);

        $this->postJson($base.$order->id.'/send', [])->assertUnprocessable()->assertJsonPath('errors.0.field', 'text');
        $this->postJson($base.$order->id.'/send', ['text' => 'Order {order_number} is on its way'])->assertUnprocessable();
        $this->postJson($base.$card->id.'/send', ['text' => 'Look:'])->assertStatus(409);
        $this->postJson($base.$old->id.'/send', ['text' => 'Hello'])->assertStatus(409);

        Queue::assertNotPushed(SendInboxMessage::class);
        expect(ConversationMessage::query()->count())->toBe(0);
    });

    it('respects the 24-hour window', function (): void {
        savedStaff();
        $c = InboxFixtures::conversation(['last_inbound_at' => now()->subDays(2)]);
        $reply = savedReply(['shortcut' => 'hi']);

        $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$reply->id.'/send', ['text' => 'Hello'])->assertStatus(409);
        Queue::assertNotPushed(SendInboxMessage::class);
    });
});
