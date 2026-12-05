import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { calendar, index, show } from '@/routes/admin/bookings';

type Booking = {
    id: number;
    reference: string;
    guestName: string;
    checkIn: string | null;
    checkOut: string | null;
    status: string;
    statusLabel: string;
};

type Room = {
    id: number;
    number: string;
    roomType: string | null;
    status: string | null;
    bookings: Booking[];
};

type Props = {
    rooms: Room[];
    dates: string[];
    start: string;
    days: number;
};

function includesDate(booking: Booking, date: string): boolean {
    return Boolean(
        booking.checkIn &&
        booking.checkOut &&
        booking.checkIn <= date &&
        booking.checkOut > date,
    );
}

export default function BookingsCalendar({ rooms, dates, start, days }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Booking calendar" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Heading
                        title="Booking calendar"
                        description="Room occupancy timeline for active reservations."
                    />
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={index.url(slug)}>List view</Link>
                        </Button>
                    </div>
                </div>

                <form className="flex flex-wrap items-end gap-3">
                    <label className="grid gap-1 text-sm">
                        <span className="text-muted-foreground">Start</span>
                        <input
                            type="date"
                            name="start"
                            defaultValue={start}
                            className="rounded-md border bg-background px-3 py-2"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span className="text-muted-foreground">Days</span>
                        <input
                            type="number"
                            name="days"
                            min={7}
                            max={31}
                            defaultValue={days}
                            className="w-24 rounded-md border bg-background px-3 py-2"
                        />
                    </label>
                    <Button type="submit" variant="outline">
                        Update
                    </Button>
                </form>

                <div className="theme-table-wrap overflow-y-auto">
                    <table className="min-w-full border-collapse text-xs">
                        <thead className="bg-muted/50">
                            <tr>
                                <th className="sticky left-0 z-10 border-r bg-muted/50 px-3 py-2 text-left font-medium">
                                    Room
                                </th>
                                {dates.map((date) => (
                                    <th
                                        key={date}
                                        className="min-w-24 border-r px-2 py-2 font-medium text-muted-foreground"
                                    >
                                        {date.slice(5)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rooms.map((room) => (
                                <tr
                                    key={room.id}
                                    className="border-t align-top"
                                >
                                    <td className="sticky left-0 z-10 border-r bg-background px-3 py-2">
                                        <div className="font-medium">
                                            {room.number}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {room.roomType ?? 'Room'}
                                        </div>
                                    </td>
                                    {dates.map((date) => {
                                        const booking = room.bookings.find(
                                            (item) => includesDate(item, date),
                                        );
                                        const starts =
                                            booking?.checkIn === date;
                                        return (
                                            <td
                                                key={date}
                                                className="h-16 border-r px-1 py-1"
                                            >
                                                {booking && starts ? (
                                                    <Link
                                                        href={show.url([
                                                            slug,
                                                            booking.id,
                                                        ])}
                                                        className="block rounded-md border bg-primary/10 p-2 text-[11px] hover:bg-primary/15"
                                                    >
                                                        <div className="font-medium">
                                                            {booking.reference}
                                                        </div>
                                                        <div className="truncate text-muted-foreground">
                                                            {booking.guestName}
                                                        </div>
                                                        <Badge
                                                            variant="secondary"
                                                            className="mt-1"
                                                        >
                                                            {
                                                                booking.statusLabel
                                                            }
                                                        </Badge>
                                                    </Link>
                                                ) : booking ? (
                                                    <div className="h-full rounded-md bg-primary/5" />
                                                ) : null}
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

BookingsCalendar.layout = (props: {
    currentTeam?: { slug: string } | null;
}) => ({
    breadcrumbs: [
        { title: 'Bookings', href: index.url(props.currentTeam?.slug ?? '') },
        {
            title: 'Calendar',
            href: calendar.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
