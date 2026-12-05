<?php

namespace App\Http\Requests\Site;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Review;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:120'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:10', 'max:2000'],
            'booking_reference' => ['nullable', 'string', 'max:40'],
            'order_number' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $hotel = currentHotel();
            if ($hotel === null) {
                $validator->errors()->add('email', 'Hotel not found.');

                return;
            }

            $bookingRef = trim((string) $this->input('booking_reference', ''));
            $orderNo = trim((string) $this->input('order_number', ''));
            $email = strtolower((string) $this->input('email'));

            if ($bookingRef === '' && $orderNo === '') {
                $validator->errors()->add('booking_reference', 'Provide a checked-out booking reference or a completed order number.');

                return;
            }

            if ($bookingRef !== '') {
                $booking = Booking::query()
                    ->where('reference', $bookingRef)
                    ->where('status', BookingStatus::CheckedOut)
                    ->whereHas('guest', fn ($q) => $q->whereRaw('LOWER(email) = ?', [$email]))
                    ->first();

                if (! $booking) {
                    $validator->errors()->add('booking_reference', 'No checked-out booking found for that reference and email.');

                    return;
                }

                if (Review::query()->where('booking_id', $booking->id)->exists()) {
                    $validator->errors()->add('booking_reference', 'This booking has already been reviewed.');

                    return;
                }

                $this->eligibleBookingModel = $booking;
                $this->eligibleOrderModel = null;
            }

            if ($orderNo !== '') {
                $order = Order::query()
                    ->where('order_number', $orderNo)
                    ->whereIn('status', [OrderStatus::Served, OrderStatus::Delivered])
                    ->where(function ($q) use ($email): void {
                        $q->whereHas('guest', fn ($g) => $g->whereRaw('LOWER(email) = ?', [$email]))
                            ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(email) = ?', [$email]));
                    })
                    ->first();

                if (! $order) {
                    $validator->errors()->add('order_number', 'No completed order found for that order number and email.');

                    return;
                }

                if (Review::query()->where('order_id', $order->id)->exists()) {
                    $validator->errors()->add('order_number', 'This order has already been reviewed.');

                    return;
                }

                $this->eligibleBookingModel = null;
                $this->eligibleOrderModel = $order;
            }
        });
    }

    private ?Booking $eligibleBookingModel = null;

    private ?Order $eligibleOrderModel = null;

    public function eligibleBooking(): ?Booking
    {
        return $this->eligibleBookingModel;
    }

    public function eligibleOrder(): ?Order
    {
        return $this->eligibleOrderModel;
    }
}
