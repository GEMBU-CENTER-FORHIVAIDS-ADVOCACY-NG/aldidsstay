<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\RoomRateOverride;
use App\Models\RoomType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoomRateOverrideController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', RoomRateOverride::class);

        return Inertia::render('admin/rates/index', [
            'rates' => RoomRateOverride::query()
                ->with('roomType')
                ->orderBy('starts_on')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (RoomRateOverride $rate) => [
                    'id' => $rate->id,
                    'roomType' => $rate->roomType?->name,
                    'roomTypeId' => $rate->room_type_id,
                    'startsOn' => $rate->starts_on?->toDateString(),
                    'endsOn' => $rate->ends_on?->toDateString(),
                    'nightlyRate' => (float) $rate->nightly_rate,
                    'label' => $rate->label,
                ]),
            'roomTypes' => RoomType::query()->orderBy('name')->get(['id', 'name', 'base_price'])
                ->map(fn (RoomType $type) => [
                    'id' => $type->id,
                    'label' => $type->name.' · base '.number_format((float) $type->base_price, 2),
                ])->values()->all(),
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', RoomRateOverride::class);

        $data = $request->validate($this->rules());

        $rate = RoomRateOverride::create($data);
        $this->audit($request, $rate, 'rates.created', 'Created a seasonal rate override.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Seasonal rate created.')]);

        return back();
    }

    public function update(Request $request, string $currentTeam, string $rate): RedirectResponse
    {
        $model = RoomRateOverride::query()->findOrFail($rate);
        Gate::authorize('update', $model);

        $model->update($request->validate($this->rules()));
        $this->audit($request, $model, 'rates.updated', 'Updated a seasonal rate override.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Seasonal rate updated.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $rate): RedirectResponse
    {
        $model = RoomRateOverride::query()->findOrFail($rate);
        Gate::authorize('delete', $model);

        $this->audit($request, $model, 'rates.deleted', 'Deleted a seasonal rate override.');
        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Seasonal rate deleted.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'room_type_id' => ['required', 'integer', Rule::exists('room_types', 'id')->where('team_id', currentHotelId())],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'nightly_rate' => ['required', 'numeric', 'min:0'],
            'label' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function audit(Request $request, RoomRateOverride $rate, string $action, string $description): void
    {
        AuditLog::create([
            'team_id' => $rate->team_id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'meta' => ['room_rate_override_id' => $rate->id],
            'ip' => $request->ip(),
        ]);
    }
}
