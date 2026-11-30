import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, Download, Mail } from 'lucide-react';
import PublicLayout from '@/layouts/public/layout';
import { formatMoney } from '@/components/public/room-card';
import { Button } from '@/components/ui/button';
import * as bookingsRoute from '@/routes/public/bookings';
import type { BookingData } from '@/types';

type PaymentOption = {
    url: string;
    csrfToken: string;
    amount: number;
    currency: string;
    provider: string;
    providerLabel: string;
    type: 'deposit' | 'full';
};

type Props = {
    booking: BookingData;
    canManage: boolean;
    printUrl: string;
    payment: PaymentOption | null;
};

export default function BookingConfirmation({ booking, canManage, printUrl, payment }: Props) {
    const hotel = usePage().props.hotel!;

    return (
        <PublicLayout title="Booking received">
            <Head title="Booking received" />

            <div className="mx-auto max-w-2xl px-4 py-16 sm:px-6 lg:px-8">
                <div className="text-center">
                    <CheckCircle2 className="mx-auto h-14 w-14 text-green-600" />
                    <h1 className="mt-4 text-3xl font-bold tracking-tight">Booking received</h1>
                    <p className="mt-3 text-muted-foreground">
                        Thank you. We have emailed the details to you. Your booking is pending
                        confirmation by {hotel.name}.
                    </p>
                </div>

                <div className="mt-10 rounded-xl border bg-card p-6">
                    <div className="flex items-center justify-between border-b pb-4">
                        <div>
                            <p className="text-xs text-muted-foreground">Booking reference</p>
                            <p className="text-lg font-bold">{booking.reference}</p>
                        </div>
                        <span className="rounded-full bg-amber-500/10 px-3 py-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                            {booking.statusLabel}
                        </span>
                    </div>
                    <dl className="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted-foreground">Guest</dt>
                            <dd className="font-medium">{booking.guestName}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Room</dt>
                            <dd className="font-medium">
                                {booking.roomType} · {booking.roomNumber}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Check-in</dt>
                            <dd className="font-medium">{booking.checkIn}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Check-out</dt>
                            <dd className="font-medium">{booking.checkOut}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Nights</dt>
                            <dd className="font-medium">{booking.nights}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Total</dt>
                            <dd className="font-medium">
                                {formatMoney(booking.total, hotel.currency)}
                            </dd>
                        </div>
                    </dl>
                </div>

                {payment ? (
                    <div className="mt-8 flex flex-col items-center justify-between gap-4 rounded-xl border bg-muted/30 p-5 sm:flex-row">
                        <div>
                            <p className="font-medium">Pay your {payment.type} online</p>
                            <p className="text-sm text-muted-foreground">
                                Secure checkout by {payment.providerLabel} ·{' '}
                                {formatMoney(payment.amount, payment.currency)}
                            </p>
                        </div>
                        <form action={payment.url} method="post">
                            <input type="hidden" name="_token" value={payment.csrfToken} />
                            <input type="hidden" name="provider" value={payment.provider} />
                            <input type="hidden" name="payment_type" value={payment.type} />
                            <Button type="submit">Pay now</Button>
                        </form>
                    </div>
                ) : null}

                <div className="mt-8 flex flex-wrap justify-center gap-3">
                    {canManage ? (
                        <Button asChild>
                            <Link href={bookingsRoute.show([hotel.slug, booking.reference]).url}>
                                View booking
                            </Link>
                        </Button>
                    ) : null}
                    <Button variant="outline" asChild>
                        <Link href={printUrl}>
                            <Download className="h-4 w-4" /> Print confirmation
                        </Link>
                    </Button>
                </div>

                <p className="mt-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
                    <Mail className="h-4 w-4" /> Keep your reference handy for check-in.
                </p>
            </div>
        </PublicLayout>
    );
}
