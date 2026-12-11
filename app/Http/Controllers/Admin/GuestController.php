<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Order;
use App\Notifications\GuestAccountInvite;
use App\Services\Wallets\WalletService;
use App\Support\HotelStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GuestController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Guest::class);

        $guests = Guest::query()
            ->withCount('bookings')
            ->when($request->boolean('active'), fn ($query) => $query->where('is_active', true))
            ->when($request->string('q')->toString(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('full_name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('id_number', 'like', '%'.$search.'%');
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Guest $guest) => $this->data($guest));

        return Inertia::render('admin/guests/index', [
            'guests' => $guests,
            'filters' => [
                'q' => $request->string('q')->toString(),
                'active' => $request->boolean('active'),
            ],
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', Guest::class);

        return Inertia::render('admin/guests/form', [
            'guest' => null,
            'idTypes' => $this->idTypes(),
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', Guest::class);

        $data = $this->validateGuest($request);
        $attributes = $this->attributes($request, $data);

        $guest = DB::transaction(function () use ($attributes): Guest {
            $query = Guest::query();

            $email = $attributes['email'] ?? null;
            $phone = $attributes['phone'] ?? null;

            if ($email !== null || $phone !== null) {
                $query->where(function ($query) use ($email, $phone): void {
                    if ($email !== null) {
                        $query->where('email', $email);
                    }

                    if ($phone !== null) {
                        $query->orWhere('phone', $phone);
                    }
                });
            }

            $existing = $query->first();

            if ($existing) {
                $existing->update(array_filter($attributes, fn ($value) => $value !== null));

                app(WalletService::class)->walletForGuest(currentHotel(), $existing);

                return $existing;
            }

            $model = Guest::create($attributes);
            app(WalletService::class)->walletForGuest(currentHotel(), $model);

            return $model;
        });

        $this->audit($request, $guest, 'guest.created', 'Saved guest profile '.$guest->full_name.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Guest saved.')]);

        return to_route('admin.guests.show', [$currentTeam, $guest->id]);
    }

    public function show(string $currentTeam, string $guest): Response
    {
        $model = Guest::query()
            ->with('wallet')
            ->findOrFail($guest);
        Gate::authorize('view', $model);

        return Inertia::render('admin/guests/show', [
            'guest' => array_merge($this->data($model), [
                'address' => $model->address,
                'nationality' => $model->nationality,
                'notes' => $model->notes,
                'idType' => $model->id_type,
                'idNumber' => $model->id_number,
                'idPhotoUrl' => $model->idPhotoUrl(),
                'createdAt' => $model->created_at?->toDayDateTimeString(),
                'walletBalance' => $model->wallet ? (float) $model->wallet->balance : null,
                'hasAccount' => $model->user_id !== null,
            ]),
            'bookings' => $model->bookings()
                ->with(['room', 'payments'])
                ->latest()
                ->paginate(10, ['*'], 'bookings_page')
                ->withQueryString()
                ->through(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'reference' => $booking->reference,
                    'status' => $booking->status->value,
                    'statusLabel' => $booking->status->label(),
                    'checkIn' => $booking->check_in?->toDateString(),
                    'checkOut' => $booking->check_out?->toDateString(),
                    'total' => (float) $booking->total,
                    'outstanding' => $booking->outstandingAmount(),
                    'room' => $booking->room?->number,
                ]),
            'orders' => $model->orders()
                ->latest()
                ->paginate(10, ['*'], 'orders_page')
                ->withQueryString()
                ->through(fn (Order $order) => [
                    'id' => $order->id,
                    'orderNumber' => $order->order_number,
                    'status' => $order->status->value,
                    'total' => (float) $order->total,
                    'createdAt' => $order->created_at?->toDayDateTimeString(),
                ]),
            'idTypes' => $this->idTypes(),
        ]);
    }

    public function edit(string $currentTeam, string $guest): Response
    {
        $model = Guest::query()->findOrFail($guest);
        Gate::authorize('update', $model);

        return Inertia::render('admin/guests/form', [
            'guest' => array_merge($this->data($model), [
                'address' => $model->address,
                'nationality' => $model->nationality,
                'notes' => $model->notes,
                'idType' => $model->id_type,
                'idNumber' => $model->id_number,
            ]),
            'idTypes' => $this->idTypes(),
        ]);
    }

    public function update(Request $request, string $currentTeam, string $guest): RedirectResponse
    {
        $model = Guest::query()->findOrFail($guest);
        Gate::authorize('update', $model);

        $data = $this->validateGuest($request, $model);
        $model->fill($this->attributes($request, $data, $model))->save();

        $this->audit($request, $model, 'guest.updated', 'Updated guest profile '.$model->full_name.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Guest updated.')]);

        return to_route('admin.guests.show', [$currentTeam, $model->id]);
    }

    public function deactivate(Request $request, string $currentTeam, string $guest): RedirectResponse
    {
        $model = Guest::query()->findOrFail($guest);
        Gate::authorize('update', $model);

        $model->update(['is_active' => ! $model->is_active]);

        $this->audit(
            $request,
            $model,
            'guest.activation_changed',
            ($model->is_active ? 'Activated' : 'Deactivated').' guest profile '.$model->full_name.'.',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $model->is_active ? __('Guest activated.') : __('Guest deactivated.')]);

        return back();
    }

    public function inviteAccount(Request $request, string $currentTeam, string $guest): RedirectResponse
    {
        $model = Guest::query()->findOrFail($guest);
        Gate::authorize('update', $model);

        abort_unless(filled($model->email), 422, 'This guest has no email address on file.');
        abort_if($model->user_id !== null, 422, 'This guest already has an account.');

        Notification::route('mail', $model->email)->notify(new GuestAccountInvite($model));

        $this->audit($request, $model, 'guest.invited', 'Sent an account creation invite to '.$model->full_name.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Account invite sent.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $guest): RedirectResponse
    {
        $model = Guest::query()->findOrFail($guest);
        Gate::authorize('delete', $model);

        abort_if($model->bookings()->exists() || $model->orders()->exists(), 422, 'Guests with booking or order history cannot be deleted.');

        $this->audit($request, $model, 'guest.deleted', 'Deleted guest profile '.$model->full_name.'.');
        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Guest deleted.')]);

        return to_route('admin.guests.index', $currentTeam);
    }

    /** @return array<string, mixed> */
    private function validateGuest(Request $request, ?Guest $guest = null): array
    {
        return $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'email' => array_filter([
                'nullable',
                'email',
                'max:120',
                $guest === null ? null : Rule::unique('guests', 'email')
                    ->where(fn ($query) => $query->where('team_id', currentHotelId()))
                    ->ignore($guest->id),
            ]),
            'phone' => array_filter([
                'nullable',
                'string',
                'max:30',
                $guest === null ? null : Rule::unique('guests', 'phone')
                    ->where(fn ($query) => $query->where('team_id', currentHotelId()))
                    ->ignore($guest->id),
            ]),
            'id_type' => ['nullable', 'string', 'max:30'],
            'id_number' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:500'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'id_photo' => ['nullable', 'file', 'image', 'max:2048'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(Request $request, array $data, ?Guest $guest = null): array
    {
        abort_if(blank($data['email'] ?? null) && blank($data['phone'] ?? null), 422, 'Provide an email address or phone number.');

        $attributes = array_filter([
            'full_name' => $data['full_name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'id_type' => $data['id_type'] ?? null,
            'id_number' => $data['id_number'] ?? null,
            'address' => $data['address'] ?? null,
            'nationality' => $data['nationality'] ?? null,
            'notes' => $data['notes'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ], fn ($value) => $value !== null);

        if ($request->hasFile('id_photo')) {
            $attributes['id_photo_path'] = $request->file('id_photo')->store(
                HotelStorage::path('guests'),
                'public',
            );
        }

        return $attributes;
    }

    /** @return array<int, array{value: string, label: string}> */
    private function idTypes(): array
    {
        return collect(['passport', 'national_id', 'drivers_license', 'voters_id', 'other'])
            ->map(fn (string $type) => ['value' => $type, 'label' => ucwords(str_replace('_', ' ', $type))])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function data(Guest $guest): array
    {
        return [
            'id' => $guest->id,
            'fullName' => $guest->full_name,
            'email' => $guest->email,
            'phone' => $guest->phone,
            'idType' => $guest->id_type,
            'idNumber' => $guest->id_number,
            'isActive' => (bool) $guest->is_active,
            'bookingsCount' => $guest->bookings_count ?? null,
        ];
    }

    private function audit(Request $request, Guest $guest, string $action, string $description): void
    {
        AuditLog::create([
            'team_id' => $guest->team_id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'meta' => ['guest_id' => $guest->id],
            'ip' => $request->ip(),
        ]);
    }
}
