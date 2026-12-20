<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_only_shows_authenticated_user_notifications_and_forbids_others(): void
    {
        $userA = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);
        $userB = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        $notifA1 = NotificationLog::create([
            'user_id' => $userA->id,
            'channel' => 'email',
            'type' => 'booking_created',
            'title' => 'Notif A1',
            'message' => 'Pesan untuk user A',
            'action_url' => '/booking/1',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        NotificationLog::create([
            'user_id' => $userA->id,
            'channel' => 'email',
            'type' => 'payment_success',
            'title' => 'Notif A2 (Sudah Dibaca)',
            'message' => 'Pesan lama untuk user A',
            'status' => 'sent',
            'sent_at' => now(),
            'read_at' => now(),
        ]);

        $notifB = NotificationLog::create([
            'user_id' => $userB->id,
            'channel' => 'email',
            'type' => 'booking_created',
            'title' => 'Notif B Rahasia',
            'message' => 'Pesan milik user B',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $response = $this->getJson('/api/v1/notifications');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['title' => 'Notif B Rahasia']);

        $unreadResponse = $this->getJson('/api/v1/notifications?unread_only=1');
        $unreadResponse->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $notifA1->id);

        // User A cannot mark User B's notification as read
        $this->patchJson("/api/v1/notifications/{$notifB->id}/read")
            ->assertStatus(403);
    }

    public function test_mark_single_and_read_all_resets_unread_count_to_zero(): void
    {
        $user = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        $n1 = NotificationLog::create([
            'user_id' => $user->id,
            'channel' => 'email',
            'type' => 'booking_created',
            'title' => 'Notifikasi 1',
            'message' => 'Pesan 1',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        NotificationLog::create([
            'user_id' => $user->id,
            'channel' => 'email',
            'type' => 'payment_success',
            'title' => 'Notifikasi 2',
            'message' => 'Pesan 2',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/notifications/{$n1->id}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.is_read', true)
            ->assertJsonPath('meta.unread_count', 1);

        $this->postJson('/api/v1/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('data.updated_count', 1)
            ->assertJsonPath('meta.unread_count', 0);

        $this->getJson('/api/v1/notifications')
            ->assertStatus(200)
            ->assertJsonPath('meta.unread_count', 0);
    }

    public function test_login_rate_limit_rejects_sixth_request_within_one_minute_with_429(): void
    {
        $testIp = '10.20.30.40';
        RateLimiter::clear(md5('auth-strict'.$testIp));

        User::factory()->create([
            'email' => 'ratelimit@example.com',
            'password' => Hash::make('password123'),
            'role' => 'penyewa',
            'status' => 'active',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => $testIp])
                ->postJson('/api/v1/auth/login', [
                    'email' => 'ratelimit@example.com',
                    'password' => 'wrong-password',
                ]);

            $this->assertNotEquals(429, $res->getStatusCode(), "Request ke-{$i} seharusnya belum kena rate limit.");
        }

        $sixthResponse = $this->withServerVariables(['REMOTE_ADDR' => $testIp])
            ->postJson('/api/v1/auth/login', [
                'email' => 'ratelimit@example.com',
                'password' => 'wrong-password',
            ]);

        $sixthResponse->assertStatus(429)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('code', 'RATE_LIMIT_EXCEEDED')
            ->assertHeader('Retry-After');
    }

    public function test_user_can_list_and_revoke_other_device_session_with_204(): void
    {
        $user = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);
        $otherUser = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        $tokenPrimary = $user->createToken('Chrome Desktop', ['*'], now()->addDays(7));
        $tokenSecondary = $user->createToken('Android Mobile', ['*'], now()->addDays(7));
        $otherUserToken = $otherUser->createToken('iPad Pro', ['*'], now()->addDays(7));

        $sessionsRes = $this->withToken($tokenPrimary->plainTextToken)
            ->getJson('/api/v1/auth/sessions');

        $sessionsRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(2, 'data');

        // Cannot revoke another user's session
        $this->withToken($tokenPrimary->plainTextToken)
            ->deleteJson('/api/v1/auth/sessions/'.$otherUserToken->accessToken->id)
            ->assertStatus(403);

        // Revoke own secondary device session
        $this->withToken($tokenPrimary->plainTextToken)
            ->deleteJson('/api/v1/auth/sessions/'.$tokenSecondary->accessToken->id)
            ->assertStatus(204);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $tokenSecondary->accessToken->id,
        ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $tokenPrimary->accessToken->id,
        ]);
    }

    public function test_user_can_logout_all_devices(): void
    {
        $user = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        $t1 = $user->createToken('Laptop A', ['*'], now()->addDays(7));
        $user->createToken('HP B', ['*'], now()->addDays(7));

        $this->withToken($t1->plainTextToken)
            ->postJson('/api/v1/auth/logout-all')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.revoked_count', 2);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_web_navbar_shows_notifications_and_profile_manages_active_sessions(): void
    {
        $user = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        NotificationLog::create([
            'user_id' => $user->id,
            'channel' => 'email',
            'type' => 'booking_created',
            'title' => 'Booking Baru Web',
            'message' => 'Silakan bayar DP.',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $token = $user->createToken('iPhone 15 Pro', ['*'], now()->addDays(7));

        $this->actingAs($user)
            ->get('/profile')
            ->assertStatus(200)
            ->assertSee('Booking Baru Web')
            ->assertSee('Perangkat &amp; Sesi Aktif', false)
            ->assertSee('iPhone 15 Pro')
            ->assertSee('Cabut Akses');

        $this->actingAs($user)
            ->post('/notifications/read-all')
            ->assertRedirect();

        $this->assertSame(0, NotificationLog::where('user_id', $user->id)->unread()->count());

        $this->actingAs($user)
            ->delete('/profile/sessions/'.$token->accessToken->id)
            ->assertRedirect();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    }
}
