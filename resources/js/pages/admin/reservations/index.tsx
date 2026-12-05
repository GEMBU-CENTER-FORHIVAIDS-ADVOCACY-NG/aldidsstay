import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    destroy,
    index as reservationsRoute,
    status,
    store,
} from '@/routes/admin/reservations';
import { index as restaurantTables } from '@/routes/admin/restaurant-tables';

type Reservation = {
    id: number;
    contactName: string;
    contactPhone: string;
    contactEmail: string | null;
    guestName: string | null;
    table: string | null;
    date: string | null;
    time: string | null;
    partySize: number;
    status: string;
    statusLabel: string;
    specialRequests: string | null;
};
type Option = { value: string; label: string };
type Props = {
    reservations: { data: Reservation[] };
    filters: { status: string; date: string; q: string };
    statuses: Option[];
    tables: Array<{ id: number; label: string }>;
};

export default function ReservationsIndex({
    reservations,
    filters,
    statuses,
    tables,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Reservations" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Reservations"
                        description="Confirm, seat and manage restaurant bookings."
                    />
                    <Button asChild variant="outline">
                        <Link href={restaurantTables.url(slug)}>
                            Manage tables
                        </Link>
                    </Button>
                </div>

                <div className="theme-card p-4">
                    <h2 className="mb-3 font-medium">New reservation</h2>
                    <Form
                        {...store.form(slug)}
                        className="grid gap-3 md:grid-cols-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="table">Table</Label>
                                    <select
                                        id="table"
                                        name="restaurant_table_id"
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                        required
                                    >
                                        {tables.map((table) => (
                                            <option
                                                key={table.id}
                                                value={table.id}
                                            >
                                                {table.label}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.restaurant_table_id && (
                                        <p className="text-sm text-destructive">
                                            {errors.restaurant_table_id}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact_name">Name</Label>
                                    <Input
                                        id="contact_name"
                                        name="contact_name"
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact_phone">Phone</Label>
                                    <Input
                                        id="contact_phone"
                                        name="contact_phone"
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact_email">Email</Label>
                                    <Input
                                        id="contact_email"
                                        name="contact_email"
                                        type="email"
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="reservation_date">
                                        Date
                                    </Label>
                                    <Input
                                        id="reservation_date"
                                        name="reservation_date"
                                        type="date"
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="reservation_time">
                                        Time
                                    </Label>
                                    <Input
                                        id="reservation_time"
                                        name="reservation_time"
                                        type="time"
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="party_size">
                                        Party size
                                    </Label>
                                    <Input
                                        id="party_size"
                                        name="party_size"
                                        type="number"
                                        min="1"
                                        defaultValue="2"
                                        required
                                    />
                                </div>
                                <div className="flex items-end">
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="w-full"
                                    >
                                        Add reservation
                                    </Button>
                                </div>
                                {errors.reservation_time && (
                                    <p className="text-sm text-destructive md:col-span-4">
                                        {errors.reservation_time}
                                    </p>
                                )}
                            </>
                        )}
                    </Form>
                </div>

                <Form
                    {...reservationsRoute.form(slug)}
                    className="flex flex-wrap gap-3"
                >
                    <Input
                        name="q"
                        defaultValue={filters.q}
                        placeholder="Search guest or phone..."
                        className="max-w-xs"
                    />
                    <Input
                        name="date"
                        type="date"
                        defaultValue={filters.date}
                        className="max-w-xs"
                    />
                    <select
                        name="status"
                        defaultValue={filters.status}
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                    >
                        <option value="">All statuses</option>
                        {statuses.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                </Form>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Guest</th>
                                <th className="px-4 py-3">Table</th>
                                <th className="px-4 py-3">When</th>
                                <th className="px-4 py-3">Party</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {reservations.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={6}
                                    >
                                        No reservations found.
                                    </td>
                                </tr>
                            ) : (
                                reservations.data.map((reservation) => (
                                    <tr
                                        key={reservation.id}
                                        className="border-t"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {reservation.contactName}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {reservation.contactPhone}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {reservation.table ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {reservation.date}{' '}
                                            {reservation.time?.slice(0, 5)}
                                        </td>
                                        <td className="px-4 py-3">
                                            {reservation.partySize}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant="secondary">
                                                {reservation.statusLabel}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-2">
                                                <Form
                                                    {...status.form([
                                                        slug,
                                                        reservation.id,
                                                    ])}
                                                    className="flex items-center gap-2"
                                                >
                                                    {({ processing }) => (
                                                        <>
                                                            <select
                                                                name="status"
                                                                defaultValue={
                                                                    reservation.status
                                                                }
                                                                className="rounded-md border bg-background px-2 py-1 text-xs"
                                                            >
                                                                {statuses.map(
                                                                    (
                                                                        option,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                option.value
                                                                            }
                                                                            value={
                                                                                option.value
                                                                            }
                                                                        >
                                                                            {
                                                                                option.label
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    processing
                                                                }
                                                            >
                                                                Set
                                                            </Button>
                                                        </>
                                                    )}
                                                </Form>
                                                <Form
                                                    {...destroy.form([
                                                        slug,
                                                        reservation.id,
                                                    ])}
                                                >
                                                    {({ processing }) => (
                                                        <Button
                                                            size="sm"
                                                            variant="destructive"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Delete
                                                        </Button>
                                                    )}
                                                </Form>
                                            </div>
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

ReservationsIndex.layout = (props: {
    currentTeam?: { slug: string } | null;
}) => ({
    breadcrumbs: [
        {
            title: 'Reservations',
            href: props.currentTeam
                ? reservationsRoute.url(props.currentTeam.slug)
                : '/',
        },
    ],
});
