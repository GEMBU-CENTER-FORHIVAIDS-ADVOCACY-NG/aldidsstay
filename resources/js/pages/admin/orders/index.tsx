import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    index as ordersRoute,
    receipt,
    show as orderShow,
} from '@/routes/admin/orders';
import { index as pos } from '@/routes/admin/pos';
import type { Paginator } from '@/types/wallets';

type Order = {
    id: number;
    number: string;
    status: string;
    statusLabel: string;
    typeLabel: string;
    channelLabel: string;
    table: string | null;
    guestName: string | null;
    waiter: string | null;
    total: number;
    paid: number;
    outstanding: number;
    createdAt: string | null;
};
type Option = { value: string; label: string };
type Props = {
    orders: Paginator<Order>;
    filters: { q: string; status: string; channel: string };
    statuses: Option[];
    channels: Option[];
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function OrdersIndex({
    orders,
    filters,
    statuses,
    channels,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Orders" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Orders"
                        description="Track restaurant and POS orders across channels."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={ordersRoute.url(slug)}>Refresh</Link>
                        </Button>
                        <Button asChild>
                            <Link href={pos.url(slug)}>Open POS</Link>
                        </Button>
                    </div>
                </div>

                <Form
                    {...ordersRoute.form(slug)}
                    className="flex flex-wrap gap-3"
                >
                    <Input
                        name="q"
                        defaultValue={filters.q}
                        placeholder="Order number or guest..."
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
                    <select
                        name="channel"
                        defaultValue={filters.channel}
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                    >
                        <option value="">All channels</option>
                        {channels.map((option) => (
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
                                <th className="px-4 py-3">Order</th>
                                <th className="px-4 py-3">Type</th>
                                <th className="px-4 py-3">Table / guest</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">Total</th>
                                <th className="px-4 py-3 text-right">
                                    Outstanding
                                </th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={7}
                                    >
                                        No orders found.
                                    </td>
                                </tr>
                            ) : (
                                orders.data.map((order) => (
                                    <tr key={order.id} className="border-t">
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {order.number}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {order.channelLabel} ·{' '}
                                                {order.createdAt}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {order.typeLabel}
                                        </td>
                                        <td className="px-4 py-3">
                                            {order.table ??
                                                order.guestName ??
                                                '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant="secondary">
                                                {order.statusLabel}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {money(order.total)}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {money(order.outstanding)}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={orderShow.url([
                                                            slug,
                                                            order.id,
                                                        ])}
                                                    >
                                                        View
                                                    </Link>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="ghost"
                                                >
                                                    <Link
                                                        href={receipt.url([
                                                            slug,
                                                            order.id,
                                                        ])}
                                                    >
                                                        Receipt
                                                    </Link>
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <PaginationControls
                    links={orders.links}
                    from={orders.from}
                    to={orders.to}
                    total={orders.total}
                    label="orders"
                />
            </div>
        </>
    );
}

OrdersIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Orders',
            href: props.currentTeam
                ? ordersRoute.url(props.currentTeam.slug)
                : '/',
        },
    ],
});
