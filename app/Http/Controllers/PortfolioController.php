<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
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

        abort_unless(
            $user->isSuperAdmin() || $user->teams()
                ->wherePivot('role', TeamRole::Owner->value)
                ->where('teams.is_personal', false)
                ->exists(),
            403,
            'The portfolio overview is available to hotel owners.',
        );
        $days = in_array($request->integer('days'), [7, 30, 90], true) ? $request->integer('days') : 30;

        $teamQuery = $user->isSuperAdmin()
            ? Team::query()->where('is_personal', false)->where('status', 'active')
            : $user->ownedTeams()->where('status', 'active');
        $teamIds = (clone $teamQuery)->pluck('teams.id');
        $teams = (clone $teamQuery)
            ->orderBy('teams.name')
            ->paginate(6)
            ->withQueryString();

        $since = now()->subDays($days - 1)->startOfDay();
        $until = now()->endOfDay();
        $successfulStatuses = [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded];
        $revenueByDate = Payment::withoutHotelScope()
            ->whereIn('team_id', $teamIds)
            ->whereBetween('paid_at', [$since, $until])
            ->whereIn('status', $successfulStatuses)
            ->selectRaw('DATE(paid_at) as date, SUM(amount) as revenue')
            ->groupByRaw('DATE(paid_at)')
            ->pluck('revenue', 'date');
        $revenueSeries = collect(range(0, $days - 1))->map(function (int $offset) use ($since, $revenueByDate): array {
            $date = $since->copy()->addDays($offset)->toDateString();

            return ['date' => $date, 'revenue' => (float) ($revenueByDate[$date] ?? 0)];
        })->values()->all();

        $hotels = $teams->through(function (Team $team) use ($since, $days): array {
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
        });

        return Inertia::render('portfolio/index', [
            'hotels' => $hotels,
            'revenueSeries' => $revenueSeries,
            'days' => $days,
            'totals' => [
                'revenue' => Payment::withoutHotelScope()
                    ->whereIn('team_id', $teamIds)
                    ->where('paid_at', '>=', $since)
                    ->whereIn('status', $successfulStatuses)
                    ->sum('amount'),
                'hotels' => $teams->total(),
                'bookings' => Booking::withoutHotelScope()
                    ->whereIn('team_id', $teamIds)
                    ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::CheckedIn])
                    ->count(),
                'orders' => Order::withoutHotelScope()
                    ->whereIn('team_id', $teamIds)
                    ->whereNotIn('status', [OrderStatus::Cancelled->value])
                    ->count(),
            ],
        ]);
    }
}
