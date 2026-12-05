import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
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
    occupancyPercent: number;
    revenueToday: number;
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

type Props = {
    pendingInvitations?: DashboardInvitation[];
    metrics?: MetricProps;
    upcomingReservations?: UpcomingReservation[];
};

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
        },
        {
            label: 'Occupancy',
            value: `${metrics?.occupancyPercent ?? 0}%`,
            hint: `${metrics?.roomsOccupied ?? 0}/${metrics?.roomsTotal ?? 0} rooms`,
        },
        { label: 'Revenue today', value: money(metrics?.revenueToday ?? 0) },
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

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    {cards.map((card) => (
                        <StatCard
                            key={card.label}
                            label={card.label}
                            value={card.value}
                            hint={card.hint}
                        />
                    ))}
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
