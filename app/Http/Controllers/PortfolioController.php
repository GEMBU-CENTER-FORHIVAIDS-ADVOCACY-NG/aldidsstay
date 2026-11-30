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
use App\Models\Team;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortfolioController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $days = in_array($request->integer('days'), [7, 30, 90], true) ? $request->integer('days') : 30;

        $teams = $user->isSuperAdmin()
            ? Team::query()->where('is_personal', false)->where('status', 'active')->orderBy('name')->get()
            : $user->ownedTeams()->where('status', 'active')->orderBy('name')->get();

        $since = now()->subDays($days - 1)->startOfDay();

        $hotels = $teams->map(function (Team $team) use ($since, $days): array {
            $revenue = (float) Payment::withoutHotelScope()
                ->where('team_id', $team->id)
                ->where('paid_at', '>=', $since)
                ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
                ->sum('amount');

            $roomsTotal = Room::withoutHotelScope()->where('team_id', $team->id)->count();
            $roomsOccupied = Room::withoutHotelScope()
                ->where('team_id', $team->id)
                ->where('status', RoomStatus::Occupied)
                ->count();

            $series = collect(range(0, $days - 1))->map(function (int $offset) use ($team, $since): array {
                $date = $since->copy()->addDays($offset)->toDateString();

                return [
                    'date' => $date,
                    'revenue' => (float) Payment::withoutHotelScope()
                        ->where('team_id', $team->id)
                        ->whereDate('paid_at', $date)
                        ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
                        ->sum('amount'),
                ];
            })->values()->all();

            return [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
                'city' => $team->city,
                'currency' => $team->currency ?: config('hotel.currency', 'NGN'),
                'revenue' => $revenue,
                'occupancyPercent' => $roomsTotal > 0 ? round(($roomsOccupied / $roomsTotal) * 100, 1) : 0,
                'roomsOccupied' => $roomsOccupied,
                'roomsTotal' => $roomsTotal,
                'bookings' => Booking::withoutHotelScope()
                    ->where('team_id', $team->id)
                    ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::CheckedIn])
                    ->count(),
                'orders' => Order::withoutHotelScope()
                    ->where('team_id', $team->id)
                    ->whereNotIn('status', [OrderStatus::Cancelled->value])
                    ->count(),
                'series' => $series,
            ];
        })->values()->all();

        return Inertia::render('portfolio/index', [
            'hotels' => $hotels,
            'days' => $days,
            'totals' => [
                'revenue' => array_sum(array_column($hotels, 'revenue')),
                'hotels' => count($hotels),
                'bookings' => array_sum(array_column($hotels, 'bookings')),
                'orders' => array_sum(array_column($hotels, 'orders')),
            ],
        ]);
    }
}
