import { Head, Link, usePage } from '@inertiajs/react';
import { EmptyState } from '@/components/public/empty-state';
import { PageHeader } from '@/components/public/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import PaginationControls from '@/components/pagination-controls';
import PublicLayout from '@/layouts/public/layout';

type OrderData = {
    number: string;
    status: string;
    statusLabel: string;
    typeLabel: string;
    total: number;
    paid: number;
    outstanding: number;
    createdAt: string | null;
};

type Props = {
    orders: {
        data: OrderData[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        from: number | null;
        to: number | null;
        total: number;
    };
    hotelSlug: string;
};

export default function MyOrders({ orders, hotelSlug }: Props) {
    const hotel = usePage().props.hotel!;

    return (
        <PublicLayout title="My orders">
            <Head title="My orders" />
            <div className="mx-auto max-w-4xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow={hotel.name}
                    title="My orders"
                    description="Track your restaurant orders at this hotel."
                />

                {orders.data.length === 0 ? (
                    <div className="mt-12">
                        <EmptyState
                            title="No orders yet"
                            description="When you order from the restaurant, it will appear here."
                        />
                        <div className="mt-6 text-center">
                            <Button asChild>
                                <Link href={`/h/${hotelSlug}/menu`}>
                                    Browse the menu
                                </Link>
                            </Button>
                        </div>
                    </div>
                ) : (
                    <div className="mt-10 space-y-3">
                        {orders.data.map((order) => (
                            <Link
                                key={order.number}
                                href={`/h/${hotelSlug}/my-orders/${order.number}`}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4 transition hover:bg-accent/50"
                            >
                                <span>
                                    <span className="font-semibold">
                                        {order.number}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {order.typeLabel} ·{' '}
                                        {order.createdAt ?? ''}
                                    </span>
                                </span>
                                <span className="flex items-center gap-3">
                                    <Badge variant="secondary">
                                        {order.statusLabel}
                                    </Badge>
                                    <span className="text-sm font-medium">
                                        {order.total.toFixed(2)}{' '}
                                        {hotel.currency}
                                        {order.outstanding > 0.01
                                            ? ` · ${order.outstanding.toFixed(2)} due`
                                            : ' · Paid'}
                                    </span>
                                </span>
                            </Link>
                        ))}

                        <PaginationControls
                            links={orders.links}
                            from={orders.from}
                            to={orders.to}
                            total={orders.total}
                            label="orders"
                        />
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
