<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Models\StaffMessage;
use App\Models\Unit;
use App\Models\User;
use App\Services\MessageService;
use App\Services\NotificationService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The envelope and the bell in the header show the shop's real messages and events. */
class MessagesNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin   = User::factory()->create(['role' => 'admin', 'name' => 'Asad Admin']);
        $this->cashier = User::factory()->create(['role' => 'cashier', 'name' => 'Ali Cashier']);
        $this->manager = User::factory()->create(['role' => 'manager', 'name' => 'Mona Manager']);
    }

    private function product(string $name, float $quantity): Product
    {
        return Product::create([
            'name' => $name, 'barcode' => $name, 'unit_id' => (Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]))->id,
            'category_id' => Category::firstOrCreate(['slug' => 'food'], ['name' => 'Food', 'is_active' => true])->id,
            'purchase_price' => 60, 'selling_price' => 100, 'quantity' => $quantity, 'alert_quantity' => 5, 'is_active' => true,
        ]);
    }

    private function bell(User $user): \Illuminate\Support\Collection
    {
        return collect(app(NotificationService::class)->for($user, fresh: true))->keyBy('key');
    }

    private function unread(User $user): int
    {
        return array_sum(app(MessageService::class)->unread($user));
    }

    public function test_the_demo_people_are_gone_and_every_role_can_open_both_pages(): void
    {
        foreach ([$this->admin, $this->cashier, $this->manager, User::factory()->create(['role' => 'stock']), User::factory()->create(['role' => 'super_admin'])] as $user) {
            $this->actingAs($user)->get(route('messages'))->assertOk()->assertDontSee('John Doe')->assertDontSee('Bernardo Galaviz');
            $this->get(route('notifications'))->assertOk();
            $this->getJson(route('notifications.header'))->assertOk()->assertJson(['messages' => 0]);
        }
    }

    public function test_a_private_message_is_seen_only_by_the_two_people(): void
    {
        $this->actingAs($this->cashier)->postJson(route('messages.store'), ['to' => $this->admin->uuid, 'body' => 'Please send <b>change</b>'])->assertOk();
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'staff_messages', 'action' => 'upsert']);

        $this->assertSame([1, 0, 0], [$this->unread($this->admin), $this->unread($this->manager), $this->unread($this->cashier)]);
        $this->actingAs($this->manager)->get(route('messages', ['with' => $this->cashier->uuid]))->assertOk()->assertDontSee('Please send');
        $this->getJson(route('messages.fresh', ['with' => $this->admin->uuid, 'after' => 0]))->assertOk()->assertJson(['html' => '', 'last' => 0]);

        // The admin opens Messages: the unread conversation is in front, and is now read
        $this->actingAs($this->admin)->get(route('messages'))->assertOk()->assertSee('Please send <b>change</b>')->assertDontSee('<b>change</b>', false);
        $this->assertSame(0, $this->unread($this->admin));
    }

    public function test_a_message_to_everyone_is_unread_for_each_person_until_they_open_it(): void
    {
        $this->actingAs($this->admin)->postJson(route('messages.store'), ['to' => 'all', 'body' => 'Shop closes at 9'])->assertOk();
        $this->assertSame([0, 1, 1], [$this->unread($this->admin), $this->unread($this->cashier), $this->unread($this->manager)]);

        $this->actingAs($this->cashier)->getJson(route('messages.fresh', ['with' => 'all', 'after' => 0]))->assertOk()
            ->assertJson(['last' => StaffMessage::sole()->id])->assertSee('Shop closes at 9')->assertSee('Asad Admin');
        $this->assertSame([0, 1], [$this->unread($this->cashier), $this->unread($this->manager)]);
    }

    public function test_bad_messages_are_refused(): void
    {
        $this->actingAs($this->admin);
        $this->postJson(route('messages.store'), ['to' => 'all', 'body' => '   '])->assertUnprocessable();
        $this->postJson(route('messages.store'), ['to' => 'all', 'body' => str_repeat('a', 1001)])->assertUnprocessable();
        $this->postJson(route('messages.store'), ['to' => $this->admin->uuid, 'body' => 'me'])->assertUnprocessable();
        $this->postJson(route('messages.store'), ['to' => (string) Str::uuid(), 'body' => 'nobody'])->assertUnprocessable();
        $this->cashier->forceFill(['is_active' => false])->save();
        $this->postJson(route('messages.store'), ['to' => $this->cashier->uuid, 'body' => 'gone'])->assertUnprocessable();
        $this->assertSame(0, StaffMessage::count());
    }

    public function test_a_message_from_another_pc_arrives_and_an_unknown_recipient_never_makes_it_public(): void
    {
        $row = fn (?string $to) => ['uuid' => (string) Str::uuid(), 'sender_uuid' => $this->cashier->uuid, 'sender_name' => 'Ali Cashier', 'recipient_uuid' => $to,
            'body' => 'From the counter', 'sent_at' => now()->toDateTimeString(), 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()];

        foreach ([$row($this->admin->uuid), $row((string) Str::uuid())] as $r) {
            $this->assertTrue(app(SyncService::class)->applyChange(['table' => 'staff_messages', 'uuid' => $r['uuid'], 'row' => $r]));
        }

        $this->assertSame([1, 0], [$this->unread($this->admin), $this->unread($this->manager)]);
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'staff_messages']);
    }

    public function test_low_stock_is_new_again_only_when_another_product_or_a_restocked_one_runs_low(): void
    {
        $sugar = $this->product('Sugar', 3);
        $this->product('Rice', 0);
        $this->product('Tea', 90);

        $bell = $this->bell($this->admin);
        $this->assertSame(['1 product is low on stock', 'Sugar', true], [$bell['low-stock']['title'], $bell['low-stock']['text'], $bell['low-stock']['unread']]);
        $this->assertSame('1 product is out of stock', $bell['out-of-stock']['title']);
        $this->assertCount(0, $this->bell($this->cashier));

        $this->actingAs($this->admin)->get(route('notifications.open', 'low-stock'))->assertRedirect(route('low-stocks'));
        $this->assertFalse($this->bell($this->admin)['low-stock']['unread']);
        $this->assertTrue($this->bell($this->admin)['out-of-stock']['unread']);

        $sugar->update(['quantity' => 2]);
        $this->assertFalse($this->bell($this->admin)['low-stock']['unread']);

        $sugar->update(['quantity' => 50]);
        $this->assertFalse($this->bell($this->admin)->has('low-stock'));
        $sugar->update(['quantity' => 2]);
        $this->assertTrue($this->bell($this->admin)['low-stock']['unread']);
    }

    public function test_the_admin_hears_about_the_day_and_requests_and_the_cashier_gets_the_answer(): void
    {
        $day = CashSession::create(['opened_by' => $this->cashier->id, 'opened_at' => now()->subHours(5), 'status' => 'open', 'opening_cash' => 500]);
        $day->update(['closed_by' => $this->cashier->id, 'closed_at' => now(), 'status' => 'closed', 'expected_cash' => 1000, 'counted_cash' => 800, 'difference' => -200]);
        $request = PurchaseRequest::create(['request_no' => 'PR-1', 'user_id' => $this->cashier->id, 'product_name' => 'Rice', 'quantity' => 10, 'status' => 'pending', 'requested_at' => now()]);

        $bell = $this->bell($this->admin);
        $this->assertSame('Ali Cashier closed the day', $bell["day-closed:{$day->uuid}"]['title']);
        $this->assertStringContainsString('200', $bell["day-closed:{$day->uuid}"]['text']);
        $this->assertStringContainsString('short', $bell["day-closed:{$day->uuid}"]['text']);
        $this->assertTrue($bell->has("day-opened:{$day->uuid}"));
        $this->assertSame('Rice, quantity 10', $bell["request:{$request->uuid}"]['text']);
        $this->assertCount(0, $this->bell($this->cashier));   // their own doings are no news

        // Every notification leads to a page this person may open
        foreach ($bell as $n) {
            $this->actingAs($this->admin)->get($n['url'])->assertOk();
        }

        $request->update(['status' => 'rejected', 'reply' => 'Next week', 'handled_by' => $this->admin->id, 'handled_at' => now()]);
        $answer = $this->bell($this->cashier)["answer:{$request->uuid}"];
        $this->assertSame(['Your request: Not ordered', 'Rice. Next week'], [$answer['title'], $answer['text']]);
        $this->actingAs($this->cashier)->get($answer['url'])->assertOk();

        $this->actingAs($this->admin)->postJson(route('notifications.read'))->assertOk();
        $this->getJson(route('notifications.header'))->assertOk()->assertJson(['notifications' => 0]);
        $this->assertCount(1, $this->bell($this->cashier)->where('unread', true));
    }
}
