<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveRoomTypeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('amenities'))) {
            $this->merge([
                'amenities' => collect(explode(',', $this->string('amenities')->toString()))
                    ->map(fn (string $value) => trim($value))
                    ->filter()
                    ->values()
                    ->all(),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'capacity' => ['required', 'integer', 'min:1', 'max:20'],
            'bed_type' => ['nullable', 'string', 'max:50'],
            'size' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => ['string', 'max:80'],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'max:5120'],
        ];
    }
}
