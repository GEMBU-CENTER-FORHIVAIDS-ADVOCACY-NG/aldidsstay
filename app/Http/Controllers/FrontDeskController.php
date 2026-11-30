<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FrontDeskController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Booking::class);

        $today = now()->toDateString();
        $search = $request->string('q')->toString();

        $arrivals = Booking::query()
            ->with(['guest', 'room'])
            ->whereDate('check_in', $today)
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::CheckedIn])
            ->orderBy('created_at')
            ->get()
            ->map(fn (Booking $booking) => $this->bookingData($booking));

        $departures = Booking::query()
            ->with(['guest', 'room'])
            ->whereDate('check_out', $today)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn])
            ->orderBy('created_at')
            ->get()
            ->map(fn (Booking $booking) => $this->bookingData($booking));

        $inHouse = Booking::query()
            ->with(['guest', 'room'])
            ->where('status', BookingStatus::CheckedIn)
            ->orderBy('check_out')
            ->get()
            ->map(fn (Booking $booking) => $this->bookingData($booking));

        $guests = collect();
        $bookings = collect();

        if ($search !== '') {
            $guests = Guest::query()
                ->where('full_name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->limit(10)
                ->get()
                ->map(fn (Guest $guest) => [
                    'id' => $guest->id,
                    'name' => $guest->full_name,
                    'phone' => $guest->phone,
                    'email' => $guest->email,
                ]);

            $bookings = Booking::query()
                ->with(['guest', 'room'])
                ->where(function ($query) use ($search): void {
                    $query->where('reference', 'like', '%'.$search.'%')
                        ->orWhereHas('guest', function ($query) use ($search): void {
                            $query->where('full_name', 'like', '%'.$search.'%')
                                ->orWhere('phone', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        });
                })
                ->limit(10)
                ->get()
                ->map(fn (Booking $booking) => $this->bookingData($booking));
        }

        return Inertia::render('front-desk/index', [
            'metrics' => [
                'arrivals' => $arrivals->count(),
                'departures' => $departures->count(),
                'inHouse' => $inHouse->count(),
                'availableRooms' => Room::query()->where('status', RoomStatus::Available)->count(),
                'pendingPayments' => round((float) Booking::query()
                    ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::CheckedIn])
                    ->get()
                    ->sum(fn (Booking $booking) => $booking->outstandingAmount()), 2),
            ],
            'arrivals' => $arrivals->values()->all(),
            'departures' => $departures->values()->all(),
            'inHouse' => $inHouse->values()->all(),
            'search' => [
                'q' => $search,
                'guests' => $guests->values()->all(),
                'bookings' => $bookings->values()->all(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function bookingData(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'guestName' => $booking->guest?->full_name ?? 'Guest',
            'room' => $booking->room?->number,
            'status' => $booking->status->value,
            'statusLabel' => $booking->status->label(),
            'checkIn' => $booking->check_in?->toDateString(),
            'checkOut' => $booking->check_out?->toDateString(),
            'outstanding' => $booking->outstandingAmount(),
        ];
    }
}
