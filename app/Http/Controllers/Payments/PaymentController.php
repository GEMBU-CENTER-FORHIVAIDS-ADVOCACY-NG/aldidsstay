<?php

namespace App\Http\Controllers\Payments;

use App\Enums\PaymentProvider;
use App\Enums\TeamPermission;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Team;
use App\Models\WalletTopup;
use App\Services\Payments\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function initializeBooking(Request $request, string $hotel, string $booking): BaseResponse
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

            // Inertia::location hard-navigates Inertia XHR posts to the
            // gateway; plain form posts get a normal redirect away.
            return Inertia::location($checkout->checkoutUrl);
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()])->withInput();
        }
    }

    public function callback(Request $request, string $hotel, string $payment): RedirectResponse
    {
        // Paystack appends reference/trxref (Flutterwave: tx_ref,
        // transaction_id, status) to the signed callback URL on redirect
        // back. Laravel's signature check covers every query parameter, so
        // those gateway parameters must be ignored or every real gateway
        // return is rejected with 403 and the payment never confirms.
        abort_unless($request->hasValidSignatureWhileIgnoring([
            'reference', 'trxref', 'tx_ref', 'transaction_id', 'status',
        ]), 403);

        $hotelModel = currentHotel();
        abort_unless($hotelModel !== null && $hotelModel->slug === $hotel, 404);

        $record = Payment::query()->where('reference', $payment)->firstOrFail();

        try {
            $verified = $this->payments->verify($record);
        } catch (PaymentGatewayException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return redirect()->to($this->destination($hotelModel, $record));
        }

        $payable = $record->payable;
        $isTopup = $payable instanceof WalletTopup;

        $destination = $this->destination($hotelModel, $record);

        Inertia::flash('toast', [
            'type' => $verified ? 'success' : 'error',
            'message' => $verified
                ? ($isTopup
                    ? 'Wallet funded successfully.'
                    : ($payable instanceof Order ? 'Payment confirmed. Your order is updated.' : 'Payment confirmed. Your booking is updated.'))
                : 'We could not confirm that payment. Please try again or contact the hotel.',
        ]);

        return redirect()->to($destination);
    }

    private function destination(Team $hotel, Payment $payment): string
    {
        $payable = $payment->payable;

        if ($payable instanceof WalletTopup) {
            return route('public.wallet.index', $hotel->slug);
        }

        if ($payable instanceof Order) {
            return URL::temporarySignedRoute(
                'public.orders.show',
                now()->addDays(7),
                ['hotel' => $hotel->slug, 'orderNumber' => $payable->order_number],
            );
        }

        return URL::temporarySignedRoute(
            'public.booking.confirmation',
            now()->addDays(7),
            ['hotel' => $hotel->slug, 'booking' => $payable?->reference],
        );
    }

    private function canAccess(Request $request, Booking $booking): bool
    {
        if ($request->hasValidSignature()) {
            return true;
        }

        $user = $request->user();

        return $user !== null && (
            $booking->user_id === $user->id
            || $user->hasHotelPermission(TeamPermission::TakeHotelPayments, currentHotel())
        );
    }
}
