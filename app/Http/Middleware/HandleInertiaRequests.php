<?php

namespace App\Http\Middleware;

use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Services\Wallets\WalletService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $currentTeam = $user?->currentTeam;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => fn () => app()->getLocale(),
            'platformCoverUrl' => fn () => \App\Models\Team::query()
                ->where('is_public', true)
                ->where('status', \App\Enums\HotelStatus::Active->value)
                ->whereNotNull('cover_path')
                ->orderBy('id')
                ->first()?->coverUrl(),
            'auth' => [
                'user' => $user,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentTeam' => fn () => $currentTeam ? $user?->toUserTeam($currentTeam) : null,
            'teams' => fn () => $user?->toUserTeams(includeCurrent: true) ?? [],
            'hotel' => fn () => currentHotel()?->toPublicArray() ?? null,
            'wallet' => function () use ($user) {
                $hotel = currentHotel();

                if ($user === null || $hotel === null) {
                    return null;
                }

                $wallet = app(WalletService::class)->findForOwner($hotel, $user);

                return $wallet === null ? null : [
                    'balance' => (float) $wallet->balance,
                    'currency' => $wallet->currency,
                    'status' => $wallet->status?->value ?? 'active',
                    'url' => route('public.wallet.index', $hotel->slug),
                ];
            },
            'isSuperAdmin' => fn () => $user?->isSuperAdmin() ?? false,
            'isHotelOwner' => fn () => $user && $currentTeam
                ? $user->hotelRole($currentTeam)?->value === TeamRole::Owner->value
                : false,
            'permissions' => fn () => $user && $currentTeam
                ? collect(TeamPermission::cases())
                    ->mapWithKeys(fn ($permission) => [$permission->value => $user->hasHotelPermission($permission, $currentTeam)])
                    ->all()
                : [],
            'flash' => fn () => $request->session()->only(['status', 'error']),
        ];
    }
}
