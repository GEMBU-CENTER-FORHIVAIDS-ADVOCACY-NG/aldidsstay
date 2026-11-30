<?php

namespace App\Http\Controllers\Payments;

use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Payments\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function initializeBooking(Request $request, string $hotel, string $booking): RedirectResponse
    {
        $hotelModel = currentHotel();
        abort_unless($hotelModel !== null && $hotelModel->slug === $hotel, 404);

        $reservation = Booking::query()->where('reference', $booking)->firstOrFail();
        abort_unless($this->canAccess($request, $reservation), 403);
        abort_if($reservation->status->isCancelled() || $reservation->status->value === 'checked_out', 422, 'This booking cannot be paid.');

        $validated = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
            'payment_type' => ['required', Rule::in(['deposit', 'full'])],
        ]);

        $provider = PaymentProvider::from($validated['provider']);
        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');

        $amount = $this->payments->bookingAmount($reservation, $validated['payment_type']);
        $minimum = (float) Setting::get('payments.min_amount', config('hotel.min_topup_amount', 1000));

        abort_if($amount < $minimum, 422, 'The payment amount is below the hotel minimum.');

        $user = $request->user();

        try {
            $payment = $this->payments->createBookingPayment(
                booking: $reservation,
                provider: $provider,
                amount: $amount,
                createdBy: $user,
            );

            $callbackUrl = URL::temporarySignedRoute(
                'public.payments.callback',
                now()->addHours(6),
                ['hotel' => $hotelModel->slug, 'payment' => $payment->reference],
            );

            $checkout = $this->payments->initialize($payment, $callbackUrl, [
                'email' => $reservation->guest?->email ?: $user?->email ?: $reservation->user?->email,
                'name' => $reservation->guest?->full_name ?: $user?->name ?: $reservation->user?->name,
            ]);

            return redirect()->away($checkout->checkoutUrl);
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()])->withInput();
        }
    }

    public function callback(Request $request, string $hotel, string $payment): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);

        $hotelModel = currentHotel();
        abort_unless($hotelModel !== null && $hotelModel->slug === $hotel, 404);

        $record = Payment::query()->where('reference', $payment)->firstOrFail();
        $verified = $this->payments->verify($record);

        $booking = $record->payable;
        $confirmation = URL::temporarySignedRoute(
            'public.booking.confirmation',
            now()->addDays(7),
            ['hotel' => $hotelModel->slug, 'booking' => $booking->reference],
        );

        Inertia::flash('toast', [
            'type' => $verified ? 'success' : 'error',
            'message' => $verified
                ? 'Payment confirmed. Your booking is updated.'
                : 'We could not confirm that payment. Please try again or contact the hotel.',
        ]);

        return redirect()->to($confirmation);
    }

    private function canAccess(Request $request, Booking $booking): bool
    {
        if ($request->hasValidSignature()) {
            return true;
        }

        $user = $request->user();

        return $user !== null && (
            $booking->user_id === $user->id
            || $user->hasHotelPermission(TeamPermission::TakePayments, currentHotel())
        );
    }
}
