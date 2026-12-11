import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { calendar, create, index, show } from '@/routes/admin/bookings';

type Booking = {
    id: number;
    reference: string;
    guestName: string;
    checkIn: string | null;
    checkOut: string | null;
    calendarDate: string;
    calendarEvent: string;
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

function formatCalendarDate(date: string): string {
    const [year, month, day] = date.split('-').map(Number);
    const weekday = new Date(year, month - 1, day).toLocaleDateString('en-US', {
        weekday: 'long',
    });

    return `${date.slice(5)} (${weekday})`;
}

function bookingSpan(booking: Booking, dates: string[]) {
    if (booking.checkIn && booking.checkOut) {
        const checkInIndex = dates.findIndex(
            (date) => date >= booking.checkIn!,
        );
        const checkOutIndex = dates.findIndex(
            (date) => date >= booking.checkOut!,
        );
        const start = checkInIndex === -1 ? dates.length : checkInIndex;
        const end = checkOutIndex === -1 ? dates.length : checkOutIndex;

        if (start < end) {
            return {
                start,
                end,
                event:
                    dates[start] === booking.checkIn ? 'Check-in' : 'In-house',
            };
        }
    }

    const markerIndex = dates.indexOf(booking.calendarDate);

    return markerIndex === -1
        ? null
        : {
              start: markerIndex,
              end: markerIndex + 1,
              event: booking.calendarEvent,
          };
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
                            <Link href={`${index.url(slug)}?view=list`}>
                                List view
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={create.url(slug)}>New booking</Link>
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
                                        {formatCalendarDate(date)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rooms.map((room) => {
                                const bookings = room.bookings
                                    .map((booking) => ({
                                        booking,
                                        span: bookingSpan(booking, dates),
                                    }))
                                    .filter(
                                        (
                                            item,
                                        ): item is typeof item & {
                                            span: NonNullable<typeof item.span>;
                                        } => item.span !== null,
                                    );

                                if (bookings.length === 0) {
                                    return (
                                        <tr key={room.id} className="border-t">
                                            <td className="sticky left-0 z-10 border-r bg-background px-3 py-2">
                                                <div className="font-medium">
                                                    {room.number}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {room.roomType ?? 'Room'}
                                                </div>
                                            </td>
                                            {dates.map((date) => (
                                                <td
                                                    key={date}
                                                    className="h-16 border-r"
                                                />
                                            ))}
                                        </tr>
                                    );
                                }

                                return bookings.map(
                                    ({ booking, span }, index) => (
                                        <tr
                                            key={`${room.id}-${booking.id}`}
                                            className="border-t"
                                        >
                                            {index === 0 ? (
                                                <td
                                                    rowSpan={bookings.length}
                                                    className="sticky left-0 z-10 border-r bg-background px-3 py-2 align-top"
                                                >
                                                    <div className="font-medium">
                                                        {room.number}
                                                    </div>
                                                    <div className="text-muted-foreground">
                                                        {room.roomType ??
                                                            'Room'}
                                                    </div>
                                                </td>
                                            ) : null}
                                            {span.start > 0 ? (
                                                <td
                                                    colSpan={span.start}
                                                    className="border-r"
                                                />
                                            ) : null}
                                            <td
                                                colSpan={span.end - span.start}
                                                className="border-r p-1"
                                            >
                                                <Link
                                                    href={show.url([
                                                        slug,
                                                        booking.id,
                                                    ])}
                                                    className="block h-full min-h-16 rounded-md border bg-primary/10 p-2 text-[11px] hover:bg-primary/15"
                                                >
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="truncate font-medium">
                                                            {booking.reference}
                                                        </span>
                                                        <span className="shrink-0 text-[10px] text-muted-foreground">
                                                            {span.event}
                                                        </span>
                                                    </div>
                                                    <div className="truncate text-muted-foreground">
                                                        {booking.guestName}
                                                    </div>
                                                    <div className="mt-1 flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                                                        <span className="text-[10px] text-muted-foreground">
                                                            {booking.checkIn?.slice(
                                                                5,
                                                            ) ?? '—'}
                                                            {' – '}
                                                            {booking.checkOut?.slice(
                                                                5,
                                                            ) ?? '—'}
                                                        </span>
                                                        <Badge variant="secondary">
                                                            {
                                                                booking.statusLabel
                                                            }
                                                        </Badge>
                                                    </div>
                                                </Link>
                                            </td>
                                            {span.end < dates.length ? (
                                                <td
                                                    colSpan={
                                                        dates.length - span.end
                                                    }
                                                    className="border-r"
                                                />
                                            ) : null}
                                        </tr>
                                    ),
                                );
                            })}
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
