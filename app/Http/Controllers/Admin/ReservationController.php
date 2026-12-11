<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\RestaurantTable;
use App\Models\Setting;
use App\Models\TableReservation;
use App\Notifications\ReservationConfirmed;
use App\Services\Reservations\ReservationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservations) {}

    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', TableReservation::class);

        $reservations = TableReservation::query()
            ->with(['table', 'guest'])
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('status', $status))
            ->when($request->string('date')->toString(), fn ($query, $date) => $query->whereDate('reservation_date', $date))
            ->when($request->string('q')->toString(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('contact_name', 'like', '%'.$search.'%')
                        ->orWhere('contact_phone', 'like', '%'.$search.'%')
                        ->orWhere('contact_email', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('reservation_date')
            ->orderBy('reservation_time')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (TableReservation $reservation) => $this->data($reservation));

        return Inertia::render('admin/reservations/index', [
            'reservations' => $reservations,
            'filters' => [
                'status' => $request->string('status')->toString(),
                'date' => $request->string('date')->toString(),
                'q' => $request->string('q')->toString(),
            ],
            'statuses' => collect(ReservationStatus::cases())
                ->map(fn (ReservationStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                ->values()
                ->all(),
            'tables' => RestaurantTable::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (RestaurantTable $table) => [
                    'id' => $table->id,
                    'label' => $table->name.' · '.$table->capacity.' seats',
                ])->values()->all(),
            'blockedDates' => $this->reservations->blockedDates(),
            'blockedSlots' => $this->reservations->blockedSlots(),
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', TableReservation::class);

        $data = $request->validate([
            'restaurant_table_id' => ['required', 'integer', Rule::exists('restaurant_tables', 'id')
                ->where(fn ($query) => $query->where('team_id', currentHotelId())->where('is_active', true))],
            'guest_id' => ['nullable', 'integer', Rule::exists('guests', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId()))],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:120'],
            'reservation_date' => ['required', 'date'],
            'reservation_time' => ['required', 'date_format:H:i'],
            'party_size' => ['required', 'integer', 'min:1', 'max:50'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
        ]);

        $table = RestaurantTable::query()->findOrFail($data['restaurant_table_id']);

        $start = Carbon::parse($data['reservation_date'].' '.$data['reservation_time']);
        $this->reservations->assertAvailable($table, $start, (int) $data['party_size']);

        $reservation = TableReservation::create($data);

        if (filled($reservation->contact_email)) {
            Notification::route('mail', $reservation->contact_email)->notify(new ReservationConfirmed($reservation));
        }

        $this->audit($request, $reservation, 'reservations.created', 'Created reservation for '.$reservation->contact_name.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reservation created.')]);

        return back();
    }

    public function updateStatus(Request $request, string $currentTeam, string $reservation): RedirectResponse
    {
        $model = TableReservation::query()->findOrFail($reservation);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'status' => ['required', Rule::enum(ReservationStatus::class)],
        ]);

        $status = ReservationStatus::from($data['status']);

        abort_if($model->status === ReservationStatus::Cancelled && $status !== ReservationStatus::Cancelled, 422, 'A cancelled reservation cannot be reopened.');

        $model->forceFill(['status' => $status])->save();

        if ($status === ReservationStatus::Seated && $model->table !== null) {
            $model->table->update(['is_active' => true]);
        }

        $this->audit($request, $model, 'reservations.status_changed', 'Reservation moved to '.$status->label().'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reservation updated.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $reservation): RedirectResponse
    {
        $model = TableReservation::query()->findOrFail($reservation);
        Gate::authorize('delete', $model);

        $model->delete();

        $this->audit($request, $model, 'reservations.deleted', 'Deleted reservation for '.$model->contact_name.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reservation deleted.')]);

        return back();
    }

    public function blockDate(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', TableReservation::class);

        $data = $request->validate([
            'date' => ['required', 'date'],
            'time' => ['nullable', 'date_format:H:i'],
        ]);

        if (! empty($data['time'])) {
            $slots = $this->reservations->blockedSlots();
            $slots[] = ['date' => Carbon::parse($data['date'])->toDateString(), 'time' => $data['time']];
            Setting::put('restaurant.blocked_slots', array_values(array_unique($slots, SORT_REGULAR)));
        } else {
            $dates = $this->reservations->blockedDates();
            $dates[] = Carbon::parse($data['date'])->toDateString();
            Setting::put('restaurant.blocked_dates', array_values(array_unique($dates)));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Date blocked for reservations.')]);

        return back();
    }

    public function unblockDate(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', TableReservation::class);

        $data = $request->validate([
            'date' => ['required', 'date'],
            'time' => ['nullable', 'date_format:H:i'],
        ]);

        $date = Carbon::parse($data['date'])->toDateString();

        if (! empty($data['time'])) {
            $slots = array_values(array_filter(
                $this->reservations->blockedSlots(),
                fn (array $slot) => ! ($slot['date'] === $date && $slot['time'] === $data['time']),
            ));
            Setting::put('restaurant.blocked_slots', $slots);
        } else {
            Setting::put('restaurant.blocked_dates', array_values(array_filter(
                $this->reservations->blockedDates(),
                fn (string $blocked) => $blocked !== $date,
            )));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reservation block removed.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function data(TableReservation $reservation): array
    {
        return [
            'id' => $reservation->id,
            'contactName' => $reservation->contact_name,
            'contactPhone' => $reservation->contact_phone,
            'contactEmail' => $reservation->contact_email,
            'guestName' => $reservation->guest?->full_name,
            'table' => $reservation->table?->name,
            'date' => $reservation->reservation_date?->toDateString(),
            'time' => $reservation->reservation_time,
            'partySize' => $reservation->party_size,
            'status' => $reservation->status->value,
            'statusLabel' => $reservation->status->label(),
            'specialRequests' => $reservation->special_requests,
        ];
    }

    private function audit(Request $request, TableReservation $reservation, string $action, string $description): void
    {
        AuditLog::create([
            'team_id' => $reservation->team_id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'meta' => ['reservation_id' => $reservation->id],
            'ip' => $request->ip(),
        ]);
    }
}
