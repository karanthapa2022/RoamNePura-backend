<?php

namespace Tests\Feature;

use App\Mail\BookingStatusUpdated;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\AdminActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Carbon\Carbon;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    // ─── UNIT / FUNCTIONAL: Store Booking ─────────────────────────────

    public function test_public_can_create_booking_with_valid_data(): void
    {
        Notification::fake();

        $payload = [
            'name' => 'Karan Thapa',
            'email' => 'karan@example.com',
            'phone' => '+977-9800000000',
            'tour' => 'Everest Base Camp',
            'travel_date' => now()->addDays(30)->toDateString(),
            'travelers' => 2,
            'message' => 'Looking forward to the trek!',
        ];

        $response = $this->postJson('/api/bookings', $payload);

        $response->assertStatus(201)
            ->assertJsonStructure(['message', 'booking'])
            ->assertJsonPath('booking.name', 'Karan Thapa')
            ->assertJsonPath('booking.status', 'pending');

        $this->assertDatabaseHas('bookings', [
            'email' => 'karan@example.com',
            'tour' => 'Everest Base Camp',
        ]);
    }

    public function test_booking_requires_all_required_fields(): void
    {
        $response = $this->postJson('/api/bookings', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'name',
                'email',
                'phone',
                'tour',
                'travel_date',
                'travelers',
            ]);
    }

    public function test_booking_rejects_invalid_email(): void
    {
        $response = $this->postJson('/api/bookings', [
            'name' => 'Test User',
            'email' => 'not-an-email',
            'phone' => '1234567890',
            'tour' => 'Annapurna Circuit',
            'travel_date' => now()->addDays(10)->toDateString(),
            'travelers' => 1,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_booking_rejects_zero_travelers(): void
    {
        $response = $this->postJson('/api/bookings', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '1234567890',
            'tour' => 'Annapurna Circuit',
            'travel_date' => now()->addDays(10)->toDateString(),
            'travelers' => 0,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['travelers']);
    }

    public function test_booking_rejects_negative_travelers(): void
    {
        $response = $this->postJson('/api/bookings', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '1234567890',
            'tour' => 'Annapurna Circuit',
            'travel_date' => now()->addDays(10)->toDateString(),
            'travelers' => -3,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['travelers']);
    }

    public function test_booking_rejects_invalid_date(): void
    {
        $response = $this->postJson('/api/bookings', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '1234567890',
            'tour' => 'Annapurna Circuit',
            'travel_date' => 'not-a-date',
            'travelers' => 1,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['travel_date']);
    }


public function test_booking_accepts_today_as_travel_date(): void
{
    Notification::fake();

    $response = $this->postJson('/api/bookings', [
        'name' => 'Today Customer',
        'email' => 'today@example.com',
        'phone' => '1234567890',
        'tour' => 'Annapurna Circuit',
        'travel_date' => now()->toDateString(),
        'travelers' => 1,
    ]);

    $response->assertStatus(201);
}

public function test_booking_accepts_future_travel_date(): void
{
    Notification::fake();

    $response = $this->postJson('/api/bookings', [
        'name' => 'Future Customer',
        'email' => 'future@example.com',
        'phone' => '1234567890',
        'tour' => 'Everest Base Camp',
        'travel_date' => now()->addDays(10)->toDateString(),
        'travelers' => 2,
    ]);

    $response->assertStatus(201);
}

public function test_booking_rejects_past_travel_date(): void
{
    $response = $this->postJson('/api/bookings', [
        'name' => 'Past Customer',
        'email' => 'past@example.com',
        'phone' => '1234567890',
        'tour' => 'Annapurna Circuit',
        'travel_date' => now()->subDay()->toDateString(),
        'travelers' => 1,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['travel_date']);
}

    public function test_booking_message_is_optional(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/bookings', [
            'name' => 'No Message User',
            'email' => 'nomsg@example.com',
            'phone' => '1234567890',
            'tour' => 'Chitwan Safari',
            'travel_date' => now()->addDays(5)->toDateString(),
            'travelers' => 1,
        ]);

        $response->assertStatus(201);
    }

    // ─── INTEGRATION: Admin Booking Management ────────────────────────

    public function test_admin_can_list_paginated_bookings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        Booking::factory()->count(15)->create();

        $response = $this->withToken($token)
            ->getJson('/api/admin/bookings');

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 15)
            ->assertJsonPath('last_page', 2);
    }

    public function test_admin_can_search_bookings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        Booking::factory()->create([
            'name' => 'Unique Everest Customer',
            'tour' => 'Everest Base Camp',
        ]);

        Booking::factory()->create([
            'name' => 'Another Customer',
            'tour' => 'Annapurna Circuit',
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/bookings?search=Everest');

        $response->assertStatus(200)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Unique Everest Customer');
    }

    public function test_admin_can_filter_bookings_by_status(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        Booking::factory()->count(3)->create(['status' => 'pending']);
        Booking::factory()->count(2)->create(['status' => 'confirmed']);

        $response = $this->withToken($token)
            ->getJson('/api/admin/bookings?status=confirmed');

        $response->assertStatus(200)
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data');

        foreach ($response->json('data') as $booking) {
            $this->assertSame('confirmed', $booking['status']);
        }
    }

    public function test_admin_can_view_booking_dashboard_summary(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        Booking::factory()->create([
            'status' => 'pending',
            'tour' => 'Everest Base Camp',
            'travelers' => 2,
        ]);

        Booking::factory()->create([
            'status' => 'confirmed',
            'tour' => 'Everest Base Camp',
            'travelers' => 3,
        ]);

        Booking::factory()->create([
            'status' => 'cancelled',
            'tour' => 'Annapurna Circuit',
            'travelers' => 1,
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/bookings/summary');

        $response->assertStatus(200)
            ->assertJsonPath('stats.total', 3)
            ->assertJsonPath('stats.pending', 1)
            ->assertJsonPath('stats.confirmed', 1)
            ->assertJsonPath('stats.cancelled', 1)
            ->assertJsonPath('stats.total_travelers', 6)
            ->assertJsonCount(3, 'recent_bookings')
            ->assertJsonPath('tour_breakdown.0.tour', 'Everest Base Camp')
            ->assertJsonPath('tour_breakdown.0.count', 2)
            ->assertJsonCount(7, 'last_seven_days');
    }

    public function test_guest_cannot_access_booking_dashboard_summary(): void
    {
        $response = $this->getJson('/api/admin/bookings/summary');

        $response->assertStatus(401);
    }

    public function test_non_admin_user_cannot_access_booking_dashboard_summary(): void
{
    $user = User::factory()->create(['is_admin' => false]);
    $token = $user->createToken('test')->plainTextToken;

    $response = $this->withToken($token)
        ->getJson('/api/admin/bookings/summary');

    $response->assertStatus(403);
}

    public function test_guest_cannot_access_admin_bookings(): void
    {
        $response = $this->getJson('/api/admin/bookings');

        $response->assertStatus(401);
    }

    public function test_admin_can_update_booking_status_to_confirmed(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;
        $booking = Booking::factory()->create(['status' => 'pending']);

        $response = $this->withToken($token)
            ->patchJson("/api/admin/bookings/{$booking->id}/status", [
                'status' => 'confirmed',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('booking.status', 'confirmed');

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_admin_can_update_booking_status_to_cancelled(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;
        $booking = Booking::factory()->create(['status' => 'pending']);

        $response = $this->withToken($token)
            ->patchJson("/api/admin/bookings/{$booking->id}/status", [
                'status' => 'cancelled',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('booking.status', 'cancelled');
    }

    public function test_admin_cannot_set_invalid_booking_status(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;
        $booking = Booking::factory()->create(['status' => 'pending']);

        $response = $this->withToken($token)
            ->patchJson("/api/admin/bookings/{$booking->id}/status", [
                'status' => 'hacked',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    // ─── SECURITY: Unauthorized Access ────────────────────────────────

    public function test_non_admin_user_cannot_access_admin_bookings(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/admin/bookings');

        $response->assertStatus(403);
    }

    public function test_new_booking_sends_database_notification_to_admins(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['is_admin' => true]);
        $nonAdmin = User::factory()->create(['is_admin' => false]);

        $response = $this->postJson('/api/bookings', [
            'name' => 'Test Customer',
            'email' => 'customer@example.com',
            'phone' => '9800000000',
            'tour' => 'Everest Base Camp',
            'travel_date' => now()->addDays(30)->toDateString(),
            'travelers' => 2,
        ]);

        $response->assertStatus(201);

        Notification::assertSentTo(
            $admin,
            AdminActivityNotification::class
        );

        Notification::assertNotSentTo(
            $nonAdmin,
            AdminActivityNotification::class
        );
    }

    public function test_confirming_booking_sends_confirmation_email(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $booking = Booking::factory()->create(['status' => 'pending']);

        $response = $this->withToken($token)->patchJson(
            "/api/admin/bookings/{$booking->id}/status",
            ['status' => 'confirmed']
        );

        $response->assertStatus(200);

        Mail::assertSent(BookingStatusUpdated::class, function ($mail) use ($booking) {
            return $mail->hasTo($booking->email)
                && $mail->booking->status === 'confirmed';
        });
    }

    public function test_cancelling_booking_sends_cancellation_email(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $booking = Booking::factory()->create(['status' => 'pending']);

        $response = $this->withToken($token)->patchJson(
            "/api/admin/bookings/{$booking->id}/status",
            ['status' => 'cancelled']
        );

        $response->assertStatus(200);

        Mail::assertSent(BookingStatusUpdated::class, function ($mail) use ($booking) {
            return $mail->hasTo($booking->email)
                && $mail->booking->status === 'cancelled';
        });
    }

    public function test_unchanged_booking_status_does_not_send_email(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $booking = Booking::factory()->create(['status' => 'confirmed']);

        $response = $this->withToken($token)->patchJson(
            "/api/admin/bookings/{$booking->id}/status",
            ['status' => 'confirmed']
        );

        $response->assertStatus(200);

        Mail::assertNothingSent();
    }

    public function test_invalid_booking_status_does_not_send_email(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $booking = Booking::factory()->create(['status' => 'pending']);

        $response = $this->withToken($token)->patchJson(
            "/api/admin/bookings/{$booking->id}/status",
            ['status' => 'invalid']
        );

        $response->assertStatus(422);

        Mail::assertNothingSent();
    }

    // ─── BOOKING RATE LIMIT SECURITY ──────────────────────────────────

    public function test_public_booking_is_rate_limited_after_ten_requests(): void
    {
        Notification::fake();

        $payload = [
            'name' => 'Test Customer',
            'email' => 'customer@example.com',
            'phone' => '9800000000',
            'tour' => 'Everest Base Camp',
            'travel_date' => now()->addDays(30)->toDateString(),
            'travelers' => 2,
        ];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/bookings', $payload)
                ->assertStatus(201);
        }

        $this->postJson('/api/bookings', $payload)
            ->assertStatus(429);

        $this->assertDatabaseCount('bookings', 10);
    }
    public function test_dashboard_groups_bookings_by_nepal_calendar_date(): void
{
    $admin = User::factory()->create(['is_admin' => true]);
    $token = $admin->createToken('test')->plainTextToken;

    Carbon::setTestNow('2026-11-28 12:00:00');

    Booking::factory()->create([
        'created_at' => Carbon::parse('2026-11-27 18:14:00', 'UTC'),
    ]);

    Booking::factory()->create([
        'created_at' => Carbon::parse('2026-11-27 18:15:00', 'UTC'),
    ]);

    $response = $this->withToken($token)
        ->getJson('/api/admin/bookings/summary');

    Carbon::setTestNow();

    $response->assertStatus(200)
        ->assertJsonPath('last_seven_days.5.date', '2026-11-27')
        ->assertJsonPath('last_seven_days.5.count', 1)
        ->assertJsonPath('last_seven_days.6.date', '2026-11-28')
        ->assertJsonPath('last_seven_days.6.count', 1);
}
}
