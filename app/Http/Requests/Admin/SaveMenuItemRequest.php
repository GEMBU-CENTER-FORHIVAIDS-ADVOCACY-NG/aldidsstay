<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveMenuItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('dietary_tags'))) {
            $this->merge([
                'dietary_tags' => collect(explode(',', $this->string('dietary_tags')->toString()))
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
            'category_id' => [
                'required',
                Rule::exists('menu_categories', 'id')->where('team_id', currentHotelId()),
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'is_available' => ['boolean'],
            'is_featured' => ['boolean'],
            'dietary_tags' => ['nullable', 'array'],
            'dietary_tags.*' => ['string', 'max:40'],
            'preparation_time' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ];
    }
}
