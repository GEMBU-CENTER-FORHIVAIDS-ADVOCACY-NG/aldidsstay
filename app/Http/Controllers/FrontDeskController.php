<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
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
            ->orderBy('id')
            ->paginate(20, ['*'], 'arrivals_page')
            ->withQueryString()
            ->through(fn (Booking $booking) => $this->bookingData($booking));

        $departures = Booking::query()
            ->with(['guest', 'room'])
            ->where(function ($query) use ($today): void {
                $query->whereDate('check_out', $today)
                    ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn]);
            })
            ->orWhere(function ($query) use ($today): void {
                // Overdue overstayers: still checked in past their check-out date.
                $query->whereDate('check_out', '<', $today)
                    ->where('status', BookingStatus::CheckedIn);
            })
            ->orderBy('check_out')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(20, ['*'], 'departures_page')
            ->withQueryString()
            ->through(fn (Booking $booking) => $this->bookingData($booking));

        $dueCheckouts = Booking::query()
            ->where('status', BookingStatus::CheckedIn)
            ->whereDate('check_out', '<=', $today)
            ->count();
        $overdueCheckouts = Booking::query()
            ->where('status', BookingStatus::CheckedIn)
            ->whereDate('check_out', '<', $today)
            ->count();

        $inHouse = Booking::query()
            ->with(['guest', 'room'])
            ->where('status', BookingStatus::CheckedIn)
            ->orderBy('check_out')
            ->orderBy('id')
            ->paginate(20, ['*'], 'in_house_page')
            ->withQueryString()
            ->through(fn (Booking $booking) => $this->bookingData($booking));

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
                'arrivals' => $arrivals->total(),
                'departures' => $departures->total(),
                'dueCheckouts' => $dueCheckouts,
                'overdueCheckouts' => $overdueCheckouts,
                'inHouse' => $inHouse->total(),
                'availableRooms' => Room::query()->where('status', RoomStatus::Available)->count(),
                'pendingPayments' => round((float) Booking::query()
                    ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::CheckedIn])
                    ->get()
                    ->sum(fn (Booking $booking) => $booking->outstandingAmount()), 2),
            ],
            'arrivals' => $arrivals,
            'departures' => $departures,
            'inHouse' => $inHouse,
            'search' => [
                'q' => $search,
                'guests' => $guests->values()->all(),
                'bookings' => $bookings->values()->all(),
            ],
            'handoverNotes' => array_slice(Setting::get('frontdesk.handover_notes', []), 0, 10),
        ]);
    }

    public function storeHandover(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('viewAny', Booking::class);

        $data = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
        ]);

        $notes = Setting::get('frontdesk.handover_notes', []);
        $notes = is_array($notes) ? $notes : [];
        array_unshift($notes, [
            'note' => $data['note'],
            'author' => $request->user()?->name ?? 'Staff',
            'at' => now()->toDayDateTimeString(),
        ]);
        Setting::put('frontdesk.handover_notes', array_slice($notes, 0, 50));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Handover note saved.')]);

        return back();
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
            'isOverdue' => $booking->status === BookingStatus::CheckedIn
                && $booking->check_out !== null
                && $booking->check_out->toDateString() < now()->toDateString(),
            'dueLabel' => $booking->status === BookingStatus::CheckedIn && $booking->check_out !== null
                ? ($booking->check_out->toDateString() < now()->toDateString()
                    ? 'Overdue'
                    : ($booking->check_out->toDateString() === now()->toDateString() ? 'Due today' : null))
                : null,
            'outstanding' => $booking->outstandingAmount(),
        ];
    }
}
