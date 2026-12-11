import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import Heading from '@/components/heading';
import PendingInvitationsModal from '@/components/pending-invitations-modal';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { dashboard } from '@/routes';
import {
    index as bookingsIndex,
    show as bookingShow,
} from '@/routes/admin/bookings';
import type { DashboardInvitation } from '@/types';

type MetricProps = {
    todayCheckIns: number;
    todayCheckOuts: number;
    dueCheckouts?: number;
    overdueCheckouts?: number;
    occupancyPercent: number;
    revenueToday: number;
    revenueThisWeek: number;
    revenueThisMonth: number;
    bookingsThisWeek: number;
    bookingsThisMonth: number;
    pendingBookings: number;
    pendingOrders: number;
    roomsOccupied: number;
    roomsTotal: number;
};

type UpcomingReservation = {
    id: number;
    reference: string;
    guestName: string;
    room: string | null;
    checkIn: string | null;
    statusLabel: string;
};

type DueCheckout = {
    id: number;
    reference: string;
    guestName: string;
    room: string | null;
    roomType: string | null;
    checkOut: string | null;
    isOverdue: boolean;
    outstanding: number;
};

type RevenueTrendPoint = {
    date: string;
    revenue: number;
};

type BookingStatusSummary = {
    status: string;
    label: string;
    count: number;
};

type Props = {
    pendingInvitations?: DashboardInvitation[];
    metrics?: MetricProps;
    upcomingReservations?: UpcomingReservation[];
    dueCheckouts?: DueCheckout[];
    revenueTrend?: RevenueTrendPoint[];
    bookingStatusBreakdown?: BookingStatusSummary[];
};

const CHART_COLORS = [
    '#0f172a',
    '#2563eb',
    '#16a34a',
    '#f59e0b',
    '#dc2626',
    '#7c3aed',
];

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function Dashboard({
    pendingInvitations = [],
    metrics,
    upcomingReservations = [],
    dueCheckouts = [],
    revenueTrend = [],
    bookingStatusBreakdown = [],
}: Props) {
    const [showInvitations, setShowInvitations] = useState(
        pendingInvitations.length > 0,
    );
    const slug = useCurrentTeamSlug();

    const cards = [
        {
            label: "Today's check-ins",
            value: String(metrics?.todayCheckIns ?? 0),
        },
        {
            label: "Today's check-outs",
            value: String(metrics?.todayCheckOuts ?? 0),
            hint:
                (metrics?.overdueCheckouts ?? 0) > 0
                    ? `${metrics?.overdueCheckouts} overdue`
                    : undefined,
        },
        {
            label: 'Guests due to check out',
            value: String(metrics?.dueCheckouts ?? 0),
            hint:
                (metrics?.overdueCheckouts ?? 0) > 0
                    ? `${metrics?.overdueCheckouts} overdue`
                    : 'Leaving today',
        },
        {
            label: 'Occupancy',
            value: `${metrics?.occupancyPercent ?? 0}%`,
            hint: `${metrics?.roomsOccupied ?? 0}/${metrics?.roomsTotal ?? 0} rooms`,
        },
        { label: 'Revenue today', value: money(metrics?.revenueToday ?? 0) },
        {
            label: 'Revenue last 7 days',
            value: money(metrics?.revenueThisWeek ?? 0),
        },
        {
            label: 'Revenue this month',
            value: money(metrics?.revenueThisMonth ?? 0),
        },
        {
            label: 'Bookings last 7 days',
            value: String(metrics?.bookingsThisWeek ?? 0),
        },
        {
            label: 'Bookings this month',
            value: String(metrics?.bookingsThisMonth ?? 0),
        },
        {
            label: 'Pending bookings',
            value: String(metrics?.pendingBookings ?? 0),
        },
        { label: 'Pending orders', value: String(metrics?.pendingOrders ?? 0) },
    ];

    return (
        <>
            <Head title="Dashboard" />
            <PendingInvitationsModal
                invitations={pendingInvitations}
                open={pendingInvitations.length > 0 && showInvitations}
                onOpenChange={setShowInvitations}
            />
            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Dashboard"
                        description="Today's hotel operations at a glance."
                    />
                    {slug && (
                        <Button asChild variant="outline">
                            <Link href={bookingsIndex.url(slug)}>
                                View bookings
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => (
                        <StatCard
                            key={card.label}
                            label={card.label}
                            value={card.value}
                            hint={card.hint}
                        />
                    ))}
                </div>

                <div className="grid gap-6 xl:grid-cols-2">
                    <section className="theme-table-wrap p-4">
                        <div className="mb-4">
                            <h2 className="font-semibold">Revenue trend</h2>
                            <p className="text-sm text-muted-foreground">
                                Paid booking revenue over the last seven days.
                            </p>
                        </div>
                        {revenueTrend.some((point) => point.revenue > 0) ? (
                            <div className="h-72">
                                <ResponsiveContainer width="100%" height="100%">
                                    <BarChart
                                        data={revenueTrend}
                                        margin={{
                                            top: 8,
                                            right: 8,
                                            bottom: 8,
                                            left: 8,
                                        }}
                                    >
                                        <CartesianGrid
                                            strokeDasharray="3 3"
                                            vertical={false}
                                        />
                                        <XAxis
                                            dataKey="date"
                                            fontSize={10}
                                            tickLine={false}
                                            axisLine={false}
                                            tickFormatter={(value: string) =>
                                                new Date(
                                                    `${value}T00:00:00`,
                                                ).toLocaleDateString('en-NG', {
                                                    month: 'short',
                                                    day: 'numeric',
                                                })
                                            }
                                        />
                                        <YAxis
                                            fontSize={10}
                                            tickLine={false}
                                            axisLine={false}
                                        />
                                        <Tooltip
                                            formatter={(value) =>
                                                money(Number(value))
                                            }
                                        />
                                        <Bar
                                            dataKey="revenue"
                                            fill="var(--primary, #0f172a)"
                                            radius={[3, 3, 0, 0]}
                                        />
                                    </BarChart>
                                </ResponsiveContainer>
                            </div>
                        ) : (
                            <p className="flex h-72 items-center justify-center text-sm text-muted-foreground">
                                No paid revenue in the last seven days.
                            </p>
                        )}
                    </section>

                    <section className="theme-table-wrap p-4">
                        <div className="mb-4">
                            <h2 className="font-semibold">
                                Booking status breakdown
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Bookings created over the last seven days.
                            </p>
                        </div>
                        {bookingStatusBreakdown.some(
                            (status) => status.count > 0,
                        ) ? (
                            <div className="h-72">
                                <ResponsiveContainer width="100%" height="100%">
                                    <PieChart>
                                        <Pie
                                            data={bookingStatusBreakdown.filter(
                                                (status) => status.count > 0,
                                            )}
                                            dataKey="count"
                                            nameKey="label"
                                            innerRadius={45}
                                            outerRadius={90}
                                            label={(entry) =>
                                                String(
                                                    (
                                                        entry as {
                                                            label?: string;
                                                        }
                                                    ).label ?? '',
                                                )
                                            }
                                        >
                                            {bookingStatusBreakdown
                                                .filter(
                                                    (status) =>
                                                        status.count > 0,
                                                )
                                                .map((status, index) => (
                                                    <Cell
                                                        key={status.status}
                                                        fill={
                                                            CHART_COLORS[
                                                                index %
                                                                    CHART_COLORS.length
                                                            ]
                                                        }
                                                    />
                                                ))}
                                        </Pie>
                                        <Tooltip
                                            formatter={(value) => Number(value)}
                                        />
                                    </PieChart>
                                </ResponsiveContainer>
                            </div>
                        ) : (
                            <p className="flex h-72 items-center justify-center text-sm text-muted-foreground">
                                No bookings in the last seven days.
                            </p>
                        )}
                    </section>
                </div>

                <div className="theme-table-wrap">
                    <div className="flex items-center justify-between border-b border-border/70 bg-secondary/40 px-4 py-3">
                        <div>
                            <h2 className="font-semibold">
                                Guests due to check out
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Checked-in guests leaving today or overdue.
                            </p>
                        </div>
                        {slug ? (
                            <Button asChild size="sm" variant="outline">
                                <Link href={`/h/${slug}/dashboard`}>
                                    Front desk
                                </Link>
                            </Button>
                        ) : null}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-left">
                                <tr>
                                    <th>Reference</th>
                                    <th>Guest</th>
                                    <th>Room</th>
                                    <th>Check-out</th>
                                    <th>Status</th>
                                    <th className="text-right">Outstanding</th>
                                    <th className="text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {dueCheckouts.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={7}
                                        >
                                            No guests are due to check out.
                                        </td>
                                    </tr>
                                ) : (
                                    dueCheckouts.map((booking) => (
                                        <tr
                                            key={booking.id}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {booking.reference}
                                            </td>
                                            <td className="px-4 py-3">
                                                {booking.guestName}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {booking.room ?? '—'}
                                                {booking.roomType
                                                    ? ` · ${booking.roomType}`
                                                    : ''}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {booking.checkOut ?? '—'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        booking.isOverdue
                                                            ? 'destructive'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {booking.isOverdue
                                                        ? 'Overdue'
                                                        : 'Due today'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {booking.outstanding > 0
                                                    ? money(booking.outstanding)
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {slug ? (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={bookingShow.url(
                                                                [
                                                                    slug,
                                                                    booking.id,
                                                                ],
                                                            )}
                                                        >
                                                            View
                                                        </Link>
                                                    </Button>
                                                ) : null}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="theme-table-wrap">
                    <div className="flex items-center justify-between border-b border-border/70 bg-secondary/40 px-4 py-3">
                        <div>
                            <h2 className="font-semibold">
                                Upcoming reservations
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Pending and confirmed arrivals.
                            </p>
                        </div>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-left">
                                <tr>
                                    <th>Reference</th>
                                    <th>Guest</th>
                                    <th>Room</th>
                                    <th>Check-in</th>
                                    <th>Status</th>
                                    <th className="text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {upcomingReservations.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={6}
                                        >
                                            No upcoming reservations.
                                        </td>
                                    </tr>
                                ) : (
                                    upcomingReservations.map((booking) => (
                                        <tr
                                            key={booking.id}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {booking.reference}
                                            </td>
                                            <td className="px-4 py-3">
                                                {booking.guestName}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {booking.room ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {booking.checkIn ?? '—'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant="secondary">
                                                    {booking.statusLabel}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {slug ? (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={bookingShow.url(
                                                                [
                                                                    slug,
                                                                    booking.id,
                                                                ],
                                                            )}
                                                        >
                                                            View
                                                        </Link>
                                                    </Button>
                                                ) : null}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
    ],
});
