<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The POS page starts with the sidebar collapsed, every other page with it open, whatever was clicked before. */
class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_pos_page_starts_collapsed(): void
    {
        foreach (['admin', 'manager', 'cashier'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(route('pos'))->assertOk()->assertSee('<body class="pos-screen mini-sidebar">', false);
            $this->get(route('index'))->assertOk()->assertSee('<body class="">', false);
            $this->get(route('messages'))->assertOk()->assertSee('<body class="">', false);
        }
    }
}
