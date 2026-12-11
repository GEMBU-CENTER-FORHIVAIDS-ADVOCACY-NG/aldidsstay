<?php

namespace App\Http\Requests\Admin;

use App\Enums\RoomStatus;
use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRoomRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $roomId = $this->route('room');
        $room = is_numeric($roomId) ? Room::query()->find($roomId) : null;

        return [
            'room_type_id' => [
                'required',
                Rule::exists('room_types', 'id')->where('team_id', currentHotelId()),
            ],
            'number' => [
                'required', 'string', 'max:20',
                Rule::unique('rooms', 'number')
                    ->where('team_id', currentHotelId())
                    ->ignore($room?->id),
            ],
            'floor' => ['nullable', 'string', 'max:10'],
            'status' => ['required', Rule::enum(RoomStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'image' => ['prohibited'],
        ];
    }
}
