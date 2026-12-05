<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveOfferRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $hotelId = currentHotelId();
        $offerId = $this->route('offer')?->id;

        return [
            'title' => ['required', 'string', 'max:150'],
            'slug' => [
                'required', 'string', 'max:170', 'regex:/^[a-z0-9-]+$/',
                Rule::unique('offers', 'slug')->ignore($offerId)->where(fn ($q) => $q->where('team_id', $hotelId)),
            ],
            'code' => [
                'nullable', 'string', 'max:50', 'regex:/^[A-Z0-9-]+$/i',
                Rule::unique('offers', 'code')->ignore($offerId)->where(fn ($q) => $q->where('team_id', $hotelId)),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'required_if:discount_type,percent'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'required_if:discount_type,fixed'],
            'min_total' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        $this->merge([
            'code' => is_string($code) && $code !== '' ? strtoupper(trim($code)) : null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
