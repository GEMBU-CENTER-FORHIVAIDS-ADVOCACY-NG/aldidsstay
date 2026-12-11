import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Printer } from 'lucide-react';
import PublicLayout from '@/layouts/public/layout';
import { formatMoney } from '@/components/public/room-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import * as bookingsRoute from '@/routes/public/bookings';
import { review } from '@/routes/public';
import type { BookingData } from '@/types';

type Props = {
    booking: BookingData;
    payments: Array<{
        reference: string;
        gatewayReference: string | null;
        provider: string;
        status: string;
        statusLabel: string;
        amount: number;
        currency: string;
        paidAt: string | null;
    }>;
    payment: {
        url: string;
        csrfToken: string;
        provider: string;
        providerLabel: string;
        type: string;
        amount: number;
        currency: string;
    } | null;
};

export default function BookingShow({ booking, payments, payment }: Props) {
    const hotel = usePage().props.hotel!;
    const flash = usePage().props.flash as { status?: string } | undefined;
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const form = useForm({ reason: '' });
    const modifyForm = useForm({
        check_in: booking.checkIn,
        check_out: booking.checkOut,
    });

    const cancellable = !['cancelled', 'no_show', 'checked_out'].includes(
        booking.status,
    );

    const cancel = () => {
        if (!window.confirm('Are you sure you want to cancel this booking?')) {
            return;
        }

        form.post(bookingsRoute.cancel([hotel.slug, booking.reference]).url, {
            preserveScroll: true,
        });
    };

    return (
        <PublicLayout title={`Booking ${booking.reference}`}>
            <Head title={`Booking ${booking.reference}`} />

            <div className="mx-auto max-w-3xl px-4 py-14 sm:px-6 lg:px-8">
                <Link
                    href={bookingsRoute.index(hotel.slug)}
                    className="mb-6 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="h-4 w-4" /> My bookings
                </Link>

                {flash?.status === 'booking-cancelled' ? (
                    <div className="mb-6 rounded-lg border border-green-500/30 bg-green-500/10 p-4 text-sm text-green-700 dark:text-green-300">
                        Your booking has been cancelled. A confirmation email
                        has been sent.
                    </div>
                ) : null}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold">{booking.reference}</h1>
                    <Badge variant="outline">{booking.statusLabel}</Badge>
                </div>

                <section className="mt-6 rounded-xl border bg-card p-6">
                    <h2 className="font-semibold">Stay details</h2>
                    <dl className="mt-4 grid gap-4 text-sm sm:grid-cols-2">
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
                            <dt className="text-muted-foreground">Guests</dt>
                            <dd className="font-medium">
                                {booking.adults} adults, {booking.children}{' '}
                                children
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Booked on</dt>
                            <dd className="font-medium">{booking.createdAt}</dd>
                        </div>
                    </dl>
                    {booking.notes ? (
                        <div className="mt-4 border-t pt-4">
                            <dt className="text-sm text-muted-foreground">
                                Special requests
                            </dt>
                            <dd className="mt-1 text-sm">{booking.notes}</dd>
                        </div>
                    ) : null}
                </section>

                <section className="mt-6 rounded-xl border bg-card p-6">
                    <h2 className="font-semibold">Payment summary</h2>
                    <dl className="mt-4 space-y-3 text-sm">
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">
                                Room subtotal
                            </dt>
                            <dd>
                                {formatMoney(booking.subtotal, hotel.currency)}
                            </dd>
                        </div>
                        {booking.discount > 0 ? (
                            <div className="flex justify-between text-emerald-600">
                                <dt>
                                    Discount
                                    {booking.promoCode
                                        ? ` (${booking.promoCode})`
                                        : ''}
                                </dt>
                                <dd>
                                    -
                                    {formatMoney(
                                        booking.discount,
                                        hotel.currency,
                                    )}
                                </dd>
                            </div>
                        ) : null}
                        {booking.tax > 0 ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">Tax</dt>
                                <dd>
                                    {formatMoney(booking.tax, hotel.currency)}
                                </dd>
                            </div>
                        ) : null}
                        {booking.serviceCharge > 0 ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Service charge
                                </dt>
                                <dd>
                                    {formatMoney(
                                        booking.serviceCharge,
                                        hotel.currency,
                                    )}
                                </dd>
                            </div>
                        ) : null}
                        <div className="flex justify-between border-t pt-3 text-base font-semibold">
                            <dt>Total</dt>
                            <dd>
                                {formatMoney(booking.total, hotel.currency)}
                            </dd>
                        </div>
                        <div className="flex justify-between text-amber-700 dark:text-amber-300">
                            <dt>Outstanding</dt>
                            <dd>
                                {formatMoney(
                                    booking.outstanding,
                                    hotel.currency,
                                )}
                            </dd>
                        </div>
                    </dl>
                </section>

                {payments.length > 0 ? (
                    <section className="mt-6 rounded-xl border bg-card p-6">
                        <h2 className="font-semibold">Payment history</h2>
                        <ul className="mt-3 divide-y text-sm">
                            {payments.map((item) => (
                                <li
                                    key={item.reference}
                                    className="flex flex-wrap justify-between gap-2 py-2"
                                >
                                    <span>
                                        {item.provider} · {item.statusLabel}
                                        <span className="block text-xs text-muted-foreground">
                                            {item.reference}
                                            {item.gatewayReference
                                                ? ` · ${item.gatewayReference}`
                                                : ''}
                                            {item.paidAt
                                                ? ` · ${item.paidAt}`
                                                : ''}
                                        </span>
                                    </span>
                                    <span className="font-medium">
                                        {formatMoney(
                                            item.amount,
                                            item.currency,
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                ) : null}

                {errors.payment ? (
                    <div
                        role="alert"
                        className="mt-6 rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive"
                    >
                        <p className="font-medium">
                            Online payment could not be started.
                        </p>
                        <p className="mt-1">{errors.payment}</p>
                    </div>
                ) : null}

                {payment && booking.outstanding > 0 ? (
                    <section className="mt-6 rounded-xl border bg-card p-6">
                        <h2 className="font-semibold">
                            Pay{' '}
                            {payment.type === 'deposit'
                                ? 'your deposit'
                                : 'the balance'}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {formatMoney(payment.amount, payment.currency)} via{' '}
                            {payment.providerLabel}. You can also pay at the
                            hotel.
                        </p>
                        <form
                            action={payment.url}
                            method="post"
                            className="mt-3"
                        >
                            <input
                                type="hidden"
                                name="_token"
                                value={payment.csrfToken}
                            />
                            <input
                                type="hidden"
                                name="provider"
                                value={payment.provider}
                            />
                            <input
                                type="hidden"
                                name="payment_type"
                                value={payment.type}
                            />
                            <Button type="submit">Pay now</Button>
                        </form>
                    </section>
                ) : null}

                <div className="mt-6 flex flex-wrap gap-3">
                    <Button variant="outline" asChild>
                        <Link
                            href={bookingsRoute.print([
                                hotel.slug,
                                booking.reference,
                            ])}
                        >
                            <Printer className="h-4 w-4" /> Print confirmation
                        </Link>
                    </Button>
                    {booking.status === 'checked_out' ? (
                        <Button variant="outline" asChild>
                            <Link
                                href={review.url(hotel.slug, {
                                    query: { booking: booking.reference },
                                })}
                            >
                                Leave a review
                            </Link>
                        </Button>
                    ) : null}
                </div>

                {['pending', 'confirmed'].includes(booking.status) ? (
                    <section className="mt-10 rounded-xl border bg-card p-6">
                        <h2 className="font-semibold">Modify your dates</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Moving your stay reprices the room for the new
                            dates. Any increase is added to your balance;
                            shorter stays are adjusted by the hotel at
                            check-out.
                        </p>
                        <form
                            className="mt-4 flex flex-wrap items-end gap-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                modifyForm.post(
                                    `/h/${hotel.slug}/my-bookings/${booking.reference}/modify`,
                                    { preserveScroll: true },
                                );
                            }}
                        >
                            <div>
                                <label
                                    htmlFor="modify-check-in"
                                    className="text-xs text-muted-foreground"
                                >
                                    New check-in
                                </label>
                                <Input
                                    id="modify-check-in"
                                    type="date"
                                    value={modifyForm.data.check_in}
                                    onChange={(event) =>
                                        modifyForm.setData(
                                            'check_in',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 w-44"
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor="modify-check-out"
                                    className="text-xs text-muted-foreground"
                                >
                                    New check-out
                                </label>
                                <Input
                                    id="modify-check-out"
                                    type="date"
                                    min={modifyForm.data.check_in}
                                    value={modifyForm.data.check_out}
                                    onChange={(event) =>
                                        modifyForm.setData(
                                            'check_out',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 w-44"
                                />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={modifyForm.processing}
                            >
                                Update dates
                            </Button>
                            {modifyForm.errors.check_in && (
                                <p className="w-full text-xs text-destructive">
                                    {modifyForm.errors.check_in}
                                </p>
                            )}
                            {modifyForm.errors.check_out && (
                                <p className="w-full text-xs text-destructive">
                                    {modifyForm.errors.check_out}
                                </p>
                            )}
                        </form>
                    </section>
                ) : null}

                {cancellable ? (
                    <section className="mt-10 rounded-xl border border-destructive/30 bg-destructive/5 p-6">
                        <h2 className="font-semibold text-destructive">
                            Cancel this booking
                        </h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            Cancellation may be subject to the rate policy. Add
                            a reason if you wish, then confirm.
                        </p>
                        <Textarea
                            rows={2}
                            placeholder="Reason (optional)"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            className="mt-4"
                        />
                        <Button
                            variant="destructive"
                            className="mt-4"
                            disabled={form.processing}
                            onClick={cancel}
                        >
                            Cancel booking
                        </Button>
                    </section>
                ) : null}

                <p className="mt-10 flex items-center justify-center gap-2 text-xs text-muted-foreground">
                    <Download className="h-3.5 w-3.5" /> Keep this reference for
                    your stay.
                </p>
            </div>
        </PublicLayout>
    );
}
