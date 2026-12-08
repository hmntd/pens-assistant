<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Models\UserNotificationChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_notification_settings_page(): void
    {
        $response = $this->get('/settings/notifications');

        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_can_view_notification_settings_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/settings/notifications');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('settings/Notifications')
            ->has('channels')
            ->where('userEmail', $user->email)
        );
    }

    public function test_user_can_update_notification_channels_and_preferences(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->put('/settings/notifications', [
            'email_enabled' => true,
            'telegram_enabled' => true,
            'telegram_chat_id' => '987654321',
            'notify_calc_completed' => true,
            'notify_document_processed' => true,
            'notify_system_alerts' => false,
            'notify_pension_updates' => true,
        ]);

        $response->assertRedirect('/settings/notifications');
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('user_notification_channels', [
            'user_id' => $user->id,
            'telegram_enabled' => true,
            'telegram_chat_id' => '987654321',
            'notify_system_alerts' => false,
            'notify_pension_updates' => true,
        ]);
    }

    public function test_user_can_send_test_notification_to_channel(): void
    {
        Http::fake();

        $user = User::factory()->create();
        UserNotificationChannel::create([
            'user_id' => $user->id,
            'telegram_enabled' => true,
            'telegram_chat_id' => '123456789',
        ]);

        $response = $this->actingAs($user)->postJson('/settings/notifications/test', [
            'channel' => 'telegram',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
    }

    public function test_user_can_send_test_email_notification(): void
    {
        /** @var ArrayTransport $transport */
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $transport->flush();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/settings/notifications/test', [
            'channel' => 'email',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $messages = $transport->messages();
        $this->assertCount(1, $messages);
        $this->assertSame($user->email, $messages->first()->getEnvelope()->getRecipients()[0]->getAddress());
    }

    public function test_resend_mailer_transport_can_be_resolved(): void
    {
        config()->set('services.resend.key', 're_test_123456789');
        Mail::purge('resend');

        $transport = Mail::mailer('resend')->getSymfonyTransport();

        $this->assertInstanceOf(ResendTransport::class, $transport);
    }
}
