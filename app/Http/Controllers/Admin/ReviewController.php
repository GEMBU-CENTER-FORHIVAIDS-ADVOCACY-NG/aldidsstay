<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Review::class);

        $status = $request->string('status')->toString();
        $query = Review::query()
            ->with(['reviewable', 'guest', 'user', 'booking:id,reference', 'order:id,order_number'])
            ->when($status === 'approved', fn ($q) => $q->where('is_approved', true))
            ->when($status === 'pending', fn ($q) => $q->where('is_approved', false));

        $summary = [
            'total' => (clone $query)->count(),
            'approved' => (clone $query)->where('is_approved', true)->count(),
            'pending' => (clone $query)->where('is_approved', false)->count(),
            'average' => round((float) ((clone $query)->where('is_approved', true)->avg('rating') ?? 0), 2),
        ];

        $reviews = $query->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Review $review) => $this->data($review));

        return Inertia::render('admin/reviews/index', [
            'reviews' => $reviews,
            'filters' => ['status' => $status],
            'summary' => $summary,
        ]);
    }

    public function update(Request $request, string $currentTeam, string $review): RedirectResponse
    {
        $model = Review::query()->findOrFail($review);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'is_approved' => ['required', 'boolean'],
        ]);

        $model->update(['is_approved' => $data['is_approved']]);

        AuditLog::create([
            'team_id' => $model->team_id,
            'user_id' => $request->user()?->id,
            'action' => $data['is_approved'] ? 'review.approved' : 'review.rejected',
            'description' => ($data['is_approved'] ? 'Approved' : 'Rejected').' review #'.$model->id.'.',
            'meta' => ['review_id' => $model->id],
            'ip' => $request->ip(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['is_approved'] ? __('Review approved.') : __('Review rejected.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $review): RedirectResponse
    {
        $model = Review::query()->findOrFail($review);
        Gate::authorize('delete', $model);

        AuditLog::create([
            'team_id' => $model->team_id,
            'user_id' => $request->user()?->id,
            'action' => 'review.deleted',
            'description' => 'Deleted review #'.$model->id.'.',
            'meta' => ['review_id' => $model->id],
            'ip' => $request->ip(),
        ]);

        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Review deleted.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function data(Review $review): array
    {
        $subject = 'Hotel';

        if ($review->reviewable !== null) {
            $subject = data_get($review->reviewable, 'name') ?? class_basename($review->reviewable_type);
        }

        return [
            'id' => $review->id,
            'rating' => (int) $review->rating,
            'comment' => $review->comment,
            'author' => $review->author_name ?: ($review->guest?->full_name ?? $review->user?->name ?? 'Guest'),
            'email' => $review->author_email,
            'subject' => $subject,
            'source' => $review->booking_id ? 'Booking' : ($review->order_id ? 'Order' : 'General'),
            'sourceRef' => $review->booking?->reference ?? $review->order?->order_number,
            'isApproved' => (bool) $review->is_approved,
            'createdAt' => $review->created_at?->toDayDateTimeString(),
        ];
    }
}
