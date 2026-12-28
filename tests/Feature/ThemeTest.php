<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DarkTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Theme button: light / dark and the main colour, remembered in cookies on this PC. */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_is_light_until_dark_is_chosen(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/units')->assertOk()->assertSee('data-ui-mode="light" data-ui-accent="gold"', false)
            ->assertSee('id="theme-panel"', false)->assertDontSee('.dark.css', false);

        $this->withUnencryptedCookies(['ui_mode' => 'dark', 'ui_accent' => 'green'])->get('/units')->assertOk()
            ->assertSee('data-ui-mode="dark" data-ui-accent="green"', false)
            ->assertSee('css/pos-pro.dark.css', false)
            ->assertSee('<link media="print" rel="stylesheet" href="' . asset('assets/css/style.css'), false);   // paper stays light
    }

    public function test_strange_cookie_values_fall_back_and_the_sign_in_page_stays_as_it_is(): void
    {
        $this->withUnencryptedCookies(['ui_mode' => '"><script>', 'ui_accent' => 'x'])
            ->actingAs(User::factory()->create(['role' => 'admin']))->get('/units')
            ->assertSee('data-ui-mode="light" data-ui-accent="gold"', false);

        auth()->logout();
        $this->withUnencryptedCookies(['ui_mode' => 'dark'])->get('/signin')->assertOk()->assertDontSee('.dark.css', false);
    }

    public function test_colours_are_turned_round_but_coloured_buttons_are_kept(): void
    {
        $this->assertSame('.a{color: #ced4df; background: #162031}', DarkTheme::css('.a{color: #1d2433; background: #fff}'));
        $this->assertSame('.b{color:#fff;background:#8a6420}', DarkTheme::css('.b{color:#fff;background:#8a6420}'));
        $this->assertSame('.c{color:#1c1406;background:#d2a75a}', DarkTheme::css('.c{color:#1c1406;background:#d2a75a}'));
        $this->assertSame('.d{background:url("data:image/svg+xml,%23fff")}', DarkTheme::css('.d{background:url("data:image/svg+xml,%23fff")}'));
    }

    public function test_the_ready_made_dark_stylesheets_are_up_to_date(): void
    {
        foreach (DarkTheme::SHEETS as $sheet) {
            $this->assertTrue(
                DarkTheme::css(file_get_contents(public_path("assets/$sheet"))) === str_replace("\r\n", "\n", file_get_contents(public_path('assets/' . DarkTheme::darkPath($sheet)))),
                "$sheet was changed. Run: php artisan theme:dark"
            );
        }
    }
}
