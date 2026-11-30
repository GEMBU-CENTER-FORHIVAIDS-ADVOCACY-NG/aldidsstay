<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Re-checks payments whose browser callback never arrived. Runs platform-wide,
 * setting each payment's own hotel as context before contacting the gateway.
 */
class VerifyStalePayments implements ShouldQueue
{
    use Queueable;

    public function handle(PaymentService $payments): void
    {
        $cutoff = now()->subMinutes((int) config('hotel.payments.stale_verification_minutes', 30));

        Payment::withoutHotelScope()
            ->with('hotel')
            ->where('status', PaymentStatus::Pending)
            ->where('created_at', '<', $cutoff)
            ->chunkById(100, function ($batch) use ($payments): void {
                foreach ($batch as $payment) {
                    if ($payment->hotel === null) {
                        continue;
                    }

                    hotelContext()->set($payment->hotel);

                    try {
                        $payments->verify($payment);
                    } catch (Throwable) {
                        // A gateway outage must not stop other hotels' payments.
                    }
                }
            });

        hotelContext()->clear();
    }
}
