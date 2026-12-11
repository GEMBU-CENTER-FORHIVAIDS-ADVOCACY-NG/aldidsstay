<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveOfferRequest;
use App\Models\Offer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OfferController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', Offer::class);

        return Inertia::render('admin/offers/index', [
            'offers' => Offer::query()
                ->latest()
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Offer $offer) => $this->data($offer)),
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', Offer::class);

        return Inertia::render('admin/offers/form', ['offer' => null]);
    }

    public function store(SaveOfferRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', Offer::class);

        $data = $request->validated();
        $data['team_id'] = currentHotelId();

        Offer::create($data);

        return redirect()->route('admin.offers.index', $currentTeam)->with('success', 'Promo code created.');
    }

    public function edit(string $currentTeam, Offer $offer): Response
    {
        Gate::authorize('update', $offer);

        return Inertia::render('admin/offers/form', ['offer' => $this->data($offer)]);
    }

    public function update(SaveOfferRequest $request, string $currentTeam, Offer $offer): RedirectResponse
    {
        Gate::authorize('update', $offer);

        $offer->update($request->validated());

        return redirect()->route('admin.offers.index', $currentTeam)->with('success', 'Promo code updated.');
    }

    public function destroy(string $currentTeam, Offer $offer): RedirectResponse
    {
        Gate::authorize('delete', $offer);

        $offer->delete();

        return redirect()->route('admin.offers.index', $currentTeam)->with('success', 'Promo code deleted.');
    }

    /** @return array<string, mixed> */
    private function data(Offer $offer): array
    {
        return [
            'id' => $offer->id,
            'title' => $offer->title,
            'slug' => $offer->slug,
            'code' => $offer->code,
            'description' => $offer->description,
            'discountType' => $offer->discount_type,
            'discountPercent' => $offer->discount_percent !== null ? (float) $offer->discount_percent : null,
            'discountAmount' => $offer->discount_amount !== null ? (float) $offer->discount_amount : null,
            'minTotal' => $offer->min_total !== null ? (float) $offer->min_total : null,
            'maxDiscount' => $offer->max_discount !== null ? (float) $offer->max_discount : null,
            'maxUses' => $offer->max_uses,
            'usedCount' => $offer->used_count,
            'startsAt' => $offer->starts_at?->toDateTimeString(),
            'endsAt' => $offer->ends_at?->toDateTimeString(),
            'isActive' => $offer->is_active,
        ];
    }
}
