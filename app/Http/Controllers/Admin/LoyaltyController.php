<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyAccount;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LoyaltyController extends Controller
{
    public function __construct(private readonly LoyaltyService $loyalty) {}

    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', LoyaltyAccount::class);

        $search = $request->string('q')->toString();

        $accounts = LoyaltyAccount::query()
            ->with(['user', 'guest', 'customer'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->whereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'))
                        ->orWhereHas('guest', fn ($guest) => $guest->where('full_name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%'))
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
                });
            })
            ->orderByDesc('points_balance')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (LoyaltyAccount $account) => [
                'id' => $account->id,
                'holderName' => $account->user?->name ?? $account->guest?->full_name ?? $account->customer?->name ?? 'Guest',
                'holderEmail' => $account->user?->email ?? $account->guest?->email ?? $account->customer?->email,
                'pointsBalance' => (int) $account->points_balance,
                'lifetimePoints' => (int) $account->lifetime_points,
                'createdAt' => $account->created_at?->toDayDateTimeString(),
            ]);

        return Inertia::render('admin/loyalty/index', [
            'accounts' => $accounts,
            'filters' => ['q' => $search],
            'totals' => [
                'pointsOutstanding' => (int) LoyaltyAccount::query()->sum('points_balance'),
                'lifetimePoints' => (int) LoyaltyAccount::query()->sum('lifetime_points'),
            ],
        ]);
    }

    public function adjust(Request $request, string $currentTeam, string $account): RedirectResponse
    {
        $model = LoyaltyAccount::query()->findOrFail($account);
        Gate::authorize('update', $model);

        $validated = $request->validate([
            'points' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->loyalty->adjust(
                $model,
                (int) $validated['points'],
                $validated['reason'],
                'LOYALTY-ADJ-'.Str::upper(Str::random(10)),
                $request->user(),
            );
        } catch (\Throwable $exception) {
            return back()->withErrors(['loyalty' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Loyalty points adjusted.')]);

        return back();
    }
}
