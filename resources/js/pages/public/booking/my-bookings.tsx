import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarDays, Plus } from 'lucide-react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { formatMoney } from '@/components/public/room-card';
import { PageHeader } from '@/components/public/page-header';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import * as bookingRoute from '@/routes/public/booking';
import * as bookingsRoute from '@/routes/public/bookings';
import { rooms as roomsRoute } from '@/routes/public';
import type { BookingData } from '@/types';
import type { Paginator } from '@/types/wallets';

type Props = {
    bookings: Paginator<BookingData>;
};

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'confirmed' || status === 'checked_in') return 'default';
    if (status === 'pending') return 'secondary';
    if (status === 'cancelled' || status === 'no_show') return 'destructive';
    return 'outline';
}

export default function MyBookings({ bookings }: Props) {
    const hotel = usePage().props.hotel!;

    return (
        <PublicLayout title="My bookings">
            <Head title="My bookings" />

            <div className="mx-auto max-w-5xl px-4 py-16 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <PageHeader
                        eyebrow="Your account"
                        title="My bookings"
                        description="All of your stays at this hotel in one place."
                    />
                    <Button asChild>
                        <Link href={bookingRoute.create(hotel.slug)}>
                            <Plus className="h-4 w-4" /> New booking
                        </Link>
                    </Button>
                </div>

                {bookings.data.length ? (
                    <div className="mt-12 space-y-4">
                        {bookings.data.map((booking) => (
                            <article
                                key={booking.id}
                                className="flex flex-col gap-4 rounded-xl border bg-card p-5 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div className="space-y-2">
                                    <div className="flex flex-wrap items-center gap-2">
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
                                        {booking.checkIn} → {booking.checkOut} (
                                        {booking.nights}{' '}
                                        {booking.nights === 1
                                            ? 'night'
                                            : 'nights'}
                                        )
                                    </p>
                                </div>
                                <div className="flex flex-col items-start gap-3 sm:items-end">
                                    <span className="font-semibold">
                                        {formatMoney(
                                            booking.total,
                                            hotel.currency,
                                        )}
                                    </span>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={
                                                bookingsRoute.show([
                                                    hotel.slug,
                                                    booking.reference,
                                                ]).url
                                            }
                                        >
                                            View details
                                        </Link>
                                    </Button>
                                </div>
                            </article>
                        ))}
                        <PaginationControls
                            links={bookings.links}
                            from={bookings.from}
                            to={bookings.to}
                            total={bookings.total}
                            label="bookings"
                        />
                    </div>
                ) : (
                    <div className="mt-12">
                        <EmptyState
                            title="No bookings yet"
                            description="When you book a stay, it will appear here."
                            action={
                                <Button asChild>
                                    <Link href={roomsRoute(hotel.slug)}>
                                        Browse rooms
                                    </Link>
                                </Button>
                            }
                        />
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
