<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DuplicateNameNoticeTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'category' => ['/category-list', 'add-category', 'Category', 'slug'],
            'brand'    => ['/brand-list', 'add-brand', 'Brand', 'slug'],
            'unit'     => ['/units', 'add-unit', 'Unit', 'short_name'],
        ];
    }

    #[DataProvider('pages')]
    public function test_a_duplicate_name_is_explained_once_in_the_popup(string $url, string $form, string $what, string $second): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $row = ['_form' => $form, 'name' => 'Test <b>One</b>', $second => 'test-one', 'is_active' => 1];

        $this->post($url, $row)->assertSessionHasNoErrors();

        $page = $this->from($url)->followingRedirects()->post($url, $row)
            ->assertOk()
            ->assertSee("{$what} not saved")
            ->assertSee('named "Test <b>One</b>" already exists')   // escaped by assertSee: no HTML gets through
            ->assertDontSee('has already been taken');

        $this->assertSame(1, substr_count($page->getContent(), 'class="form-notice"'));
        if ($second === 'slug') {
            $page->assertDontSee('already uses the slug');
        }
    }

    #[DataProvider('pages')]
    public function test_a_duplicate_slug_or_short_name_is_explained(string $url, string $form, string $what, string $second): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $row = ['_form' => $form, 'name' => 'First', $second => 'abc', 'is_active' => 1];
        $this->post($url, $row);

        $this->from($url)->followingRedirects()->post($url, ['name' => 'Second'] + $row)
            ->assertSee('"abc"')->assertSee("{$what} not saved");
    }
}
