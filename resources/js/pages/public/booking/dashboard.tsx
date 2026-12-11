import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarDays, CreditCard, Plus, Wallet } from 'lucide-react';
import PublicLayout from '@/layouts/public/layout';
import { formatMoney } from '@/components/public/room-card';
import { PageHeader } from '@/components/public/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import * as bookingsRoute from '@/routes/public/bookings';
import type { BookingData } from '@/types';

type Transaction = {
    id: number;
    reference: string;
    type?: string;
    typeLabel?: string;
    category: string;
    amount: number;
    balanceAfter: number;
    createdAt?: string | null;
};

type Props = {
    stats: {
        totalBookings: number;
        upcomingBookings: number;
        openBookings: number;
    };
    bookings: BookingData[];
    wallet: { balance: number; status?: string } | null;
    transactions: Transaction[];
    links: {
        bookings: string;
        newBooking: string;
        wallet: string;
    };
};

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'confirmed' || status === 'checked_in') return 'default';
    if (status === 'pending') return 'secondary';
    if (status === 'cancelled' || status === 'no_show') return 'destructive';
    return 'outline';
}

export default function GuestDashboard({
    stats,
    bookings,
    wallet,
    transactions,
    links,
}: Props) {
    const hotel = usePage().props.hotel!;

    return (
        <PublicLayout title="My dashboard">
            <Head title="My dashboard" />
            <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <PageHeader
                        eyebrow="Guest account"
                        title="My dashboard"
                        description="Manage your stays, bookings, and wallet in one place."
                    />
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={links.bookings}>My bookings</Link>
                        </Button>
                        <Button asChild>
                            <Link href={links.newBooking}>
                                <Plus className="h-4 w-4" /> New booking
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="mt-10 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Wallet balance
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-center gap-2 text-2xl font-semibold">
                                <Wallet className="h-5 w-5 text-muted-foreground" />
                                {formatMoney(
                                    wallet?.balance ?? 0,
                                    hotel.currency,
                                )}
                            </div>
                            <Link
                                href={links.wallet}
                                className="mt-3 inline-block text-sm text-primary hover:underline"
                            >
                                Open wallet
                            </Link>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Upcoming stays
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-semibold">
                                {stats.upcomingBookings}
                            </div>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Confirmed/pending future check-ins
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Open bookings
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-semibold">
                                {stats.openBookings}
                            </div>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Bookings still in progress
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Total bookings
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-semibold">
                                {stats.totalBookings}
                            </div>
                            <p className="mt-2 text-sm text-muted-foreground">
                                All bookings on this account
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <div className="mt-8 grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle>Recent bookings</CardTitle>
                            <Link
                                href={links.bookings}
                                className="text-sm text-primary hover:underline"
                            >
                                View all
                            </Link>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {bookings.length ? (
                                bookings.map((booking) => (
                                    <div
                                        key={booking.id}
                                        className="flex items-start justify-between gap-4 rounded-lg border p-4"
                                    >
                                        <div className="space-y-1">
                                            <div className="flex items-center gap-2">
                                                <span className="font-mono text-sm font-semibold">
                                                    {booking.reference}
                                                </span>
                                                <Badge
                                                    variant={statusVariant(
                                                        booking.status,
                                                    )}
                                                >
                                                    {booking.statusLabel}
                                                </Badge>
                                            </div>
                                            <p className="text-sm">
                                                {booking.roomType} · Room{' '}
                                                {booking.roomNumber}
                                            </p>
                                            <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                                <CalendarDays className="h-4 w-4" />
                                                {booking.checkIn} →{' '}
                                                {booking.checkOut}
                                            </p>
                                        </div>
                                        <div className="text-right">
                                            <div className="font-medium">
                                                {formatMoney(
                                                    booking.total,
                                                    hotel.currency,
                                                )}
                                            </div>
                                            <Link
                                                href={bookingsRoute.show([
                                                    hotel.slug,
                                                    booking.reference,
                                                ])}
                                                className="mt-2 inline-block text-sm text-primary hover:underline"
                                            >
                                                Details
                                            </Link>
                                        </div>
                                    </div>
                                ))
                            ) : (
                                <div className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    No bookings yet.{' '}
                                    <Link
                                        href={links.newBooking}
                                        className="text-primary hover:underline"
                                    >
                                        Book a room
                                    </Link>
                                    .
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle>Recent wallet activity</CardTitle>
                            <Link
                                href={links.wallet}
                                className="text-sm text-primary hover:underline"
                            >
                                Open wallet
                            </Link>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {transactions.length ? (
                                transactions.map((tx) => (
                                    <div
                                        key={tx.id}
                                        className="flex items-center justify-between gap-4 rounded-lg border p-3"
                                    >
                                        <div>
                                            <div className="flex items-center gap-2 text-sm font-medium">
                                                <CreditCard className="h-4 w-4 text-muted-foreground" />
                                                {tx.category}
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                {tx.reference}{' '}
                                                {tx.createdAt
                                                    ? `· ${tx.createdAt}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="text-right">
                                            <div
                                                className={
                                                    tx.type === 'credit'
                                                        ? 'font-medium text-emerald-600'
                                                        : 'font-medium text-foreground'
                                                }
                                            >
                                                {tx.type === 'credit'
                                                    ? '+'
                                                    : '-'}
                                                {formatMoney(
                                                    Math.abs(tx.amount),
                                                    hotel.currency,
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                Bal{' '}
                                                {formatMoney(
                                                    tx.balanceAfter,
                                                    hotel.currency,
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                ))
                            ) : (
                                <div className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    No wallet activity yet.
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </PublicLayout>
    );
}
