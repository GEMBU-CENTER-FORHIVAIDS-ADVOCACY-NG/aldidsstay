import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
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
import type { Paginator } from '@/types/wallets';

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
    isOverdue?: boolean;
    dueLabel?: string | null;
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
        dueCheckouts: number;
        overdueCheckouts: number;
        inHouse: number;
        availableRooms: number;
        pendingPayments: number;
    };
    arrivals: Paginator<Booking>;
    departures: Paginator<Booking>;
    inHouse: Paginator<Booking>;
    search: { q: string; guests: GuestResult[]; bookings: Booking[] };
    handoverNotes: Array<{ note: string; author: string; at: string }>;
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
    handoverNotes,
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

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
                    <Metric
                        label="Arrivals today"
                        value={String(metrics.arrivals)}
                    />
                    <Metric
                        label="Departures today"
                        value={String(metrics.departures)}
                    />
                    <Metric
                        label="Guests due out"
                        value={String(metrics.dueCheckouts)}
                        hint={
                            metrics.overdueCheckouts > 0
                                ? `${metrics.overdueCheckouts} overdue`
                                : 'Leaving today'
                        }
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
                        title="Departures today & overdue"
                        bookings={departures}
                        slug={slug}
                    />
                    <BookingList
                        title="In house"
                        bookings={inHouse}
                        slug={slug}
                    />
                </div>

                <div className="theme-card p-4">
                    <h2 className="mb-3 font-medium">Shift handover notes</h2>
                    {handoverNotes.length === 0 ? (
                        <p className="mb-3 text-sm text-muted-foreground">
                            No handover notes yet.
                        </p>
                    ) : (
                        <ul className="mb-4 space-y-2">
                            {handoverNotes.map((entry, index) => (
                                <li
                                    key={index}
                                    className="border-t pt-2 text-sm first:border-0"
                                >
                                    <p>{entry.note}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {entry.author} · {entry.at}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Form
                        method="post"
                        action={`/${slug}/front-desk/handover`}
                        className="flex flex-wrap items-end gap-2"
                    >
                        {({ processing }) => (
                            <>
                                <div className="min-w-64 flex-1">
                                    <Input
                                        name="note"
                                        placeholder="Note for the next receptionist…"
                                        required
                                        maxLength={1000}
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={processing}
                                >
                                    Add note
                                </Button>
                            </>
                        )}
                    </Form>
                </div>
            </div>
        </>
    );
}

function Metric({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint?: string;
}) {
    return <StatCard label={label} value={value} hint={hint} />;
}

function BookingList({
    title,
    bookings,
    slug,
}: {
    title: string;
    bookings: Paginator<Booking>;
    slug: string;
}) {
    return (
        <div className="theme-card p-4">
            <h2 className="mb-3 font-medium">{title}</h2>
            {bookings.data.length === 0 ? (
                <p className="text-sm text-muted-foreground">None.</p>
            ) : (
                bookings.data.map((booking) => (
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
                            <span className="flex items-center gap-1">
                                {booking.dueLabel ? (
                                    <Badge
                                        variant={
                                            booking.isOverdue
                                                ? 'destructive'
                                                : 'secondary'
                                        }
                                    >
                                        {booking.dueLabel}
                                    </Badge>
                                ) : null}
                                <Badge variant="secondary">
                                    {booking.statusLabel}
                                </Badge>
                            </span>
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
            <PaginationControls
                links={bookings.links}
                from={bookings.from}
                to={bookings.to}
                total={bookings.total}
                label="bookings"
                ariaLabel={`${title} pagination`}
            />
        </div>
    );
}

FrontDeskIndex.layout = { breadcrumbs: [{ title: 'Front desk' }] };
