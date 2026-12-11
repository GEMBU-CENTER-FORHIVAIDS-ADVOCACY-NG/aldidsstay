import { Head, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/components/public/room-card';
import type { BookingData } from '@/types';

type Props = {
    booking: BookingData;
};

export default function BookingPrint({ booking }: Props) {
    const hotel = usePage().props.hotel!;

    return (
        <>
            <Head title={`Booking ${booking.reference}`} />
            <div className="mx-auto max-w-2xl bg-white p-10 text-black">
                <div className="no-print mb-6 flex justify-end">
                    <Button variant="outline" onClick={() => window.print()}>
                        Print
                    </Button>
                </div>

                <div className="flex items-start justify-between border-b-2 border-black pb-6">
                    <div>
                        <h1 className="text-2xl font-bold">{hotel.name}</h1>
                        <p className="text-sm">
                            {[
                                hotel.address,
                                hotel.city,
                                hotel.state,
                                hotel.country,
                            ]
                                .filter(Boolean)
                                .join(', ')}
                        </p>
                        <p className="text-sm">{hotel.phone}</p>
                    </div>
                    <div className="text-right">
                        <p className="text-xs tracking-widest uppercase">
                            Booking confirmation
                        </p>
                        <p className="font-mono font-bold">
                            {booking.reference}
                        </p>
                        <p className="text-sm">{booking.statusLabel}</p>
                    </div>
                </div>

                <dl className="mt-8 grid grid-cols-2 gap-6 text-sm">
                    <div>
                        <dt className="text-gray-500">Guest</dt>
                        <dd className="font-semibold">{booking.guestName}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Room</dt>
                        <dd className="font-semibold">
                            {booking.roomType} · {booking.roomNumber}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Check-in</dt>
                        <dd className="font-semibold">{booking.checkIn}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Check-out</dt>
                        <dd className="font-semibold">{booking.checkOut}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Nights</dt>
                        <dd className="font-semibold">{booking.nights}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Guests</dt>
                        <dd className="font-semibold">
                            {booking.adults} adults, {booking.children} children
                        </dd>
                    </div>
                </dl>

                <table className="mt-8 w-full text-sm">
                    <thead>
                        <tr className="border-b border-black text-left">
                            <th className="py-2">Description</th>
                            <th className="py-2 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr className="border-b border-gray-300">
                            <td className="py-2">
                                Room ({booking.nights} nights)
                            </td>
                            <td className="py-2 text-right">
                                {formatMoney(booking.subtotal, hotel.currency)}
                            </td>
                        </tr>
                        {booking.tax > 0 ? (
                            <tr className="border-b border-gray-300">
                                <td className="py-2">Tax</td>
                                <td className="py-2 text-right">
                                    {formatMoney(booking.tax, hotel.currency)}
                                </td>
                            </tr>
                        ) : null}
                        {booking.serviceCharge > 0 ? (
                            <tr className="border-b border-gray-300">
                                <td className="py-2">Service charge</td>
                                <td className="py-2 text-right">
                                    {formatMoney(
                                        booking.serviceCharge,
                                        hotel.currency,
                                    )}
                                </td>
                            </tr>
                        ) : null}
                        <tr className="border-b-2 border-black font-bold">
                            <td className="py-3">Total</td>
                            <td className="py-3 text-right">
                                {formatMoney(booking.total, hotel.currency)}
                            </td>
                        </tr>
                    </tbody>
                </table>

                {booking.notes ? (
                    <p className="mt-8 text-sm">
                        <span className="font-semibold">Special requests:</span>{' '}
                        {booking.notes}
                    </p>
                ) : null}

                <p className="mt-12 border-t border-gray-300 pt-6 text-center text-xs text-gray-500">
                    Thank you for choosing {hotel.name}. Please present this
                    confirmation at check-in.
                </p>
            </div>
        </>
    );
}
