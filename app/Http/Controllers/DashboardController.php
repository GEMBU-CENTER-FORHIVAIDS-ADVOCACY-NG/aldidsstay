<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Room;
use App\Models\TeamInvitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $email = strtolower($request->user()->email);
        $today = now()->toDateString();

        $pendingInvitations = TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now()))
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => [
                    'name' => $invitation->team->name,
                    'slug' => $invitation->team->slug,
                ],
            ]);

        $roomsTotal = Room::query()->count();
        $roomsOccupied = Room::query()->where('status', RoomStatus::Occupied)->count();
        $todayCheckIns = Booking::query()
            ->whereDate('check_in', $today)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn])
            ->count();
        $todayCheckOuts = Booking::query()
            ->whereDate('check_out', $today)
            ->whereIn('status', [BookingStatus::CheckedIn, BookingStatus::CheckedOut])
            ->count();
        $revenueToday = (float) Payment::query()
            ->whereDate('paid_at', $today)
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->sum('amount');
        $pendingOrders = Order::query()
            ->whereIn('status', [
                OrderStatus::Pending,
                OrderStatus::Preparing,
                OrderStatus::Ready,
            ])
            ->count();
        $upcomingReservations = Booking::query()
            ->with(['room.roomType', 'guest', 'user'])
            ->whereDate('check_in', '>=', $today)
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed])
            ->orderBy('check_in')
            ->limit(8)
            ->get()
            ->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'guestName' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
                'room' => $booking->room?->number,
                'checkIn' => $booking->check_in?->toDateString(),
                'statusLabel' => $booking->status->label(),
            ])
            ->values()
            ->all();

        return Inertia::render('dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'metrics' => [
                'todayCheckIns' => $todayCheckIns,
                'todayCheckOuts' => $todayCheckOuts,
                'occupancyPercent' => $roomsTotal > 0 ? round(($roomsOccupied / $roomsTotal) * 100, 1) : 0,
                'revenueToday' => $revenueToday,
                'pendingOrders' => $pendingOrders,
                'roomsOccupied' => $roomsOccupied,
                'roomsTotal' => $roomsTotal,
            ],
            'upcomingReservations' => $upcomingReservations,
        ]);
    }
}
