<?php

namespace App\Http\Controllers\Site;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\RestaurantTable;
use App\Models\TableReservation;
use App\Models\Team;
use App\Notifications\ReservationConfirmed;
use App\Services\Reservations\ReservationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GuestReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservations) {}

    public function create(Request $request): Response
    {
        $hotel = $this->hotel();

        return Inertia::render('public/reservation', [
            'tables' => RestaurantTable::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'capacity', 'location'])
                ->map(fn (RestaurantTable $table) => [
                    'id' => $table->id,
                    'name' => $table->name,
                    'capacity' => $table->capacity,
                    'location' => $table->location,
                ])->values()->all(),
            'prefill' => [
                'name' => $request->user()?->name ?? '',
                'phone' => $request->user()?->phone ?? '',
                'email' => $request->user()?->email ?? '',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel();
        $user = $request->user();

        $data = $request->validate([
            'restaurant_table_id' => ['required', 'integer', Rule::exists('restaurant_tables', 'id')
                ->where(fn ($query) => $query->where('team_id', $hotel->id)->where('is_active', true))],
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

        $email = $data['contact_email'] ?? $user?->email;
        $guest = $this->resolveGuest($hotel, $user, $data['contact_name'], $data['contact_phone'], $email);

        $reservation = TableReservation::create([
            ...$data,
            'contact_email' => $email,
            'guest_id' => $guest?->id,
            'user_id' => $user?->id,
            'status' => ReservationStatus::Pending,
        ]);

        if (filled($email)) {
            $user?->notify(new ReservationConfirmed($reservation))
                ?? Notification::route('mail', $email)->notify(new ReservationConfirmed($reservation));
        }

        return redirect()->to(URL::temporarySignedRoute(
            'public.reservations.show',
            now()->addDays(7),
            ['hotel' => $hotel->slug, 'reservation' => $reservation->id],
        ));
    }

    public function index(): Response
    {
        $hotel = $this->hotel();
        $user = auth()->user();

        $reservations = TableReservation::query()
            ->with(['table'])
            ->where(function ($query) use ($user): void {
                $query->where('user_id', $user?->id)
                    ->orWhere('contact_email', $user?->email)
                    ->orWhereHas('guest', fn ($guest) => $guest->where('email', $user?->email));
            })
            ->orderBy('reservation_date')
            ->orderBy('reservation_time')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (TableReservation $reservation) => $this->data($reservation));

        return Inertia::render('public/my-reservations', [
            'reservations' => $reservations,
            'hotelSlug' => $hotel->slug,
        ]);
    }

    public function show(Request $request, string $hotelSlug, string $reservation): Response
    {
        $this->hotel();
        $model = TableReservation::query()->with('table')->findOrFail($reservation);

        abort_unless($request->hasValidSignature() || $this->canAccess($request, $model), 403);

        return Inertia::render('public/reservation-show', [
            'reservation' => $this->data($model),
            'hotelSlug' => $hotelSlug,
        ]);
    }

    public function cancel(Request $request, string $hotelSlug, string $reservation): RedirectResponse
    {
        $this->hotel();
        $model = TableReservation::query()->findOrFail($reservation);

        abort_unless($request->hasValidSignature() || $this->canAccess($request, $model), 403);
        abort_if($model->status === ReservationStatus::Completed, 422, 'A completed reservation cannot be cancelled.');
        abort_if($model->status === ReservationStatus::Cancelled, 422, 'This reservation is already cancelled.');

        $model->forceFill(['status' => ReservationStatus::Cancelled])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reservation cancelled.')]);

        return back();
    }

    private function hotel(): Team
    {
        $hotel = currentHotel();

        abort_unless($hotel !== null && $hotel->isPublic(), 404, 'Hotel not found.');

        return $hotel;
    }

    private function canAccess(Request $request, TableReservation $reservation): bool
    {
        $user = $request->user();

        return $user !== null && (
            $reservation->user_id === $user->id
            || $reservation->contact_email === $user->email
            || $reservation->guest?->email === $user->email
        );
    }

    private function resolveGuest(Team $hotel, $user, string $name, string $phone, ?string $email): ?Guest
    {
        $query = Guest::query();
        if ($email) {
            $query->where('email', $email);
        } else {
            $query->where('phone', $phone);
        }

        $guest = $query->first();

        if ($guest !== null) {
            $guest->update(array_filter([
                'user_id' => $user?->id ?? $guest->user_id,
                'full_name' => $name,
            ], fn ($value) => $value !== null));

            return $guest;
        }

        return Guest::create([
            'team_id' => $hotel->id,
            'user_id' => $user?->id,
            'full_name' => $name,
            'phone' => $phone,
            'email' => $email,
        ]);
    }

    /** @return array<string, mixed> */
    private function data(TableReservation $reservation): array
    {
        return [
            'id' => $reservation->id,
            'table' => $reservation->table?->name,
            'date' => $reservation->reservation_date?->toDateString(),
            'time' => substr((string) $reservation->reservation_time, 0, 5),
            'partySize' => $reservation->party_size,
            'status' => $reservation->status->value,
            'statusLabel' => $reservation->status->label(),
            'specialRequests' => $reservation->special_requests,
            'contactName' => $reservation->contact_name,
        ];
    }
}
