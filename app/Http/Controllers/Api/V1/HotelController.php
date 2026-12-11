<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\HotelStatus;
use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContactRequest;
use App\Models\ContactMessage;
use App\Models\GalleryImage;
use App\Models\Review;
use App\Models\Team;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HotelController extends Controller
{
    use ResolvesApiHotel;

    public function index(Request $request): JsonResponse
    {
        $search = trim($request->string('q')->toString());

        $hotels = Team::query()
            ->where('is_public', true)
            ->where('status', HotelStatus::Active->value)
            ->where('is_personal', false)
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('city', 'like', '%'.$search.'%')
                    ->orWhere('state', 'like', '%'.$search.'%');
            }))
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $hotels->map(fn (Team $hotel) => $this->hotelData($hotel))->values()->all(),
        ]);
    }

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->hotelData($this->hotel()),
        ]);
    }

    public function gallery(Request $request): JsonResponse
    {
        $this->hotel();

        $images = GalleryImage::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(min(50, max(1, $request->integer('per_page', 24))))
            ->through(fn (GalleryImage $image) => [
                'id' => $image->id,
                'url' => $image->url(),
                'caption' => $image->caption,
                'sort_order' => $image->sort_order,
            ]);

        return response()->json($this->paginated($images));
    }

    public function reviews(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $reviews = Review::query()
            ->where('is_approved', true)
            ->with(['reviewable', 'guest', 'user'])
            ->latest()
            ->limit(min(50, max(1, $request->integer('limit', 10))))
            ->get()
            ->map(fn (Review $review) => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'author' => $review->author_name ?: ($review->guest?->full_name ?? $review->user?->name ?? 'Guest'),
                'subject' => method_exists($review->reviewable, 'name') ? $review->reviewable->name : class_basename($review->reviewable_type),
                'hotel' => $hotel->name,
            ])

            ->values()
            ->all();

        return response()->json(['data' => $reviews]);
    }

    public function contactStore(ContactRequest $request): JsonResponse
    {
        $this->hotel();

        $message = ContactMessage::create($request->validated());

        return response()->json([
            'data' => [
                'id' => $message->id,
                'message' => 'Your message has been sent to the hotel.',
            ],
        ], 201);
    }

    /** @param  LengthAwarePaginator<mixed>  $paginator */
    private function paginated($paginator): array
    {
        return [
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
