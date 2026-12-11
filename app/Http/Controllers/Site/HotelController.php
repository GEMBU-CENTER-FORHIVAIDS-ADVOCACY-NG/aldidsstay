<?php

namespace App\Http\Controllers\Site;

use App\Enums\HotelStatus;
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
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class HotelController extends Controller
{
    public function index(): Response
    {
        $hotels = Team::query()
            ->where('is_public', true)
            ->where('status', HotelStatus::Active->value)
            ->where('is_personal', false)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'city', 'state', 'logo_path', 'cover_path', 'description', 'star_rating']);

        return Inertia::render('public/hotels', [
            'hotels' => $hotels->map(fn (Team $hotel) => [
                'id' => $hotel->id,
                'name' => $hotel->name,
                'slug' => $hotel->slug,
                'city' => $hotel->city,
                'state' => $hotel->state,
                'description' => $hotel->description,
                'starRating' => $hotel->star_rating,
                'logoUrl' => $hotel->logoUrl(),
                'coverUrl' => $hotel->coverUrl(),
                'url' => route('public.home', $hotel->slug),
            ])->values(),
        ]);
    }

    private function hotel(): Team
    {
        $hotel = currentHotel();

        abort_unless($hotel !== null && $hotel->isPublic(), 404, 'Hotel not found.');

        return $hotel;
    }

    public function home(): Response
    {
        $this->hotel();

        $featuredItems = MenuItem::query()
            ->where('is_available', true)
            ->where('is_featured', true)
            ->orderBy('id')
            ->limit(6)
            ->get();

        if ($featuredItems->isEmpty()) {
            $featuredItems = MenuItem::query()
                ->where('is_available', true)
                ->orderBy('id')
                ->limit(6)
                ->get();
        }

        $gallery = GalleryImage::query()
            ->orderBy('sort_order')
            ->get(['id', 'path', 'caption', 'sort_order']);

        $restaurantImage = $gallery->first(
            fn (GalleryImage $image) => str_contains(mb_strtolower((string) $image->caption), 'restaurant'),
        ) ?? $gallery->first();

        return Inertia::render('public/home', [
            'featuredRooms' => RoomType::query()
                ->where('is_active', true)
                ->with('images')
                ->orderBy('base_price')
                ->limit(6)
                ->get()
                ->map(fn (RoomType $type) => $this->roomTypeData($type)),
            'featuredItems' => $featuredItems
                ->map(fn (MenuItem $item) => $this->menuItemData($item)),
            'amenities' => Amenity::query()->orderBy('name')->limit(12)->get(['id', 'name', 'icon']),
            'reviews' => $this->approvedReviews(6),
            'gallery' => $gallery
                ->take(6)
                ->map(fn (GalleryImage $image) => [
                    'id' => $image->id,
                    'url' => $image->url(),
                    'caption' => $image->caption,
                ])
                ->values(),
            'restaurantImage' => $restaurantImage?->url(),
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
            'roomTypes' => $query->with('images')
                ->orderBy('base_price')
                ->orderBy('id')
                ->paginate(12)
                ->withQueryString()
                ->through(fn (RoomType $type) => $this->roomTypeData($type)),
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

    public function room(Request $request): Response
    {
        $hotel = $this->hotel();
        $slug = trim((string) $request->route('slug'));

        $roomType = RoomType::withoutHotelScope()
            ->with(['images', 'hotelAmenities'])
            ->where('team_id', $hotel->id)
            ->where('is_active', true)
            ->where(function ($query) use ($slug): void {
                $query->where('slug', $slug)
                    ->orWhereRaw('LOWER(slug) = ?', [mb_strtolower($slug)]);

                if (ctype_digit($slug)) {
                    $query->orWhereKey((int) $slug);
                }
            })
            ->first();

        abort_unless($roomType !== null, 404);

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

        $search = trim($request->string('search')->toString());
        $categorySlug = trim($request->string('category')->toString());
        $dietary = trim($request->string('dietary')->toString());
        $maxPrice = $request->input('max_price');

        $items = MenuItem::query()
            ->with('category')
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->when(config('hotel.menu.show_sold_out', true) === false, fn ($query) => $query->where('is_available', true))
            ->when($categorySlug !== '', fn ($query) => $query->whereHas(
                'category',
                fn ($category) => $category->where('slug', $categorySlug),
            ))
            ->when($dietary !== '', fn ($query) => $query->whereJsonContains('dietary_tags', $dietary))
            ->when(is_numeric($maxPrice) && (float) $maxPrice > 0, fn ($query) => $query->where('price', '<=', (float) $maxPrice))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%');
            }))
            ->orderBy(MenuCategory::query()
                ->select('sort_order')
                ->whereColumn('menu_categories.id', 'menu_items.category_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(24)
            ->withQueryString();

        $categories = $items->getCollection()
            ->groupBy('category_id')
            ->map(function ($categoryItems): array {
                $category = $categoryItems->first()->category;

                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'items' => $categoryItems->map(fn (MenuItem $item) => $this->menuItemData($item))->values()->all(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('public/menu', [
            'categories' => $categories,
            'pagination' => [
                'links' => $items->linkCollection(),
                'from' => $items->firstItem(),
                'to' => $items->lastItem(),
                'total' => $items->total(),
            ],
            'search' => $search,
            'filters' => [
                'category' => $categorySlug !== '' ? $categorySlug : null,
                'dietary' => $dietary !== '' ? $dietary : null,
                'max_price' => is_numeric($maxPrice) && (float) $maxPrice > 0 ? (float) $maxPrice : null,
            ],
            'categoriesList' => Cache::remember(
                hotelCacheKey('menu:categories-list'),
                now()->addMinutes(10),
                fn () => MenuCategory::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug'])
                    ->map(fn (MenuCategory $category) => [
                        'id' => $category->id,
                        'name' => $category->name,
                        'slug' => $category->slug,
                    ])->values()->all(),
            ),
            'dietaryOptions' => ['vegetarian', 'vegan', 'gluten-free', 'spicy'],
        ]);
    }

    public function gallery(): Response
    {
        $this->hotel();

        return Inertia::render('public/gallery', [
            'images' => GalleryImage::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->paginate(24)
                ->withQueryString()
                ->through(fn (GalleryImage $image) => [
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
            'station' => $item->station?->value ?? 'kitchen',
        ];
    }
}
