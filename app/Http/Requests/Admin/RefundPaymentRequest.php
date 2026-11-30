<?php

namespace App\Http\Requests\Admin;

use App\Enums\RefundDestination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefundPaymentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'reason' => ['required', 'string', 'max:500'],
            'destination' => ['sometimes', Rule::enum(RefundDestination::class)],
        ];
    }
}
