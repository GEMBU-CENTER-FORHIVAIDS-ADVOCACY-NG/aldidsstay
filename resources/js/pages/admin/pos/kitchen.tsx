import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { Printer, Volume2, VolumeX } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';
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
    items: Array<{
        name: string;
        quantity: number;
        notes: string | null;
        station?: string;
    }>;
};

type Props = {
    orders: Record<KitchenOrder['status'], Paginator<KitchenOrder>>;
    station?: string | null;
};

const columns: Array<{
    status: KitchenOrder['status'];
    title: string;
    hint: string;
}> = [
    { status: 'pending', title: 'New tickets', hint: 'Send to preparation' },
    { status: 'preparing', title: 'Preparing', hint: 'Mark ready when plated' },
    { status: 'ready', title: 'Ready', hint: 'Waiting for service' },
];

function beep(): void {
    try {
        const AudioContextClass =
            window.AudioContext ??
            (window as unknown as { webkitAudioContext?: typeof AudioContext })
                .webkitAudioContext;
        if (!AudioContextClass) return;
        const context = new AudioContextClass();
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.frequency.value = 880;
        gain.gain.value = 0.08;
        oscillator.connect(gain).connect(context.destination);
        oscillator.start();
        oscillator.stop(context.currentTime + 0.18);
        window.setTimeout(() => void context.close(), 400);
    } catch {
        // Audio is best-effort; the board still updates visually.
    }
}

export default function Kitchen({ orders, station }: Props) {
    // keepAlive: keep polling at full rate even when this tab is in the
    // background (e.g. POS open in the foreground tab) — the default
    // throttles hidden-tab polls to every 10th tick (~150s).
    usePoll(15000, {}, { keepAlive: true });
    const [soundOn, setSoundOn] = useState(true);
    const previousPendingIds = useRef<Set<number> | null>(null);

    const pendingIds = new Set(
        (orders.pending?.data ?? []).map((order) => order.id),
    );

    useEffect(() => {
        if (
            previousPendingIds.current !== null &&
            soundOn &&
            [...pendingIds].some((id) => !previousPendingIds.current?.has(id))
        ) {
            beep();
        }
        previousPendingIds.current = pendingIds;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [orders.pending?.total, soundOn]);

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
                    <div className="flex items-center gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setSoundOn((value) => !value)}
                            aria-pressed={soundOn}
                        >
                            {soundOn ? (
                                <Volume2 className="size-4" />
                            ) : (
                                <VolumeX className="size-4" />
                            )}
                            {soundOn ? 'Sound on' : 'Sound off'}
                        </Button>
                        <Badge variant="secondary">Auto-refresh · 15s</Badge>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    {[
                        { value: '', label: 'All stations' },
                        { value: 'kitchen', label: 'Kitchen' },
                        { value: 'bar', label: 'Bar' },
                        { value: 'other', label: 'Other' },
                    ].map((option) => (
                        <Button
                            key={option.value || 'all'}
                            size="sm"
                            variant={
                                (station ?? '') === option.value
                                    ? 'default'
                                    : 'outline'
                            }
                            onClick={() =>
                                router.get(
                                    `/${slug}/pos/kitchen`,
                                    option.value
                                        ? { station: option.value }
                                        : {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {option.label}
                        </Button>
                    ))}
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    {columns.map((column) => {
                        const page = orders[column.status];
                        const rows = page.data;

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
                                        {page.total ?? 0} · {column.hint}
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
                                                                {item.name}{' '}
                                                                {item.station &&
                                                                item.station !==
                                                                    'kitchen' ? (
                                                                    <Badge
                                                                        variant="secondary"
                                                                        className="ml-1 capitalize"
                                                                    >
                                                                        {
                                                                            item.station
                                                                        }
                                                                    </Badge>
                                                                ) : null}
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
                                <div className="mt-3">
                                    <PaginationControls
                                        links={page.links}
                                        from={page.from}
                                        to={page.to}
                                        total={page.total}
                                        label="tickets"
                                        ariaLabel={`${column.title} pagination`}
                                    />
                                </div>
                            </section>
                        );
                    })}
                </div>
            </div>
        </>
    );
}
