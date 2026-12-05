import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { show as bookingShow } from '@/routes/admin/bookings';
import { activation, edit, index as guests } from '@/routes/admin/guests';

type Booking = {
    id: number;
    reference: string;
    status: string;
    statusLabel: string;
    checkIn: string | null;
    checkOut: string | null;
    total: number;
    outstanding: number;
    room: string | null;
};
type Order = {
    id: number;
    orderNumber: string;
    status: string;
    total: number;
    createdAt: string | null;
};
type Guest = {
    id: number;
    fullName: string;
    email: string | null;
    phone: string | null;
    idType: string | null;
    idNumber: string | null;
    isActive: boolean;
    address: string | null;
    nationality: string | null;
    notes: string | null;
    idPhotoUrl: string | null;
    createdAt: string | null;
    walletBalance: number | null;
    bookings: Booking[];
    orders: Order[];
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function GuestShow({ guest }: { guest: Guest }) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title={guest.fullName} />
            <div className="space-y-6 p-4">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={guests.url(slug)}>
                        <ArrowLeft className="mr-2 h-4 w-4" />
                        Guests
                    </Link>
                </Button>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={guest.fullName}
                        description={
                            [guest.email, guest.phone]
                                .filter(Boolean)
                                .join(' · ') || 'Guest profile'
                        }
                    />
                    <div className="flex flex-wrap gap-2">
                        <Badge
                            variant={guest.isActive ? 'default' : 'secondary'}
                        >
                            {guest.isActive ? 'Active' : 'Inactive'}
                        </Badge>
                        <Button asChild variant="outline">
                            <Link href={edit.url([slug, guest.id])}>Edit</Link>
                        </Button>
                        <Form {...activation.form([slug, guest.id])}>
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={processing}
                                >
                                    {guest.isActive ? 'Deactivate' : 'Activate'}
                                </Button>
                            )}
                        </Form>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard
                        label="Wallet balance"
                        value={
                            guest.walletBalance === null
                                ? '—'
                                : money(guest.walletBalance)
                        }
                    />
                    <StatCard label="Bookings" value={guest.bookings.length} />
                    <StatCard label="Orders" value={guest.orders.length} />
                    <StatCard
                        label="Guest since"
                        value={
                            <span className="text-base font-medium">
                                {guest.createdAt}
                            </span>
                        }
                    />
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="theme-card space-y-2 p-4 text-sm">
                        <h2 className="mb-3 font-medium">Identity</h2>
                        <p>
                            <span className="text-muted-foreground">ID:</span>{' '}
                            {guest.idType ?? '—'} {guest.idNumber}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Nationality:
                            </span>{' '}
                            {guest.nationality ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Address:
                            </span>{' '}
                            {guest.address ?? '—'}
                        </p>
                        <p className="whitespace-pre-wrap">
                            <span className="text-muted-foreground">
                                Notes:
                            </span>{' '}
                            {guest.notes ?? '—'}
                        </p>
                        {guest.idPhotoUrl ? (
                            <img
                                src={guest.idPhotoUrl}
                                alt="ID"
                                className="mt-3 max-h-48 rounded border object-contain"
                            />
                        ) : null}
                    </div>
                    <div className="theme-card space-y-2 p-4 text-sm">
                        <h2 className="mb-3 font-medium">Booking history</h2>
                        {guest.bookings.length === 0 ? (
                            <p className="text-muted-foreground">
                                No bookings yet.
                            </p>
                        ) : (
                            guest.bookings.map((booking) => (
                                <div key={booking.id} className="border-t pt-2">
                                    <Link
                                        href={bookingShow.url([
                                            slug,
                                            booking.id,
                                        ])}
                                        className="font-medium hover:underline"
                                    >
                                        {booking.reference}
                                    </Link>
                                    <span className="ml-2 text-muted-foreground">
                                        {booking.statusLabel} ·{' '}
                                        {booking.checkIn} → {booking.checkOut}
                                    </span>
                                    <p className="text-xs text-muted-foreground">
                                        {booking.room ?? 'Room'} ·{' '}
                                        {money(booking.total)} · outstanding{' '}
                                        {money(booking.outstanding)}
                                    </p>
                                </div>
                            ))
                        )}
                    </div>
                </div>

                <div className="theme-card p-4">
                    <h2 className="mb-3 font-medium">Order history</h2>
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-3 py-2">Order</th>
                                <th className="px-3 py-2">Status</th>
                                <th className="px-3 py-2 text-right">Total</th>
                                <th className="px-3 py-2">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            {guest.orders.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-3 py-4 text-center text-muted-foreground"
                                        colSpan={4}
                                    >
                                        No orders yet.
                                    </td>
                                </tr>
                            ) : (
                                guest.orders.map((order) => (
                                    <tr key={order.id} className="border-t">
                                        <td className="px-3 py-2">
                                            {order.orderNumber}
                                        </td>
                                        <td className="px-3 py-2">
                                            {order.status}
                                        </td>
                                        <td className="px-3 py-2 text-right">
                                            {money(order.total)}
                                        </td>
                                        <td className="px-3 py-2">
                                            {order.createdAt}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

GuestShow.layout = {
    breadcrumbs: [{ title: 'Guests' }, { title: 'Guest detail' }],
};
