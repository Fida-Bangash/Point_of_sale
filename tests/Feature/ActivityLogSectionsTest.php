<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\CashSessionService;
use App\Services\ServerAccounts;
use App\Support\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/** The Activity Log split into the parts of the shop, and its page numbers. */
class ActivityLogSectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Boss']);
        $this->admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($this->admin);
    }

    public function test_every_logged_type_belongs_to_a_section(): void
    {
        foreach (ActivityLogger::WATCH as [$type]) {
            $this->assertNotSame(ActivityLog::OTHER, ActivityLog::sectionOf($type), "\"{$type}\" is in no section");
        }
    }

    public function test_a_section_shows_only_its_own_entries_and_counts_the_others(): void
    {
        ActivityLogger::record('created', 'sale', null, 'INV-ONE');
        ActivityLogger::record('created', 'sale return', null, 'RET-ONE');
        ActivityLogger::record('updated', 'product', null, 'Cola');
        ActivityLogger::record('created', 'something new', null, 'Mystery');

        $this->get(route('activity-log', ['section' => 'sales']))->assertOk()
            ->assertSee('INV-ONE')->assertSee('RET-ONE')->assertDontSee('Cola')->assertDontSee('Mystery')
            ->assertViewHas('counts', fn (array $c) => $c['sales'] === 2 && $c['products'] === 1 && $c['other'] === 1);
        $this->get(route('activity-log', ['section' => 'sales', 'type' => 'sale return']))->assertSee('RET-ONE')->assertDontSee('INV-ONE');
        $this->get(route('activity-log', ['section' => 'other']))->assertSee('Mystery')->assertDontSee('INV-ONE');

        // A type left over from another section does not empty the list
        $this->get(route('activity-log', ['section' => 'sales', 'type' => 'product']))->assertSee('INV-ONE');
        $this->get(route('activity-log', ['section' => 'nonsense']))->assertSessionHasErrors('section');
    }

    public function test_page_numbers_keep_the_section_and_the_page_size(): void
    {
        foreach (range(1, 60) as $i) {
            ActivityLogger::record('created', 'sale', null, sprintf('INV-%03d', $i));
        }

        $this->get(route('activity-log', ['section' => 'sales', 'per' => 25]))->assertOk()
            ->assertSee('1 - 25 of 60 items')->assertSee('INV-060')->assertDontSee('INV-035')
            ->assertSee('section=sales&amp;per=25&amp;page=2', false)
            ->assertDontSee('<svg class="w-5 h-5"', false);
        $this->get(route('activity-log', ['section' => 'sales', 'per' => 25, 'page' => 3]))
            ->assertSee('51 - 60 of 60 items')->assertSee('INV-001');
        $this->get(route('activity-log', ['per' => 7]))->assertSessionHasErrors('per');
    }

    public function test_cash_entries_and_day_corrections_are_logged(): void
    {
        $service = app(CashSessionService::class);
        $day = $service->open(1000, $this->admin->id);
        $service->addMovement($day, 'out', 200, 'Tea and milk', $this->admin->id);
        $service->close($day, 790, '10 short', $this->admin->id);
        $service->adjustClosed($day, 10, 'Found it', $this->admin->id);

        $this->get(route('activity-log', ['section' => 'cash']))->assertOk()
            ->assertSee('Cash out 200.00')->assertSee('Tea and milk')->assertSee('corrected by 10.00')->assertSee('Found it');
    }

    public function test_a_changed_user_is_logged_without_the_password(): void
    {
        $cashier = User::factory()->create(['name' => 'Ali', 'email' => 'ali@example.test', 'phone' => '03001234567']);
        $cashier->forceFill(['role' => 'cashier', 'is_active' => true])->save();
        $this->mock(ServerAccounts::class, fn (MockInterface $m) => $m->shouldReceive('update')->once()->andReturn($cashier));

        $this->put(route('users.update', $cashier), [
            'name' => 'Ali', 'email' => 'ali@example.test', 'phone' => '03001234567', 'role' => 'manager', 'is_active' => 1,
            'password' => 'New-Secret-991!', 'password_confirmation' => 'New-Secret-991!', 'actor_password' => 'password',
        ])->assertSessionHasNoErrors();

        $log = ActivityLog::query()->where('subject_uuid', $cashier->uuid)->where('action', 'updated')->firstOrFail();
        $this->assertSame(['role' => ['cashier', 'manager'], 'password' => [null, 'changed']], $log->changeList());
    }
}
