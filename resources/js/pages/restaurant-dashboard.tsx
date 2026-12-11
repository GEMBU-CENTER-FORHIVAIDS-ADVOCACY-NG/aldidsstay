import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PendingInvitationsModal from '@/components/pending-invitations-modal';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { restaurantDashboard } from '@/routes';
import { index as ordersIndex, show as orderShow } from '@/routes/admin/orders';
import type { DashboardInvitation } from '@/types';
import { useState } from 'react';

type MetricProps = {
    revenueToday: number;
    ordersToday: number;
    servedToday: number;
    pendingOrders: number;
    activeTables: number;
    averageOrder: number;
};

type RecentOrder = {
    id: number;
    orderNumber: string;
    customerName: string;
    table: string | null;
    typeLabel: string;
    total: number;
    statusLabel: string;
    createdAt: string | null;
};

type TopItem = {
    name: string;
    qty: number;
    total: number;
};

type Props = {
    pendingInvitations?: DashboardInvitation[];
    metrics?: MetricProps;
    recentOrders?: RecentOrder[];
    topItems?: TopItem[];
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function RestaurantDashboard({
    pendingInvitations = [],
    metrics,
    recentOrders = [],
    topItems = [],
}: Props) {
    const [showInvitations, setShowInvitations] = useState(
        pendingInvitations.length > 0,
    );
    const slug = useCurrentTeamSlug();

    const cards = [
        { label: 'Revenue today', value: money(metrics?.revenueToday ?? 0) },
        { label: 'Orders today', value: String(metrics?.ordersToday ?? 0) },
        { label: 'Served today', value: String(metrics?.servedToday ?? 0) },
        { label: 'Open orders', value: String(metrics?.pendingOrders ?? 0) },
        { label: 'Active tables', value: String(metrics?.activeTables ?? 0) },
        {
            label: 'Average order',
            value: money(metrics?.averageOrder ?? 0),
        },
    ];

    return (
        <>
            <Head title="Restaurant dashboard" />
            <PendingInvitationsModal
                invitations={pendingInvitations}
                open={pendingInvitations.length > 0 && showInvitations}
                onOpenChange={setShowInvitations}
            />
            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Restaurant dashboard"
                        description="Today's restaurant operations at a glance."
                    />
                    {slug && (
                        <Button asChild variant="outline">
                            <Link href={ordersIndex.url(slug)}>
                                View orders
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
                    {cards.map((card) => (
                        <StatCard
                            key={card.label}
                            label={card.label}
                            value={card.value}
                        />
                    ))}
                </div>

                <div className="grid gap-4 xl:grid-cols-3">
                    <div className="theme-table-wrap xl:col-span-2">
                        <div className="flex items-center justify-between border-b border-border/70 bg-secondary/40 px-4 py-3">
                            <div>
                                <h2 className="font-semibold">Recent orders</h2>
                                <p className="text-sm text-muted-foreground">
                                    Latest restaurant orders.
                                </p>
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-left">
                                    <tr>
                                        <th>Order</th>
                                        <th>Customer</th>
                                        <th>Table</th>
                                        <th>Type</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th className="text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {recentOrders.length === 0 ? (
                                        <tr>
                                            <td
                                                className="px-4 py-8 text-center text-muted-foreground"
                                                colSpan={7}
                                            >
                                                No orders yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        recentOrders.map((order) => (
                                            <tr
                                                key={order.id}
                                                className="border-t"
                                            >
                                                <td className="px-4 py-3 font-medium">
                                                    {order.orderNumber}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {order.customerName}
                                                </td>
                                                <td className="px-4 py-3 text-muted-foreground">
                                                    {order.table ?? '—'}
                                                </td>
                                                <td className="px-4 py-3 text-muted-foreground">
                                                    {order.typeLabel}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {money(order.total)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge variant="secondary">
                                                        {order.statusLabel}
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
                                                                href={orderShow.url(
                                                                    [
                                                                        slug,
                                                                        order.id,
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

                    <div className="theme-card p-4">
                        <h2 className="font-medium">Top items today</h2>
                        <p className="mb-4 text-sm text-muted-foreground">
                            Best-selling items by quantity.
                        </p>
                        <div className="space-y-3">
                            {topItems.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No sold items today.
                                </p>
                            ) : (
                                topItems.map((item) => (
                                    <div
                                        key={item.name}
                                        className="flex items-center justify-between border-b border-border/60 pb-2 last:border-0 last:pb-0"
                                    >
                                        <div>
                                            <p className="text-sm font-medium">
                                                {item.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.qty} sold
                                            </p>
                                        </div>
                                        <p className="text-sm font-medium">
                                            {money(item.total)}
                                        </p>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

RestaurantDashboard.layout = (props: {
    currentTeam?: { slug: string } | null;
}) => ({
    breadcrumbs: [
        {
            title: 'Restaurant dashboard',
            href: props.currentTeam
                ? restaurantDashboard.url(props.currentTeam.slug)
                : '/',
        },
    ],
});
