import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { create, index, show } from '@/routes/admin/bookings';
import type { Paginator } from '@/types/wallets';

type BookingRow = {
    id: number;
    reference: string;
    status: string;
    statusLabel: string;
    sourceLabel: string | null;
    checkIn: string | null;
    checkOut: string | null;
    roomNumber: string | null;
    roomType: string | null;
    guestName: string;
    total: number;
    outstanding: number;
};

type Props = {
    bookings: Paginator<BookingRow>;
    filters: { q: string; status: string; date: string };
    statuses: Array<{ value: string; label: string }>;
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);
}

export default function BookingsIndex({
    bookings: result,
    filters,
    statuses,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Bookings" />
            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Bookings"
                        description="Search, review and manage hotel reservations."
                    />
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={index.url(slug)}>Calendar</Link>
                        </Button>
                        <Button asChild>
                            <Link href={create.url(slug)}>New booking</Link>
                        </Button>
                    </div>
                </div>

                <form className="flex flex-wrap items-end gap-3 rounded-[var(--theme-radius)] border border-border/70 bg-card p-4 shadow-[var(--theme-shadow-soft)]">
                    <input type="hidden" name="view" value="list" />
                    <div className="min-w-[16rem] flex-1">
                        <label className="mb-1 block text-xs font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                            Search
                        </label>
                        <Input
                            name="q"
                            defaultValue={filters.q}
                            placeholder="Search reference, guest, email..."
                            className="max-w-sm"
                        />
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                            Check-in / check-out
                        </label>
                        <Input
                            name="date"
                            type="date"
                            defaultValue={filters.date}
                        />
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                            Status
                        </label>
                        <select
                            name="status"
                            defaultValue={filters.status}
                            className="min-w-40"
                        >
                            <option value="">All statuses</option>
                            {statuses.map((status) => (
                                <option key={status.value} value={status.value}>
                                    {status.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                </form>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="text-left">
                            <tr>
                                <th>Reference</th>
                                <th>Guest</th>
                                <th>Stay</th>
                                <th>Status</th>
                                <th className="text-right">Total</th>
                                <th className="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={6}
                                    >
                                        No bookings found.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((booking) => (
                                    <tr className="border-t" key={booking.id}>
                                        <td className="px-4 py-3">
                                            <p className="font-medium">
                                                {booking.reference}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {booking.sourceLabel ?? '—'}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <p>{booking.guestName}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {booking.roomType ?? 'Room'}{' '}
                                                {booking.roomNumber ?? ''}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {booking.checkIn} →{' '}
                                            {booking.checkOut}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    booking.status ===
                                                        'confirmed' ||
                                                    booking.status ===
                                                        'checked_in'
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {booking.statusLabel}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <p className="font-medium">
                                                {money(booking.total)}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Due {money(booking.outstanding)}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={show.url([
                                                        slug,
                                                        booking.id,
                                                    ])}
                                                >
                                                    View
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <PaginationControls
                    links={result.links}
                    from={result.from}
                    to={result.to}
                    total={result.total}
                    label="bookings"
                />
            </div>
        </>
    );
}

BookingsIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        { title: 'Bookings', href: index.url(props.currentTeam?.slug ?? '') },
    ],
});
