import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    status as updateStatus,
    ticket as orderTicket,
} from '@/routes/admin/pos/orders';

type KitchenOrder = {
    id: number;
    number: string;
    status: 'pending' | 'preparing' | 'ready';
    statusLabel: string;
    type: string;
    table: string | null;
    waiter: string | null;
    notes: string | null;
    createdAt: string | null;
    items: Array<{ name: string; quantity: number; notes: string | null }>;
};

type Props = { orders: KitchenOrder[] };

const columns: Array<{
    status: KitchenOrder['status'];
    title: string;
    hint: string;
}> = [
    { status: 'pending', title: 'New tickets', hint: 'Send to preparation' },
    { status: 'preparing', title: 'Preparing', hint: 'Mark ready when plated' },
    { status: 'ready', title: 'Ready', hint: 'Waiting for service' },
];

export default function Kitchen({ orders }: Props) {
    usePoll(15000);

    const slug = useCurrentTeamSlug();
    const permissions = (usePage().props.permissions ?? {}) as Record<
        string,
        boolean
    >;
    const canPrepare =
        permissions['order:prepare'] === true ||
        permissions['settings:update'] === true;

    function advance(
        order: KitchenOrder,
        status: 'preparing' | 'ready' | 'served',
    ): void {
        router.post(
            updateStatus.url([slug, order.id]),
            { status },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Kitchen board" />
            <div className="space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Heading
                        title="Kitchen board"
                        description="Live tickets across dine-in, takeaway and room service."
                    />
                    <Badge variant="secondary">Auto-refresh · 15s</Badge>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    {columns.map((column) => {
                        const rows = orders.filter(
                            (order) => order.status === column.status,
                        );

                        return (
                            <section
                                key={column.status}
                                className="rounded-lg border bg-background p-3"
                            >
                                <div className="mb-3 flex items-baseline justify-between">
                                    <h2 className="font-semibold">
                                        {column.title}
                                    </h2>
                                    <span className="text-xs text-muted-foreground">
                                        {rows.length} · {column.hint}
                                    </span>
                                </div>
                                <div className="space-y-3">
                                    {rows.length === 0 ? (
                                        <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                                            No tickets
                                        </p>
                                    ) : (
                                        rows.map((order) => (
                                            <article
                                                key={order.id}
                                                className="theme-card p-3"
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <div>
                                                        <p className="font-medium">
                                                            {order.number}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {order.table ??
                                                                order.type}{' '}
                                                            ·{' '}
                                                            {order.waiter ??
                                                                'Unassigned'}{' '}
                                                            · {order.createdAt}
                                                        </p>
                                                    </div>
                                                    <Badge variant="outline">
                                                        {order.statusLabel}
                                                    </Badge>
                                                </div>
                                                <ul className="mt-3 space-y-1 border-t pt-3 text-sm">
                                                    {order.items.map(
                                                        (item, index) => (
                                                            <li
                                                                key={`${item.name}-${index}`}
                                                            >
                                                                <span className="font-medium">
                                                                    {
                                                                        item.quantity
                                                                    }
                                                                    ×
                                                                </span>{' '}
                                                                {item.name}
                                                                {item.notes && (
                                                                    <span className="block text-xs text-muted-foreground">
                                                                        {
                                                                            item.notes
                                                                        }
                                                                    </span>
                                                                )}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                                {order.notes && (
                                                    <p className="mt-2 rounded bg-muted p-2 text-xs">
                                                        {order.notes}
                                                    </p>
                                                )}
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    {canPrepare &&
                                                        order.status ===
                                                            'pending' && (
                                                            <Button
                                                                size="sm"
                                                                onClick={() =>
                                                                    advance(
                                                                        order,
                                                                        'preparing',
                                                                    )
                                                                }
                                                            >
                                                                Start
                                                            </Button>
                                                        )}
                                                    {canPrepare &&
                                                        order.status ===
                                                            'preparing' && (
                                                            <Button
                                                                size="sm"
                                                                onClick={() =>
                                                                    advance(
                                                                        order,
                                                                        'ready',
                                                                    )
                                                                }
                                                            >
                                                                Ready
                                                            </Button>
                                                        )}
                                                    {order.status ===
                                                        'ready' && (
                                                        <Button
                                                            size="sm"
                                                            variant="secondary"
                                                            onClick={() =>
                                                                advance(
                                                                    order,
                                                                    'served',
                                                                )
                                                            }
                                                        >
                                                            Served
                                                        </Button>
                                                    )}
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={orderTicket.url(
                                                                [
                                                                    slug,
                                                                    order.id,
                                                                ],
                                                            )}
                                                        >
                                                            <Printer className="size-4" />{' '}
                                                            Print
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </article>
                                        ))
                                    )}
                                </div>
                            </section>
                        );
                    })}
                </div>
            </div>
        </>
    );
}
