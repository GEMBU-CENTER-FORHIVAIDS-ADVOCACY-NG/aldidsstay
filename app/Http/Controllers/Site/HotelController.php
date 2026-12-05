<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactRequest;
use App\Http\Requests\Site\StoreReviewRequest;
use App\Models\Amenity;
use App\Models\ContactMessage;
use App\Models\GalleryImage;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RestaurantTable;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HotelController extends Controller
{
    private function hotel(): Team
    {
        $hotel = currentHotel();

        abort_unless($hotel !== null && $hotel->isPublic(), 404, 'Hotel not found.');

        return $hotel;
    }

    public function home(): Response
    {
        $this->hotel();

        return Inertia::render('public/home', [
            'featuredRooms' => RoomType::query()
                ->where('is_active', true)
                ->with('images')
                ->orderBy('base_price')
                ->limit(6)
                ->get()
                ->map(fn (RoomType $type) => $this->roomTypeData($type)),
            'featuredItems' => MenuItem::query()
                ->where('is_available', true)
                ->where('is_featured', true)
                ->limit(6)
                ->get()
                ->map(fn (MenuItem $item) => $this->menuItemData($item)),
            'amenities' => Amenity::query()->orderBy('name')->limit(12)->get(['id', 'name', 'icon']),
            'reviews' => $this->approvedReviews(6),
            'gallery' => GalleryImage::query()
                ->orderBy('sort_order')
                ->limit(6)
                ->get(['id', 'path', 'caption'])
                ->map(fn (GalleryImage $image) => [
                    'id' => $image->id,
                    'url' => $image->url(),
                    'caption' => $image->caption,
                ]),
        ]);
    }

    public function about(): Response
    {
        $hotel = $this->hotel();

        return Inertia::render('public/about', [
            'amenities' => Amenity::query()->orderBy('name')->get(['id', 'name', 'icon']),
            'reviews' => $this->approvedReviews(6),
            'coverUrl' => $hotel->coverUrl(),
        ]);
    }

    public function rooms(Request $request): Response
    {
        $this->hotel();

        $query = RoomType::query()->where('is_active', true);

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

        return Inertia::render('public/rooms', [
            'roomTypes' => $query->with('images')->orderBy('base_price')->get()
                ->map(fn (RoomType $type) => $this->roomTypeData($type)),
            'amenitiesList' => Amenity::query()->orderBy('name')->get(['id', 'name', 'slug']),
            'filters' => [
                'capacity' => $request->integer('capacity') ?: null,
                'max_price' => is_numeric($maxPrice) ? (float) $maxPrice : null,
                'amenity' => $amenity ?? null,
                'check_in' => $request->string('check_in')->toString() ?: null,
                'check_out' => $request->string('check_out')->toString() ?: null,
            ],
        ]);
    }

    public function room(string $slug): Response
    {
        $this->hotel();

        $roomType = RoomType::query()
            ->where('slug', $slug)
            ->with(['images', 'hotelAmenities'])
            ->firstOrFail();

        return Inertia::render('public/room-show', [
            'roomType' => [
                ...$this->roomTypeData($roomType),
                'amenities' => $roomType->hotelAmenities->map(fn (Amenity $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'icon' => $a->icon,
                ])->values()->all(),
            ],
            'reviews' => $this->approvedReviews(),
        ]);
    }

    public function restaurant(): Response
    {
        $this->hotel();

        return Inertia::render('public/restaurant', [
            'featuredItems' => MenuItem::query()
                ->where('is_available', true)
                ->where('is_featured', true)
                ->limit(8)
                ->get()
                ->map(fn (MenuItem $item) => $this->menuItemData($item)),
            'tables' => RestaurantTable::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'capacity', 'location']),
        ]);
    }

    public function menu(Request $request): Response
    {
        $this->hotel();

        $categories = MenuCategory::query()
            ->where('is_active', true)
            ->with(['items' => fn ($q) => $q->orderBy('name')])
            ->orderBy('sort_order')
            ->get();

        $search = $request->string('search')->toString();

        if ($search !== '') {
            $term = '%'.$search.'%';
            $categories = $categories->map(function (MenuCategory $category) use ($term): MenuCategory {
                $category->setRelation('items', $category->items->filter(
                    fn (MenuItem $item) => str_contains(strtolower($item->name), strtolower(trim($term, '%')))
                        || str_contains(strtolower($item->description ?? ''), strtolower(trim($term, '%'))),
                )->values());

                return $category;
            })->filter(fn (MenuCategory $category) => $category->items->isNotEmpty())->values();
        }

        return Inertia::render('public/menu', [
            'categories' => $categories->map(fn (MenuCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'items' => $category->items->map(fn (MenuItem $item) => $this->menuItemData($item))->values()->all(),
            ])->values()->all(),
            'search' => $search,
        ]);
    }

    public function gallery(): Response
    {
        $this->hotel();

        return Inertia::render('public/gallery', [
            'images' => GalleryImage::query()
                ->orderBy('sort_order')
                ->get()
                ->map(fn (GalleryImage $image) => [
                    'id' => $image->id,
                    'url' => $image->url(),
                    'caption' => $image->caption,
                ]),
        ]);
    }

    public function contact(): Response
    {
        $hotel = $this->hotel();

        return Inertia::render('public/contact', [
            'contact' => [
                'address' => $hotel->address,
                'city' => $hotel->city,
                'state' => $hotel->state,
                'country' => $hotel->country,
                'phone' => $hotel->phone,
                'email' => $hotel->email,
            ],
        ]);
    }

    public function contactStore(ContactRequest $request): RedirectResponse
    {
        $this->hotel();

        ContactMessage::create($request->validated());

        return back()->with('status', 'message-sent');
    }

    public function review(Request $request): Response
    {
        $hotel = $this->hotel();

        return Inertia::render('public/review', [
            'reviews' => $this->approvedReviews(6),
            'prefill' => [
                'booking_reference' => $request->string('booking')->toString(),
                'order_number' => $request->string('order')->toString(),
            ],
        ]);
    }

    public function reviewStore(StoreReviewRequest $request): RedirectResponse
    {
        $hotel = $this->hotel();
        $booking = $request->eligibleBooking();
        $order = $request->eligibleOrder();

        $reviewable = $booking ?? $order ?? $hotel;

        Review::create([
            'team_id' => $hotel->id,
            'user_id' => $request->user()?->id,
            'guest_id' => $booking?->guest_id ?? $order?->guest_id,
            'booking_id' => $booking?->id,
            'order_id' => $order?->id,
            'reviewable_type' => $reviewable::class,
            'reviewable_id' => $reviewable->id,
            'author_name' => $request->validated('name'),
            'author_email' => strtolower((string) $request->validated('email')),
            'rating' => (int) $request->validated('rating'),
            'comment' => $request->validated('comment'),
            'is_approved' => false,
        ]);

        return back()->with('status', 'review-sent');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function approvedReviews(int $limit = 10)
    {
        return Review::query()
            ->where('is_approved', true)
            ->with(['reviewable', 'guest', 'user'])
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (Review $review) => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'author' => $review->author_name ?: ($review->guest?->full_name ?? $review->user?->name ?? 'Guest'),
                'subject' => method_exists($review->reviewable, 'name')
                    ? $review->reviewable->name
                    : class_basename($review->reviewable_type),
            ]);
    }

    /** @return array<string, mixed> */
    private function roomTypeData(RoomType $type): array
    {
        return [
            'id' => $type->id,
            'name' => $type->name,
            'slug' => $type->slug,
            'description' => $type->description,
            'basePrice' => (float) $type->base_price,
            'capacity' => $type->capacity,
            'bedType' => $type->bed_type,
            'size' => $type->size,
            'amenities' => $type->amenities ?? [],
            'images' => $type->images->map(fn ($image) => [
                'id' => $image->id,
                'url' => $image->url(),
            ])->values()->all(),
            'availableRooms' => Room::query()
                ->where('room_type_id', $type->id)
                ->where('status', 'available')
                ->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function menuItemData(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'slug' => $item->slug,
            'description' => $item->description,
            'price' => (float) $item->price,
            'imageUrl' => $item->imageUrl(),
            'isAvailable' => $item->is_available,
            'isFeatured' => $item->is_featured,
            'dietaryTags' => $item->dietary_tags ?? [],
            'preparationTime' => $item->preparation_time,
        ];
    }
}
