<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function deadLetter(string $id = 'sbx_dead'): WebhookEvent
    {
        $this->deliver('sandbox', $this->sandboxEvent($id, 3))->assertOk();

        foreach ([31, 61] as $wait) {
            $this->travel($wait)->seconds();
            $this->artisan('webhooks:retry-due')->assertSuccessful();
        }

        return WebhookEvent::where('event_id', $id)->sole();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/events')->assertRedirect('/login');
        $this->post('/events/x/replay')->assertRedirect('/login');
    }

    public function test_login_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com']);

        $this->post('/login', ['email' => 'a@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'password'])->assertRedirect('/events');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_dashboard_shows_counts_for_events_duplicates_and_failures(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_ok'))->assertOk();
        $this->deliver('payments', $this->paymentEvent('evt_ok'))->assertOk();
        $this->deliver('payments', $this->paymentEvent('evt_x'), 'bad')->assertStatus(401);
        $this->deadLetter();

        $this->actingAs(User::factory()->create())->get('/events')
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['received'] === 2 && $s['processed'] === 1 && $s['duplicates'] === 1
                && $s['dead'] === 1 && $s['rejected'] === 1 && $s['attempts'] === 4)
            ->assertSee('Webhook events')
            ->assertSee('Abdallah Elhasany')
            ->assertSee('عبدالله الحسني')
            ->assertSee('Bad signature');
    }

    public function test_filters_by_status_provider_and_search(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_findme', 'invoice.paid'))->assertOk();
        $this->deliver('shipping', ['event_id' => 'ship_1', 'event' => 'shipment.created', 'sequence' => 1, 'shipment' => ['id' => 's1']])->assertOk();
        $this->deadLetter('sbx_dead');
        $this->actingAs(User::factory()->create());

        $this->get('/events?status=dead_letter')->assertSee('sbx_dead')->assertDontSee('evt_findme');
        $this->get('/events?provider=shipping')->assertSee('ship_1')->assertDontSee('evt_findme');
        $this->get('/events?q=findme')->assertSee('evt_findme')->assertDontSee('ship_1');
        $this->get('/events?status=bogus')->assertSessionHasErrors('status');
    }

    public function test_detail_page_lists_attempts_deliveries_and_errors(): void
    {
        $event = $this->deadLetter();
        $this->deliver('sandbox', $this->sandboxEvent('sbx_dead', 3))->assertOk()->assertJsonPath('status', 'duplicate');

        $this->actingAs(User::factory()->create())->get("/events/{$event->id}")
            ->assertOk()
            ->assertSee('Dead letter')
            ->assertSee('Simulated downstream failure')
            ->assertSee('Duplicate ignored')
            ->assertDontSee('Replay event');
    }

    public function test_admin_sees_the_replay_button_only_on_dead_letters(): void
    {
        $dead = $this->deadLetter('sbx_dead');
        $this->deliver('payments', $this->paymentEvent('evt_ok'))->assertOk();
        $ok = WebhookEvent::where('event_id', 'evt_ok')->sole();

        $this->actingAs(User::factory()->admin()->create());

        $this->get("/events/{$dead->id}")->assertSee('Replay event');
        $this->get("/events/{$ok->id}")->assertDontSee('Replay event');
    }

    public function test_themed_404_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/events/does-not-exist')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Back to events');
    }

    public function test_the_stylesheet_is_built_and_uses_the_house_palette(): void
    {
        $css = file_get_contents(public_path('css/app.css'));

        foreach (['#3368A0', '#66A3BF', '#C8DFDB', '#F2EFE7'] as $hex) {
            $this->assertStringContainsString($hex, $css);
        }
        $this->assertStringNotContainsString('cdn.tailwindcss.com', view('layouts.app')->render());
    }
}
