<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\RestaurantTable;
use App\Models\TableReservation;
use App\Models\Team;
use App\Notifications\ReservationConfirmed;
use App\Services\Reservations\ReservationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    use ResolvesApiHotel;

    public function __construct(private readonly ReservationService $reservations) {}

    public function store(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $data = $request->validate([
            'restaurant_table_id' => ['required', 'integer', Rule::exists('restaurant_tables', 'id')
                ->where(fn ($q) => $q->where('team_id', $hotel->id)->where('is_active', true))],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:120'],
            'reservation_date' => ['required', 'date', 'after_or_equal:today'],
            'reservation_time' => ['required', 'date_format:H:i'],
            'party_size' => ['required', 'integer', 'min:1', 'max:50'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
        ]);

        $table = RestaurantTable::query()->findOrFail($data['restaurant_table_id']);
        $start = Carbon::parse($data['reservation_date'].' '.$data['reservation_time']);

        abort_if($start->isPast(), 422, 'Please choose a future date and time.');

        $this->reservations->assertAvailable($table, $start, (int) $data['party_size']);

        $guest = $this->resolveGuest($hotel, $data['contact_name'], $data['contact_phone'], $data['contact_email'] ?? null);

        $reservation = TableReservation::create([
            ...$data,
            'guest_id' => $guest?->id,
            'user_id' => null,
            'status' => ReservationStatus::Pending,
        ]);

        if (filled($data['contact_email'] ?? null)) {
            Notification::route('mail', $data['contact_email'])
                ->notify(new ReservationConfirmed($reservation));
        }

        return response()->json([
            'data' => [
                'id' => $reservation->id,
                'table' => $table->name,
                'date' => $reservation->reservation_date?->toDateString(),
                'time' => substr((string) $reservation->reservation_time, 0, 5),
                'party_size' => $reservation->party_size,
                'status' => $reservation->status->value,
                'status_label' => $reservation->status->label(),
                'special_requests' => $reservation->special_requests,
            ],
        ], 201);
    }

    private function resolveGuest(Team $hotel, string $name, string $phone, ?string $email): ?Guest
    {
        $query = Guest::query();
        if ($email) {
            $query->where('email', $email);
        } else {
            $query->where('phone', $phone);
        }

        $guest = $query->first();

        if ($guest !== null) {
            $guest->update(['full_name' => $name]);

            return $guest;
        }

        return Guest::create([
            'team_id' => $hotel->id,
            'full_name' => $name,
            'phone' => $phone,
            'email' => $email,
        ]);
    }
}
