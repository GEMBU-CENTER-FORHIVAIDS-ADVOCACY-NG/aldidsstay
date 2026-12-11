import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import ReportExportButtons from '@/components/report-export-buttons';
import ReportPrintButton from '@/components/report-print-button';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    index as reports,
    roomsGuests as reportRoomsGuests,
} from '@/routes/admin/reports';

type PaginationLink = {
    active: boolean;
    label: string;
    url: string | null;
};

type Paginator<Row> = {
    current_page: number;
    data: Row[];
    links: PaginationLink[];
    per_page: number;
    total: number;
};

type GuestSalesRow = {
    id: number | null;
    name: string;
    email: string | null;
    bookings: number;
    total: number;
};

type RoomSalesRow = {
    id: number;
    room: string;
    category: string;
    bookings: number;
    total: number;
};

type Props = {
    days: number;
    from: string;
    to: string;
    guestTotals: { bookings: number; total: number };
    roomTotals: { bookings: number; total: number };
    guests: Paginator<GuestSalesRow>;
    rooms: Paginator<RoomSalesRow>;
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

function Pagination({ links }: { links: PaginationLink[] }) {
    if (links.length <= 2) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-2">
            {links.map((link, index) => (
                <Button
                    asChild
                    key={`${link.label}-${index}`}
                    size="sm"
                    variant={link.active ? 'default' : 'outline'}
                    disabled={!link.url}
                >
                    {link.url ? (
                        <Link href={link.url}>{link.label}</Link>
                    ) : (
                        <span>{link.label}</span>
                    )}
                </Button>
            ))}
        </div>
    );
}

export default function ReportRoomsGuests({
    days,
    from,
    to,
    guestTotals,
    roomTotals,
    guests,
    rooms,
}: Props) {
    const slug = useCurrentTeamSlug();
    const breakdownUrl = reportRoomsGuests.url(slug);
    const reportUrl = reports.url(slug, {
        query: { scope: 'hotel', days, from, to },
    });
    const exportUrl = (format: 'csv' | 'xlsx' | 'pdf') =>
        reportRoomsGuests.url(slug, {
            query: { days, from, to, export: format },
        });
    const printUrl = reportRoomsGuests.url(slug, {
        query: { days, from, to, export: 'pdf', print: 1 },
    });

    return (
        <>
            <Head title="Sales by guest & room" />
            <div className="report-print-page space-y-6 p-4 print:p-0">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading
                            title="Sales by guest & room"
                            description="Hotel guest and room revenue for the selected date range."
                        />
                        <p className="hidden text-sm text-muted-foreground print:block">
                            Period: {from} to {to}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <ReportExportButtons url={exportUrl} />
                        <ReportPrintButton url={printUrl} />
                        <Button asChild variant="outline">
                            <Link href={reportUrl}>Back to hotel report</Link>
                        </Button>
                    </div>
                </div>

                <form
                    method="get"
                    action={breakdownUrl}
                    className="flex flex-wrap items-end gap-3 print:hidden"
                >
                    <input type="hidden" name="days" value={days} />
                    <label className="grid gap-1 text-sm">
                        <span className="text-muted-foreground">From</span>
                        <input
                            type="date"
                            name="from"
                            defaultValue={from}
                            required
                            className="rounded-md border bg-background px-3 py-2"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span className="text-muted-foreground">To</span>
                        <input
                            type="date"
                            name="to"
                            defaultValue={to}
                            required
                            className="rounded-md border bg-background px-3 py-2"
                        />
                    </label>
                    <Button type="submit" variant="outline">
                        Apply dates
                    </Button>
                </form>

                <section className="space-y-4">
                    <div>
                        <h2 className="font-medium">Sales by guest</h2>
                        <p className="text-sm text-muted-foreground">
                            Showing {guests.data.length} of {guests.total}{' '}
                            guests
                        </p>
                    </div>
                    <div className="theme-table-wrap overflow-x-auto print:overflow-visible">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Guest
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Email
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Bookings
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Revenue
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {guests.data.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={4}
                                        >
                                            No hotel guest sales in this date
                                            range.
                                        </td>
                                    </tr>
                                ) : (
                                    guests.data.map((guest) => (
                                        <tr
                                            key={guest.id ?? 'walk-in'}
                                            className="border-t align-top"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {guest.name}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {guest.email ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {guest.bookings}
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium">
                                                {money(guest.total)}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                            <tfoot className="border-t bg-muted/50 font-semibold">
                                <tr>
                                    <td className="px-4 py-3" colSpan={2}>
                                        Grand total
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {guestTotals.bookings}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {money(guestTotals.total)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <Pagination links={guests.links} />
                </section>

                <section className="space-y-4">
                    <div>
                        <h2 className="font-medium">Sales by room</h2>
                        <p className="text-sm text-muted-foreground">
                            Showing {rooms.data.length} of {rooms.total} rooms
                        </p>
                    </div>
                    <div className="theme-table-wrap overflow-x-auto print:overflow-visible">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Room
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Category
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Bookings
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Revenue
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rooms.data.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={4}
                                        >
                                            No hotel room sales in this date
                                            range.
                                        </td>
                                    </tr>
                                ) : (
                                    rooms.data.map((room) => (
                                        <tr
                                            key={room.id}
                                            className="border-t align-top"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {room.room}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {room.category}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {room.bookings}
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium">
                                                {money(room.total)}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                            <tfoot className="border-t bg-muted/50 font-semibold">
                                <tr>
                                    <td className="px-4 py-3" colSpan={2}>
                                        Grand total
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {roomTotals.bookings}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {money(roomTotals.total)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <Pagination links={rooms.links} />
                </section>
            </div>
        </>
    );
}

ReportRoomsGuests.layout = (props: {
    currentTeam?: { slug: string } | null;
}) => {
    const slug = props.currentTeam?.slug ?? '';

    return {
        breadcrumbs: [
            {
                title: 'Hotel report',
                href: reports.url(slug, { query: { scope: 'hotel' } }),
            },
            {
                title: 'Sales by guest & room',
                href: reportRoomsGuests.url(slug),
            },
        ],
    };
};
