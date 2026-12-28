<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\User;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/** Step 1 of purchases: suppliers, their opening balance, who may do what, and sync. */
class SupplierTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function form(array $override = []): array
    {
        return $override + [
            'name' => 'Ali Traders', 'company' => 'Ali & Sons', 'phone' => '03001234567',
            'email' => '', 'city' => 'Peshawar', 'address' => 'Main Bazaar', 'is_active' => 1, 'notes' => '',
        ];
    }

    // ------------------------------------------------------------------ add / edit

    public function test_admin_adds_a_supplier_with_an_opening_balance_as_the_first_ledger_line(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('suppliers.store'), $this->form([
            'name' => '  Ali Traders ', 'phone' => '0300-123 4567', 'opening_balance' => '2500',
        ]))->assertSessionHasNoErrors()->assertSessionHas('status', 'Supplier added.');

        $supplier = Supplier::firstOrFail();
        $this->assertSame('Ali Traders', $supplier->name);
        $this->assertSame('03001234567', $supplier->phone);
        $this->assertNull($supplier->email);   // an empty box is stored as nothing, not ""
        $this->assertDatabaseHas('supplier_ledger', [
            'supplier_id' => $supplier->id, 'type' => 'opening', 'amount' => 2500, 'user_id' => $admin->id,
        ]);
        $this->assertSame(2500.0, $supplier->currentBalance());

        foreach (['suppliers', 'supplier_ledger'] as $table) {
            $this->assertDatabaseHas('sync_queue', ['table_name' => $table, 'action' => 'upsert']);
        }
    }

    public function test_no_opening_balance_means_no_ledger_line(): void
    {
        $this->actingAs($this->user('admin'))->post(route('suppliers.store'), $this->form(['phone' => '', 'opening_balance' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Supplier::firstOrFail()->phone);
        $this->assertDatabaseCount('supplier_ledger', 0);
        $this->assertSame(0.0, Supplier::firstOrFail()->currentBalance());
    }

    public function test_wrong_input_is_refused(): void
    {
        $admin = $this->user('admin');
        Supplier::create(['name' => 'Old', 'phone' => '03001234567', 'is_active' => true]);

        $cases = [
            'name'            => ['name' => '   '],
            'phone'           => ['phone' => '12345'],
            'email'           => ['email' => 'not-an-email'],
            'opening_balance' => ['opening_balance' => '-5'],
        ];

        foreach ($cases as $field => $override) {
            $this->actingAs($admin)->post(route('suppliers.store'), $this->form($override + ['phone' => '03119876543']))
                ->assertSessionHasErrors($field);
        }

        // Same phone as an existing supplier (written differently).
        $this->actingAs($admin)->post(route('suppliers.store'), $this->form(['phone' => '0300 1234567']))
            ->assertSessionHasErrors(['phone' => 'A supplier with this phone number already exists.']);

        $this->assertSame(1, Supplier::count());
        $this->assertDatabaseCount('supplier_ledger', 0);
    }

    public function test_editing_keeps_the_balance_and_may_keep_the_same_phone(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('suppliers.store'), $this->form(['opening_balance' => 1000]));
        $supplier = Supplier::firstOrFail();

        $this->actingAs($admin)->put(route('suppliers.update', $supplier), $this->form([
            'name' => 'Ali Traders Ltd', 'is_active' => 0, 'opening_balance' => 999999,
        ]))->assertSessionHasNoErrors()->assertSessionHas('status', 'Supplier updated.');

        $supplier->refresh();
        $this->assertSame('Ali Traders Ltd', $supplier->name);
        $this->assertFalse($supplier->is_active);
        $this->assertSame(1000.0, $supplier->currentBalance());
        $this->assertDatabaseCount('supplier_ledger', 1);
    }

    public function test_ledger_lines_can_never_be_edited_or_deleted(): void
    {
        $supplier = Supplier::create(['name' => 'Ali', 'is_active' => true]);
        $line = SupplierLedger::create([
            'supplier_id' => $supplier->id, 'type' => 'opening', 'amount' => 100, 'entry_date' => now(),
        ]);

        try {
            $line->update(['amount' => 5]);
            $this->fail('A ledger line was edited.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $line->delete();
    }

    // ------------------------------------------------------------------ pages

    public function test_the_pages_show_real_suppliers_and_balances(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('suppliers.store'), $this->form(['opening_balance' => 2500]));
        $this->actingAs($admin)->post(route('suppliers.store'), $this->form([
            'name' => 'Khan Wholesale', 'phone' => '03111111111', 'company' => '',
        ]));
        $ali = Supplier::where('name', 'Ali Traders')->firstOrFail();

        $this->actingAs($admin)->get(route('suppliers'))->assertOk()
            ->assertSee('Ali Traders')->assertSee('Khan Wholesale')->assertSee('Add New Supplier')
            ->assertSee('Total you owe suppliers')->assertSee('2,500.00')
            ->assertDontSee('Thomas');   // nothing left of the theme's sample suppliers

        $this->actingAs($admin)->get(route('suppliers.ledger', $ali))->assertOk()
            ->assertSee('Opening balance')->assertSee('You owe this supplier')->assertSee('2,500.00');

        $this->actingAs($admin)->get(route('index'))->assertOk()->assertSeeInOrder(['2', 'Suppliers']);
    }

    // ------------------------------------------------------------------ who may do what

    public function test_roles(): void
    {
        $supplier = Supplier::create(['name' => 'Ali', 'is_active' => true]);

        // Cashier: does not see suppliers at all.
        $cashier = $this->user('cashier');
        $this->actingAs($cashier)->get(route('suppliers'))->assertForbidden();
        $this->actingAs($cashier)->get(route('suppliers.ledger', $supplier))->assertForbidden();
        $this->actingAs($cashier)->post(route('suppliers.store'), $this->form())->assertForbidden();

        // Stock: may look, may not add or edit.
        $stock = $this->user('stock');
        $this->actingAs($stock)->get(route('suppliers'))->assertOk()->assertDontSee('Add New Supplier');
        $this->actingAs($stock)->post(route('suppliers.store'), $this->form())->assertForbidden();
        $this->actingAs($stock)->put(route('suppliers.update', $supplier), $this->form())->assertForbidden();

        // Manager: may add and edit.
        $manager = $this->user('manager');
        $this->actingAs($manager)->post(route('suppliers.store'), $this->form())->assertSessionHasNoErrors();
        $this->actingAs($manager)->put(route('suppliers.update', $supplier), $this->form(['phone' => '03222222222']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Supplier::count());
    }

    public function test_a_counter_pc_only_shows_suppliers(): void
    {
        $admin = $this->user('admin');
        $supplier = Supplier::create(['name' => 'Ali', 'is_active' => true]);
        SyncService::put('device_role', 'counter');

        $this->actingAs($admin)->get(route('suppliers'))->assertOk()
            ->assertSee('Suppliers are added and edited on the office PC')->assertDontSee('Add New Supplier');
        $this->actingAs($admin)->post(route('suppliers.store'), $this->form())->assertSessionHasErrors('supplier');
        $this->actingAs($admin)->put(route('suppliers.update', $supplier), $this->form())->assertSessionHasErrors('supplier');

        $this->assertSame(1, Supplier::count());
    }

    // ------------------------------------------------------------------ sync

    public function test_a_supplier_and_its_ledger_arrive_from_another_pc(): void
    {
        $supplierUuid = (string) Str::uuid();
        $lineUuid = (string) Str::uuid();
        $stamp = '2026-12-17 10:00:00';

        $line = [
            'uuid' => $lineUuid, 'supplier_uuid' => $supplierUuid, 'user_uuid' => null, 'type' => 'opening',
            'amount' => '3000.00', 'note' => 'Opening balance', 'entry_date' => $stamp,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ];

        // The line arrived before its supplier: it waits instead of being saved without one.
        try {
            SupplierLedger::applyFromServer($line, true);
            $this->fail('A ledger line was saved without its supplier.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Waiting for Supplier', $e->getMessage());
        }

        Supplier::applyFromServer([
            'uuid' => $supplierUuid, 'name' => 'Ali Traders', 'company' => null, 'phone' => '03001234567',
            'email' => null, 'address' => null, 'city' => 'Peshawar', 'is_active' => 1, 'notes' => null,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ], true);
        SupplierLedger::applyFromServer($line, true);

        $supplier = Supplier::where('uuid', $supplierUuid)->firstOrFail();
        $this->assertSame('Peshawar', $supplier->city);
        $this->assertSame(3000.0, $supplier->currentBalance());

        // A line that came back changed is ignored: the ledger is append-only.
        SupplierLedger::applyFromServer(array_merge($line, ['amount' => '1.00']), true);
        $this->assertSame(3000.0, $supplier->currentBalance());

        // Nothing that arrived from another PC is sent back to the server.
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'suppliers']);
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'supplier_ledger']);
    }

    public function test_the_ledger_is_pulled_after_its_supplier(): void
    {
        $tables = array_keys(SyncService::MODELS);

        $this->assertLessThan(array_search('supplier_ledger', $tables, true), array_search('suppliers', $tables, true));
        $this->assertContains('suppliers', config('sync.office_only'));
        $this->assertContains('supplier_ledger', config('sync.office_only'));
    }
}
