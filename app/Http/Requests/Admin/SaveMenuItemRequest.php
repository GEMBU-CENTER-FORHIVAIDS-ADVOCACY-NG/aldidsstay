<?php

namespace App\Http\Requests\Admin;

use App\Enums\MenuStation;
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
            'track_stock' => ['boolean'],
            'stock_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999.999'],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0', 'max:999999.999'],
            'inventory_item_id' => ['nullable', 'integer', Rule::exists('inventory_items', 'id')->where('team_id', currentHotelId())],
            'inventory_consumption' => ['nullable', 'numeric', 'min:0.001', 'max:999999.999'],
            'ingredients' => ['nullable', 'array'],
            'ingredients.*.inventory_item_id' => ['required', 'integer', 'distinct', Rule::exists('inventory_items', 'id')->where('team_id', currentHotelId())],
            'ingredients.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:999999.999'],
            'is_featured' => ['boolean'],
            'dietary_tags' => ['nullable', 'array'],
            'dietary_tags.*' => ['string', 'max:40'],
            'preparation_time' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'station' => ['nullable', Rule::enum(MenuStation::class)],
            'barcode' => [
                'nullable', 'string', 'max:60',
                Rule::unique('menu_items', 'barcode')->where('team_id', currentHotelId())->ignore($this->route('item')),
            ],
        ];
    }
}
