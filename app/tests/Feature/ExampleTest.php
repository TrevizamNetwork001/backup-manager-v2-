<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_shows_login_link_and_dashboard_stays_protected(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Backup Manager')
            ->assertSee(route('login'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_home_opens_dashboard(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('home'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_public_preview_starts_with_one_visible_simulated_slide(): void
    {
        $html = $this->get(route('home'))->assertOk()
            ->assertSee('Central de backups')
            ->assertDontSee('Exemplo ilustrativo')
            ->assertDontSee('Telegram')
            ->getContent();

        $document = new \DOMDocument;
        @$document->loadHTML($html, LIBXML_NONET);
        $slides = (new \DOMXPath($document))->query('//*[@data-preview-slide]');

        $this->assertSame(3, $slides->length);
        $this->assertFalse($slides->item(0)->hasAttribute('hidden'));
        $this->assertTrue($slides->item(1)->hasAttribute('hidden'));
        $this->assertTrue($slides->item(2)->hasAttribute('hidden'));
    }

    public function test_login_page_is_available(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }
}
