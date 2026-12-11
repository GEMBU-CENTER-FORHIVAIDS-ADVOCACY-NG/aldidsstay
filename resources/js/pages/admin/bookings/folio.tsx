import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { show as bookingShow } from '@/routes/admin/bookings';

type Charge = {
    id: number;
    description: string;
    amount: number;
    source: string | null;
    createdAt: string | null;
};
type Payment = {
    id: number;
    reference: string;
    providerLabel: string;
    statusLabel: string;
    amount: number;
    paidAt: string | null;
    refunded: number;
};
type Booking = {
    id: number;
    reference: string;
    statusLabel: string;
    guestName: string;
    guestEmail: string | null;
    guestPhone: string | null;
    roomNumber: string | null;
    roomType: string | null;
    checkIn: string | null;
    checkOut: string | null;
    nights: number | null;
    adults: number;
    children: number;
    total: number;
    depositPaid: number;
    outstanding: number;
    charges: Charge[];
    payments: Payment[];
    checkedInAt: string | null;
    checkedOutAt: string | null;
};

type Props = {
    booking: Booking;
    hotel: {
        name: string;
        address: string | null;
        phone: string | null;
        email: string | null;
        currency: string;
    };
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export default function BookingFolio({ booking, hotel }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title={`Folio ${booking.reference}`} />
            <div className="mx-auto max-w-4xl space-y-4 p-6">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={bookingShow.url([slug, booking.id])}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Booking
                        </Link>
                    </Button>
                    <Button onClick={() => window.print()}>
                        <Printer className="mr-2 h-4 w-4" />
                        Print folio
                    </Button>
                </div>

                <div className="rounded-lg border bg-white p-8 text-slate-900 shadow-sm print:border-0 print:shadow-none">
                    <div className="flex items-start justify-between gap-6 border-b pb-6">
                        <div>
                            <h1 className="text-2xl font-semibold">
                                {hotel.name}
                            </h1>
                            <p className="text-sm text-slate-600">
                                {hotel.address}
                            </p>
                            <p className="text-sm text-slate-600">
                                {[hotel.phone, hotel.email]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <div className="text-right">
                            <h2 className="text-xl font-semibold">
                                Guest folio
                            </h2>
                            <p className="font-mono text-sm">
                                {booking.reference}
                            </p>
                            <p className="text-sm text-slate-600">
                                {booking.statusLabel}
                            </p>
                        </div>
                    </div>

                    <div className="grid gap-6 py-6 sm:grid-cols-2">
                        <div className="text-sm">
                            <h3 className="mb-2 font-semibold">Guest</h3>
                            <p>{booking.guestName}</p>
                            <p>{booking.guestEmail}</p>
                            <p>{booking.guestPhone}</p>
                        </div>
                        <div className="text-sm sm:text-right">
                            <h3 className="mb-2 font-semibold">Stay</h3>
                            <p>
                                {booking.roomType} {booking.roomNumber}
                            </p>
                            <p>
                                {booking.checkIn} → {booking.checkOut}
                            </p>
                            <p>
                                {booking.adults} adults, {booking.children}{' '}
                                children
                            </p>
                        </div>
                    </div>

                    <table className="w-full text-sm">
                        <thead className="border-y bg-slate-50 text-left">
                            <tr>
                                <th className="px-3 py-2">Description</th>
                                <th className="px-3 py-2">Date</th>
                                <th className="px-3 py-2 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr className="border-b">
                                <td className="px-3 py-2">
                                    Room charges
                                    {booking.nights !== null ? (
                                        <span className="block text-xs text-slate-500">
                                            {booking.nights}{' '}
                                            {booking.nights === 1
                                                ? 'night'
                                                : 'nights'}
                                        </span>
                                    ) : null}
                                </td>
                                <td className="px-3 py-2">{booking.checkIn}</td>
                                <td className="px-3 py-2 text-right">
                                    {money(booking.total, hotel.currency)}
                                </td>
                            </tr>
                            {booking.charges.map((charge) => (
                                <tr key={charge.id} className="border-b">
                                    <td className="px-3 py-2">
                                        {charge.description}
                                        <span className="block text-xs text-slate-500">
                                            {charge.source ?? 'manual'}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2">
                                        {charge.createdAt}
                                    </td>
                                    <td className="px-3 py-2 text-right">
                                        {money(charge.amount, hotel.currency)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-b">
                                <td
                                    className="px-3 py-2 font-medium"
                                    colSpan={2}
                                >
                                    Total charges
                                </td>
                                <td className="px-3 py-2 text-right font-medium">
                                    {money(
                                        booking.total +
                                            booking.charges.reduce(
                                                (sum, charge) =>
                                                    sum + charge.amount,
                                                0,
                                            ),
                                        hotel.currency,
                                    )}
                                </td>
                            </tr>
                            {booking.payments.map((payment) => (
                                <tr key={payment.id} className="border-b">
                                    <td className="px-3 py-2">
                                        Payment · {payment.reference}
                                        <span className="block text-xs text-slate-500">
                                            {payment.providerLabel} ·{' '}
                                            {payment.statusLabel}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2">
                                        {payment.paidAt}
                                    </td>
                                    <td className="px-3 py-2 text-right">
                                        (
                                        {money(
                                            payment.amount - payment.refunded,
                                            hotel.currency,
                                        )}
                                        )
                                    </td>
                                </tr>
                            ))}
                            <tr>
                                <td
                                    className="px-3 py-3 text-lg font-semibold"
                                    colSpan={2}
                                >
                                    Balance due
                                </td>
                                <td className="px-3 py-3 text-right text-lg font-semibold">
                                    {money(
                                        Math.max(0, booking.outstanding),
                                        hotel.currency,
                                    )}
                                </td>
                            </tr>
                        </tfoot>
                    </table>

                    <p className="mt-8 border-t pt-4 text-center text-xs text-slate-500">
                        Thank you for choosing {hotel.name}.
                    </p>
                </div>
            </div>
        </>
    );
}
