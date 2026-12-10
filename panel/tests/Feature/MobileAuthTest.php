<?php

namespace Tests\Feature;

use App\Models\AdminDeviceToken;
use App\Models\ChatMessage;
use App\Models\Client;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAuthTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'role' => 'admin', 'is_active' => true])->save();

        return $user->refresh();
    }

    public function test_mobile_device_token_resumes_session_after_idle_and_provides_notifications(): void
    {
        $admin = $this->admin();

        // Unauthenticated requests cannot issue a device token or read mobile notifications.
        $this->postJson('/api/mobile/device-token')->assertUnauthorized();
        $this->getJson('/api/mobile/notifications')->assertUnauthorized();

        // Issue device token once authenticated via OTP/session.
        $issued = $this->actingAs($admin)->postJson('/api/mobile/device-token', [
            'device_name' => 'Pixel 8 Pro',
        ])->assertOk();

        $token = $issued->json('token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('admin_device_tokens', ['user_id' => $admin->id, 'device_name' => 'Pixel 8 Pro']);

        // Create a pending order, open ticket, and unread client chat.
        $client = Client::create(['name' => 'Rahim Hosting', 'email' => 'rahim@example.com']);
        $order = Order::create(['client_id' => $client->id, 'status' => 'pending', 'amount' => '3200.00', 'currency' => 'BDT']);
        $ticket = Ticket::create(['client_id' => $client->id, 'number' => 'TKT-1001', 'subject' => 'DNS issue', 'department' => 'support', 'status' => 'open', 'last_reply_at' => now()]);
        $chat = ChatMessage::create(['client_id' => $client->id, 'user_id' => null, 'message' => 'Hello admin, need urgent help']);

        // Mobile notifications work via Bearer token even when web session expired / logged out.
        $this->app['auth']->forgetGuards();
        $notif = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/mobile/notifications')
            ->assertOk();

        $notif->assertJsonPath('counts.pending_orders', 1)
            ->assertJsonPath('counts.awaiting_tickets', 1)
            ->assertJsonPath('counts.unread_chat', 1)
            ->assertJsonPath('latest.order.id', $order->id)
            ->assertJsonPath('latest.ticket.id', $ticket->id)
            ->assertJsonPath('latest.chat.id', $chat->id);

        // Resuming session via device token logs the admin back in without repeating OTP.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/session')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('user.id', $admin->id);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('id', $admin->id);

        // Revoking token prevents further session resumes.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson('/api/mobile/device-token')
            ->assertNoContent();
        $this->assertSame(0, AdminDeviceToken::where('user_id', $admin->id)->count());

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/session')
            ->assertUnauthorized();
    }

    public function test_disabling_admin_invalidates_mobile_device_token(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();

        $token = $this->actingAs($admin)->postJson('/api/mobile/device-token')->assertOk()->json('token');

        $this->actingAs($otherAdmin)->putJson("/api/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'admin',
            'is_active' => false,
        ])->assertOk();

        $this->assertSame(0, AdminDeviceToken::where('user_id', $admin->id)->count());

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/session')
            ->assertUnauthorized();
    }
}
