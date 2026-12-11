<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\Offer;
use App\Models\RoomType;
use App\Services\AvailabilityService;
use App\Services\PriceCalculator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    use ResolvesApiHotel;

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly PriceCalculator $prices,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->hotel();

        $query = RoomType::query()->where('is_active', true)->with('images');

        if ($capacity = $request->integer('capacity')) {
            $query->where('capacity', '>=', $capacity);
        }

        $maxPrice = $request->input('max_price');
        if (is_numeric($maxPrice) && (float) $maxPrice > 0) {
            $query->where('base_price', '<=', (float) $maxPrice);
        }

        if ($amenity = $request->string('amenity')->toString()) {
            $query->whereHas('hotelAmenities', fn ($q) => $q->where('amenities.slug', $amenity));
        }

        $checkIn = $request->date('check_in');
        $checkOut = $request->date('check_out');

        if ($checkIn && $checkOut && $checkOut->gt($checkIn)) {
            $query->whereHas('rooms', function ($q) use ($checkIn, $checkOut): void {
                $q->where('status', 'available')
                    ->whereDoesntHave('bookings', fn ($b) => $b
                        ->whereNotIn('status', ['cancelled', 'no_show'])
                        ->where('check_in', '<', $checkOut->toDateString())
                        ->where('check_out', '>', $checkIn->toDateString()));
            });
        }

        $roomTypes = $query->orderBy('base_price')
            ->paginate(min(50, max(1, $request->integer('per_page', 15))))
            ->withQueryString()
            ->through(fn (RoomType $type) => $this->roomTypeData($type));

        return response()->json([
            'data' => $roomTypes->items(),
            'meta' => [
                'current_page' => $roomTypes->currentPage(),
                'last_page' => $roomTypes->lastPage(),
                'per_page' => $roomTypes->perPage(),
                'total' => $roomTypes->total(),
            ],
            'amenities' => Amenity::query()->orderBy('name')->get(['id', 'name', 'slug', 'icon'])
                ->map(fn (Amenity $amenity) => [
                    'id' => $amenity->id,
                    'name' => $amenity->name,
                    'slug' => $amenity->slug,
                    'icon' => $amenity->icon,
                ])->values()->all(),
        ]);
    }

    public function show(string $hotelSlug, string $roomSlug): JsonResponse
    {
        $hotel = $this->hotel();

        $roomType = RoomType::withoutHotelScope()
            ->with(['images', 'hotelAmenities'])
            ->where('team_id', $hotel->id)
            ->where('is_active', true)
            ->where('slug', $roomSlug)
            ->first();

        abort_if($roomType === null, 404, 'Room type not found.');

        return response()->json([
            'data' => array_merge($this->roomTypeData($roomType), [
                'amenities' => $roomType->hotelAmenities->map(fn (Amenity $amenity) => [
                    'id' => $amenity->id,
                    'name' => $amenity->name,
                    'icon' => $amenity->icon,
                ])->values()->all(),
            ]),
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $validated = $request->validate([
            'check_in' => ['required', 'date', 'after_or_equal:today'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'promo_code' => ['nullable', 'string', 'max:50'],
        ]);

        $checkIn = Carbon::parse($validated['check_in'])->startOfDay();
        $checkOut = Carbon::parse($validated['check_out'])->startOfDay();
        $capacity = $validated['capacity'] ?? null;

        $offer = null;
        if (! empty($validated['promo_code'])) {
            $offer = Offer::query()
                ->whereRaw('LOWER(code) = ?', [strtolower($validated['promo_code'])])
                ->first();
            $offer = $offer?->isActiveNow() ? $offer : null;
        }

        $roomTypes = $this->availability->roomTypes($checkIn, $checkOut, $capacity);

        return response()->json([
            'data' => [
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkOut->toDateString(),
                'nights' => $checkIn->diffInDays($checkOut),
                'currency' => $hotel->currency,
                'promo_applied' => $offer !== null,
                'room_types' => $roomTypes->map(function (RoomType $type) use ($checkIn, $checkOut, $hotel, $offer) {
                    $rooms = $this->availability->roomsFor($type, $checkIn, $checkOut);

                    return array_merge($this->roomTypeData($type), [
                        'available_rooms' => $rooms->map(fn ($room) => [
                            'id' => $room->id,
                            'number' => $room->number,
                            'floor' => $room->floor,
                        ])->values()->all(),
                        'pricing' => $this->prices->calculate($type, $checkIn, $checkOut, $hotel, $offer),
                    ]);
                })->values()->all(),
            ],
        ]);
    }
}
