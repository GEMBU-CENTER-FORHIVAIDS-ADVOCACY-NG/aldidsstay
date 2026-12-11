<?php

namespace App\Http\Requests\Settings;

use App\Enums\TeamPermission;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWalletSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $team = $this->route('team');

        if ($user === null || ! $team instanceof Team) {
            return false;
        }

        return $user->isSuperAdmin() || $user->hasTeamPermission($team, TeamPermission::ManageWallet);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enabled' => ['boolean'],
            'min_topup' => ['required', 'numeric', 'min:0'],
            'max_topup' => ['required', 'numeric', 'min:0', 'gte:min_topup'],
            'max_balance' => ['required', 'numeric', 'min:0', 'gte:max_topup'],
            'refund_to_wallet_default' => ['boolean'],
            'low_balance_threshold' => ['nullable', 'numeric', 'min:0'],
            'transfers_enabled' => ['boolean'],
            'withdrawals_enabled' => ['boolean'],
            'adjustment_approval_threshold' => ['nullable', 'numeric', 'min:0'],
            'suspicious_hourly_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'bonus_rules' => ['array', 'max:10'],
            'bonus_rules.*.min' => ['required', 'numeric', 'min:0'],
            'bonus_rules.*.bonus' => ['nullable', 'numeric', 'min:0'],
            'bonus_rules.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
