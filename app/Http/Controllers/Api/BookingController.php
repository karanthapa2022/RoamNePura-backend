<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;
use App\Models\User;
use App\Notifications\AdminActivityNotification;
use App\Mail\BookingStatusUpdated;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class BookingController extends Controller
{
    // Create a public booking.
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'tour' => ['required', 'string', 'max:255'],
            'travel_date' => ['required', 'date', 'after_or_equal:today'],
            'travelers' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', 'string'],
        ]);

        // Status defaults to pending in the database.
        $validated['status'] = 'pending';
        $booking = Booking::create($validated);
        User::where('is_admin', true)->each(function ($admin) use ($booking) {
    $admin->notify(new AdminActivityNotification([
        'type' => 'booking',
        'title' => 'New Booking',
        'message' => $booking->name . ' submitted a booking for ' . $booking->tour,
        'booking_id' => $booking->id,
        'url' => '/admin/bookings',
    ]));
});

        return response()->json([
            'message' => 'Booking submitted successfully.',
            'booking' => $booking,
        ], 201);
    }

    // List bookings for the admin panel.
    public function adminIndex(Request $request)
{
    $validated = $request->validate([
        'search' => ['nullable', 'string', 'max:100'],
        'status' => ['nullable', 'in:all,pending,confirmed,cancelled'],
        'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
    ]);

    $query = Booking::query();

    if (!empty($validated['search'])) {
        $search = $validated['search'];

        $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('tour', 'like', "%{$search}%");
        });
    }

    if (
        !empty($validated['status']) &&
        $validated['status'] !== 'all'
    ) {
        $query->where('status', $validated['status']);
    }

    $bookings = $query
        ->latest()
        ->paginate($validated['per_page'] ?? 10);

    return response()->json($bookings);
}

   // Return complete booking statistics for the admin dashboard.
public function adminSummary()
{
    $summary = Booking::query()
        ->selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as confirmed,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled,
            COALESCE(SUM(travelers), 0) as total_travelers
        ', ['pending', 'confirmed', 'cancelled'])
        ->first();

    $recentBookings = Booking::latest()
        ->limit(5)
        ->get();

    $tourBreakdown = Booking::query()
        ->select('tour')
        ->selectRaw('COUNT(*) as count')
        ->groupBy('tour')
        ->orderByDesc('count')
        ->limit(4)
        ->get();

    $timezone = 'Asia/Kathmandu';

$today = now($timezone)->startOfDay();
$startDate = $today->copy()->subDays(6);
$endDate = $today->copy()->addDay();

$dailyBookings = Booking::query()
    ->where('created_at', '>=', $startDate->copy()->utc())
    ->where('created_at', '<', $endDate->copy()->utc())
    ->get(['created_at'])
    ->groupBy(function ($booking) use ($timezone) {
        return $booking->created_at
            ->copy()
            ->timezone($timezone)
            ->toDateString();
    })
    ->map(fn ($bookings) => $bookings->count());

$lastSevenDays = collect(range(6, 0))
    ->map(function ($daysAgo) use ($today, $dailyBookings) {
        $date = $today->copy()->subDays($daysAgo);

        return [
            'date' => $date->toDateString(),
            'label' => $date->format('M j'),
            'count' => (int) $dailyBookings->get($date->toDateString(), 0),
        ];
    })
    ->values();

    return response()->json([
        'stats' => [
            'total' => (int) $summary->total,
            'pending' => (int) $summary->pending,
            'confirmed' => (int) $summary->confirmed,
            'cancelled' => (int) $summary->cancelled,
            'total_travelers' => (int) $summary->total_travelers,
        ],
        'recent_bookings' => $recentBookings,
        'tour_breakdown' => $tourBreakdown,
        'last_seven_days' => $lastSevenDays,
    ]);
}

// Update booking status from the admin panel.
public function updateStatus(Request $request, Booking $booking)
{
    $validated = $request->validate([
        'status' => ['required', 'in:pending,confirmed,cancelled'],
    ]);

    $oldStatus = $booking->status;
    $newStatus = $validated['status'];

    // Update the booking status.
    $booking->update([
        'status' => $newStatus,
    ]);

    // Send an email only when changing to confirmed or cancelled.
    if (
        $oldStatus !== $newStatus &&
        in_array($newStatus, ['confirmed', 'cancelled'])
    ) {
        try {
            Mail::to($booking->email)
                ->send(new BookingStatusUpdated($booking->fresh()));
        } catch (\Throwable $e) {
            Log::error('Booking status email failed.', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    return response()->json([
        'message' => 'Booking status updated successfully.',
        'booking' => $booking->fresh(),
    ]);
}

}
