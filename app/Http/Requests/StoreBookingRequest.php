<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'room_id' => [
                'required',
                'integer',
                Rule::exists('rooms', 'id')->where(
                    fn ($query) => $query->where('team_id', currentHotelId()),
                ),
            ],
            'check_in' => ['required', 'date', 'after_or_equal:today'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'full_name' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email:rfc,dns', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'create_account' => ['nullable', 'boolean'],
            'password' => [
                Rule::requiredIf(fn () => $this->boolean('create_account') && ! $this->user()),
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.email' => 'Please enter a valid email address.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->user()) {
                return;
            }

            $messages = [
                'full_name' => 'Please enter the guest full name.',
                'email' => 'Please enter the guest email address.',
                'phone' => 'Please enter the guest phone number.',
            ];

            foreach ($messages as $field => $message) {
                if (blank($this->input($field))) {
                    $validator->errors()->add($field, $message);
                }
            }
        });
    }
}
