<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A user only sees the customer buttons that will work for them. */
class CustomerButtonsTest extends TestCase
{
    use RefreshDatabase;

    private const LIST_BUTTONS = ['add-customer', 'data-customer-edit data-id', 'title="Receive payment"', 'title="Statement"'];

    private const LEDGER_BUTTONS = ['Receive payment', 'receive-payment', '/statement"', 'title="Receipt"'];

    private function customer(): Customer
    {
        $customer = Customer::create(['name' => 'Ali', 'phone' => '03001234567', 'is_active' => true]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post("/customers/{$customer->id}/payments", ['amount' => 100, 'payment_method' => 'cash', 'confirm_advance' => 1])->assertSessionHasNoErrors();

        return $customer;
    }

    private function squash(string $html): string
    {
        return preg_replace('/\s+/', ' ', $html);
    }

    public function test_a_cashier_sees_the_customers_but_no_button_that_would_be_refused(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->create(['role' => 'cashier']));

        $list = $this->squash($this->get('/customers')->assertOk()->assertSee('Ali')->assertSee('title="Ledger"', false)->getContent());
        foreach (self::LIST_BUTTONS as $button) {
            $this->assertStringNotContainsString($button, $list);
        }

        // ?pay=1 must not try to open a form that is not there
        $ledger = $this->squash($this->get("/customers/{$customer->id}/ledger?pay=1")->assertOk()->getContent());
        foreach (self::LEDGER_BUTTONS as $button) {
            $this->assertStringNotContainsString($button, $ledger);
        }

        $this->postJson('/pos/customers', ['name' => 'Bilal', 'phone' => '03007654321'])->assertCreated();
        $this->post('/customers', ['name' => 'C', 'phone' => '03007654322'])->assertForbidden();
        $this->put("/customers/{$customer->id}", ['name' => 'X', 'phone' => '03001234567'])->assertForbidden();
    }

    public function test_a_manager_and_an_admin_keep_every_button(): void
    {
        $customer = $this->customer();

        foreach (['manager', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));

            $list   = $this->squash($this->get('/customers')->assertOk()->getContent());
            $ledger = $this->squash($this->get("/customers/{$customer->id}/ledger")->assertOk()->getContent());

            foreach (self::LIST_BUTTONS as $button) {
                $this->assertStringContainsString($button, $list, $role);
            }
            foreach (self::LEDGER_BUTTONS as $button) {
                $this->assertStringContainsString($button, $ledger, $role);
            }
        }
    }
}
