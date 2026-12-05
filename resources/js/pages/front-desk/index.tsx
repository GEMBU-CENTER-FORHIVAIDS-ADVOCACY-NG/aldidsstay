import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { show as bookingShow } from '@/routes/admin/bookings';
import {
    create as guestCreate,
    show as guestShow,
} from '@/routes/admin/guests';
import { index as frontDesk } from '@/routes/front-desk';

type Booking = {
    id: number;
    reference: string;
    guestName: string;
    room: string | null;
    status: string;
    statusLabel: string;
    checkIn: string | null;
    checkOut: string | null;
    outstanding: number;
};

type GuestResult = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
};

type Props = {
    metrics: {
        arrivals: number;
        departures: number;
        inHouse: number;
        availableRooms: number;
        pendingPayments: number;
    };
    arrivals: Booking[];
    departures: Booking[];
    inHouse: Booking[];
    search: { q: string; guests: GuestResult[]; bookings: Booking[] };
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function FrontDeskIndex({
    metrics,
    arrivals,
    departures,
    inHouse,
    search,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Front desk" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Front desk"
                        description="Today's arrivals, departures, in-house guests and quick guest lookup."
                    />
                    <Button asChild>
                        <Link href={guestCreate.url(slug)}>New guest</Link>
                    </Button>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <Metric
                        label="Arrivals today"
                        value={String(metrics.arrivals)}
                    />
                    <Metric
                        label="Departures today"
                        value={String(metrics.departures)}
                    />
                    <Metric label="In house" value={String(metrics.inHouse)} />
                    <Metric
                        label="Available rooms"
                        value={String(metrics.availableRooms)}
                    />
                    <Metric
                        label="Pending payments"
                        value={money(metrics.pendingPayments)}
                    />
                </div>

                <Form
                    {...frontDesk.form(slug)}
                    method="get"
                    className="flex flex-wrap items-center gap-2"
                >
                    <Input
                        name="q"
                        defaultValue={search.q}
                        placeholder="Search name, phone, email or reference…"
                        className="max-w-md"
                    />
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                </Form>

                {search.q ? (
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="theme-card p-4">
                            <h2 className="mb-3 font-medium">Guest matches</h2>
                            {search.guests.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No guests found.
                                </p>
                            ) : (
                                search.guests.map((guest) => (
                                    <div
                                        key={guest.id}
                                        className="border-t py-2 text-sm first:border-0"
                                    >
                                        <Link
                                            href={guestShow.url([
                                                slug,
                                                guest.id,
                                            ])}
                                            className="font-medium hover:underline"
                                        >
                                            {guest.name}
                                        </Link>
                                        <p className="text-muted-foreground">
                                            {[guest.phone, guest.email]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                ))
                            )}
                        </div>
                        <div className="theme-card p-4">
                            <h2 className="mb-3 font-medium">
                                Booking matches
                            </h2>
                            {search.bookings.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No bookings found.
                                </p>
                            ) : (
                                search.bookings.map((booking) => (
                                    <div
                                        key={booking.id}
                                        className="border-t py-2 text-sm first:border-0"
                                    >
                                        <Link
                                            href={bookingShow.url([
                                                slug,
                                                booking.id,
                                            ])}
                                            className="font-medium hover:underline"
                                        >
                                            {booking.reference}
                                        </Link>
                                        <p className="text-muted-foreground">
                                            {booking.guestName} ·{' '}
                                            {booking.statusLabel}
                                        </p>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                ) : null}

                <div className="grid gap-4 lg:grid-cols-3">
                    <BookingList
                        title="Arrivals today"
                        bookings={arrivals}
                        slug={slug}
                    />
                    <BookingList
                        title="Departures today"
                        bookings={departures}
                        slug={slug}
                    />
                    <BookingList
                        title="In house"
                        bookings={inHouse}
                        slug={slug}
                    />
                </div>
            </div>
        </>
    );
}

function Metric({ label, value }: { label: string; value: string }) {
    return <StatCard label={label} value={value} />;
}

function BookingList({
    title,
    bookings,
    slug,
}: {
    title: string;
    bookings: Booking[];
    slug: string;
}) {
    return (
        <div className="theme-card p-4">
            <h2 className="mb-3 font-medium">{title}</h2>
            {bookings.length === 0 ? (
                <p className="text-sm text-muted-foreground">None.</p>
            ) : (
                bookings.map((booking) => (
                    <div
                        key={booking.id}
                        className="border-t py-2 text-sm first:border-0"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <Link
                                href={bookingShow.url([slug, booking.id])}
                                className="font-medium hover:underline"
                            >
                                {booking.reference}
                            </Link>
                            <Badge variant="secondary">
                                {booking.statusLabel}
                            </Badge>
                        </div>
                        <p className="text-muted-foreground">
                            {booking.guestName} · Room {booking.room ?? '—'}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {booking.checkIn} → {booking.checkOut} · outstanding{' '}
                            {money(booking.outstanding)}
                        </p>
                    </div>
                ))
            )}
        </div>
    );
}

FrontDeskIndex.layout = { breadcrumbs: [{ title: 'Front desk' }] };
