<?php

namespace App\Http\Requests\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveBookingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'guest_id' => [
                'nullable',
                'integer',
                Rule::exists('guests', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId())),
            ],
            'room_id' => [
                'required',
                'integer',
                Rule::exists('rooms', 'id')->where(fn ($query) => $query->where('team_id', currentHotelId())),
            ],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'full_name' => [Rule::requiredIf(fn (): bool => blank($this->input('guest_id'))), 'nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email:rfc', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'rate_override' => ['nullable', 'numeric', 'min:0'],
            'rate_override_reason' => [Rule::requiredIf(fn (): bool => filled($this->input('rate_override'))), 'nullable', 'string', 'max:500'],
            'status' => ['required', Rule::enum(BookingStatus::class)],
            'source' => ['required', Rule::enum(BookingSource::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (filled($this->input('guest_id'))) {
                return;
            }

            if (blank($this->input('email')) && blank($this->input('phone'))) {
                $validator->errors()->add('email', 'Provide an email or phone number for the guest.');
                $validator->errors()->add('phone', 'Provide an email or phone number for the guest.');
            }
        });
    }
}
