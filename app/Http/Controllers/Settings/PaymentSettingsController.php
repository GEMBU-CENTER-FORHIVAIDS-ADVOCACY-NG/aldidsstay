<?php

namespace App\Http\Controllers\Settings;

use App\Enums\PaymentMode;
use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePaymentSettingsRequest;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PaymentSettingsController extends Controller
{
    public function __construct(
        private readonly PaymentSettings $settings,
        private readonly PaymentManager $manager,
    ) {}

    public function edit(Request $request, Team $team): Response
    {
        $this->authorize($request->user(), $team);

        return Inertia::render('settings/payments', [
            'team' => [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
            ],
            'gateways' => $this->settings->presentation($team),
            'currency' => $team->currency ?: config('hotel.currency', 'NGN'),
            'minAmount' => (float) Setting::get('payments.min_amount', config('hotel.min_topup_amount', 1000)),
            'depositPercent' => (float) Setting::get(
                'payments.deposit_percent',
                config('hotel.booking.deposit_percent', 30),
            ),
            'canManage' => true,
            'csrfToken' => csrf_token(),
        ]);
    }

    public function update(UpdatePaymentSettingsRequest $request, Team $team): RedirectResponse
    {
        $this->authorize($request->user(), $team);
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $team) {
            foreach ($validated['gateways'] ?? [] as $provider => $values) {
                $this->settings->save($team, PaymentProvider::from($provider), $values);
            }

            Setting::put('payments.min_amount', (float) $validated['min_amount']);
            Setting::put('payments.deposit_percent', (float) $validated['deposit_percent']);

            if ($validated['currency'] !== $team->currency) {
                $team->update(['currency' => $validated['currency']]);
            }

            AuditLog::create([
                'team_id' => $team->id,
                'user_id' => auth()->id(),
                'action' => 'payments.settings.updated',
                'description' => 'Updated payment gateway settings.',
                'meta' => [
                    'providers' => array_keys($validated['gateways'] ?? []),
                    'currency' => $validated['currency'],
                ],
                'ip' => request()->ip(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment settings saved.')]);

        return back();
    }

    public function test(Request $request, Team $team, string $provider): JsonResponse
    {
        $this->authorize($request->user(), $team);

        $providerEnum = PaymentProvider::tryFrom($provider);

        if ($providerEnum === null || ! $providerEnum->isOnline()) {
            return response()->json(['ok' => false, 'message' => 'Unknown gateway.'], 422);
        }

        $config = $this->settings->config(
            $team,
            $providerEnum,
            $request->enum('mode', PaymentMode::class) ?? PaymentMode::Test,
        );

        if (! $config->hasCredentials()) {
            return response()->json(['ok' => false, 'message' => 'Save credentials before testing.'], 422);
        }

        try {
            $ok = $this->manager->driver($config)->testConnection();
        } catch (\Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'ok' => $ok,
            'message' => $ok ? 'Connection successful.' : 'The gateway rejected these credentials.',
        ], $ok ? 200 : 422);
    }

    private function authorize(?User $user, Team $team): void
    {
        abort_if($user === null, 403);
        abort_unless(
            $user->isSuperAdmin() || $user->hasTeamPermission($team, TeamPermission::ManageGateways),
            403,
        );
    }
}
