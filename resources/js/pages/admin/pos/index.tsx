import { Form, Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ChevronRight,
    Clock3,
    CreditCard,
    Minus,
    Plus,
    Search,
    Trash2,
    UtensilsCrossed,
    Wallet,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    index as orders,
    show as orderShow,
    store as storeOrder,
} from '@/routes/admin/orders';
import { index as posIndex, kitchen } from '@/routes/admin/pos';
import {
    payments as storePayment,
    status as updateOrderStatus,
    ticket as orderTicket,
} from '@/routes/admin/pos/orders';
import type { Paginator } from '@/types/wallets';
import {
    cashMovements,
    close,
    report,
    store as openShift,
} from '@/routes/admin/pos/shifts';

type MenuItem = {
    id: number;
    name: string;
    price: number;
    image: string | null;
    isAvailable: boolean;
};
type Category = { id: number; name: string };
type Table = {
    id: number;
    name: string;
    capacity: number;
    isActive: boolean;
    status: 'free' | 'occupied' | 'bill_requested' | 'reserved' | 'inactive';
    statusLabel: string;
    activeOrder: { id: number; number: string; statusLabel: string } | null;
};
type OpenOrder = {
    id: number;
    number: string;
    status: string;
    statusLabel: string;
    table: string | null;
    total: number;
    paid: number;
    outstanding: number;
    items: Array<{
        id: number;
        menuItemId: number;
        name: string;
        quantity: number;
    }>;
};
type Shift = {
    id: number;
    openedAt: string | null;
    cashier: string | null;
    openingFloat: number;
    summary: {
        orders: number;
        sales: number;
        expectedCash: number;
        byMethod: Array<{ method: string; total: number }>;
        movements: Array<{
            id: number;
            type: string;
            amount: number;
            reason: string;
            user: string | null;
        }>;
    };
};
type ClosedShift = {
    id: number;
    cashier: string | null;
    openedAt: string | null;
    closedAt: string | null;
    expectedCash: number;
    countedCash: number;
    variance: number;
};
type CartItem = {
    menu_item_id: number;
    quantity: number;
    notes: string;
    name: string;
    price: number;
};
type Option = { value: string; label: string };
type Props = {
    shift: Shift | null;
    recentShifts: ClosedShift[];
    categories: Category[];
    categoryId: number | null;
    search: string;
    items: Paginator<MenuItem>;
    tables: Table[];
    openOrders: Paginator<OpenOrder>;
    bookings: Array<{ id: number; label: string }>;
    customers: Array<{ id: number; label: string }>;
    wallets: Array<{ id: number; label: string }>;
    paymentMethods: Option[];
    onlineProviders: Option[];
};

const statusClasses: Record<Table['status'], string> = {
    free: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200',
    occupied:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200',
    bill_requested:
        'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200',
    reserved:
        'border-violet-300 bg-violet-50 text-violet-800 dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-200',
    inactive: 'border-muted bg-muted/50 text-muted-foreground',
};

export default function PosIndex({
    shift,
    recentShifts,
    categories,
    categoryId,
    search: initialSearch,
    items,
    tables,
    openOrders,
    bookings,
    customers,
    wallets,
    paymentMethods,
    onlineProviders,
}: Props) {
    const slug = useCurrentTeamSlug();
    const page = usePage();
    const permissions = (page.props.permissions ?? {}) as Record<
        string,
        boolean
    >;
    const can = (permission: string): boolean =>
        permissions[permission] === true;
    const currency =
        (page.props.hotel as { currency?: string } | undefined)?.currency ??
        'NGN';
    const [search, setSearch] = useState(initialSearch);
    const [shiftSheetOpen, setShiftSheetOpen] = useState(false);
    const [recentShiftsOpen, setRecentShiftsOpen] = useState(false);
    type PayRow = {
        method: string;
        amount: string;
        reference: string;
        booking_id: string;
        wallet_id: string;
    };
    const [paymentRows, setPaymentRows] = useState<Record<number, PayRow[]>>(
        {},
    );
    const getRows = (order: OpenOrder): PayRow[] =>
        paymentRows[order.id] ?? [
            {
                method: 'cash',
                amount: String(order.outstanding || ''),
                reference: '',
                booking_id: '',
                wallet_id: '',
            },
        ];
    const setRows = (orderId: number, rows: PayRow[]) =>
        setPaymentRows((c) => ({ ...c, [orderId]: rows }));
    const updateRow = (
        orderId: number,
        index: number,
        patch: Partial<PayRow>,
    ) =>
        setRows(
            orderId,
            getRows({ id: orderId, outstanding: 0 } as OpenOrder).map((r, i) =>
                i === index ? { ...r, ...patch } : r,
            ),
        );
    const addRow = (order: OpenOrder) => {
        const rows = getRows(order);
        const total = rows.reduce((s, r) => s + (Number(r.amount) || 0), 0);
        const remaining = Math.max(0, order.outstanding - total);
        setRows(order.id, [
            ...rows,
            {
                method: 'cash',
                amount: remaining.toFixed(2),
                reference: '',
                booking_id: '',
                wallet_id: '',
            },
        ]);
    };
    const removeRow = (order: OpenOrder, index: number) => {
        const rows = getRows(order);
        if (rows.length === 1) return;
        setRows(
            order.id,
            rows.filter((_, i) => i !== index),
        );
    };
    const form = useForm({
        type: 'dine_in',
        channel: 'pos',
        restaurant_table_id: '',
        customer_id: '',
        booking_id: '',
        notes: '',
        discount: '0',
        tip: '0',
        items: [] as CartItem[],
    });

    const money = (amount: number): string =>
        new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency,
            maximumFractionDigits: 2,
        }).format(amount);

    const cartTotal = form.data.items.reduce(
        (sum, item) => sum + item.price * item.quantity,
        0,
    );
    const discount = Number(form.data.discount || 0);
    const tip = Number(form.data.tip || 0);
    const estimatedTotal = Math.max(
        0,
        cartTotal -
            (Number.isFinite(discount) ? discount : 0) +
            (Number.isFinite(tip) ? tip : 0),
    );
    const [queuedCount, setQueuedCount] = useState(0);
    const searchInputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        const key = `pos-offline-queue:${slug}`;
        let queue: Array<{ url: string; data: Record<string, unknown> }> = [];

        try {
            queue = JSON.parse(window.localStorage.getItem(key) ?? '[]');
        } catch {
            queue = [];
        }

        setQueuedCount(queue.length);

        if (queue.length === 0) {
            return;
        }

        const [first, ...rest] = queue;
        router.post(first.url, first.data as never, {
            preserveScroll: true,
            onSuccess: () => {
                try {
                    window.localStorage.setItem(key, JSON.stringify(rest));
                } catch {
                    // ignore storage failures
                }
                setQueuedCount(rest.length);
            },
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const selectedTable = tables.find(
        (table) => String(table.id) === String(form.data.restaurant_table_id),
    );

    function addItem(item: MenuItem): void {
        if (!item.isAvailable) return;
        const existing = form.data.items.findIndex(
            (line) => line.menu_item_id === item.id,
        );
        if (existing >= 0) {
            const next = [...form.data.items];
            next[existing] = {
                ...next[existing],
                quantity: next[existing].quantity + 1,
            };
            form.setData('items', next);
            return;
        }
        form.setData('items', [
            ...form.data.items,
            {
                menu_item_id: item.id,
                quantity: 1,
                notes: '',
                name: item.name,
                price: item.price,
            },
        ]);
    }

    function changeQuantity(index: number, delta: number): void {
        const next = [...form.data.items];
        next[index] = {
            ...next[index],
            quantity: Math.max(1, next[index].quantity + delta),
        };
        form.setData('items', next);
    }

    function removeItem(index: number): void {
        form.setData(
            'items',
            form.data.items.filter((_, i) => i !== index),
        );
    }

    function selectTable(table: Table): void {
        if (
            !table.isActive ||
            table.status === 'occupied' ||
            table.status === 'bill_requested'
        )
            return;
        form.setData('restaurant_table_id', String(table.id));
        form.setData('type', 'dine_in');
    }

    function submitOrder(event: React.FormEvent): void {
        event.preventDefault();
        const payload = { ...form.data };
        form.post(storeOrder.url(slug), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSearch(initialSearch);
            },
            onError: () => {
                // Offline resilience: queue the order locally and retry on
                // the next POS load.
                try {
                    const key = `pos-offline-queue:${slug}`;
                    const existing = JSON.parse(
                        window.localStorage.getItem(key) ?? '[]',
                    ) as Array<unknown>;
                    const next = [
                        ...existing,
                        { url: storeOrder.url(slug), data: payload },
                    ];
                    window.localStorage.setItem(key, JSON.stringify(next));
                    setQueuedCount(next.length);
                } catch {
                    // ignore storage failures
                }
            },
        });
    }

    function selectCategory(nextCategoryId: number): void {
        setSearch('');
        router.get(
            posIndex.url(slug),
            { category: nextCategoryId },
            { preserveScroll: true, preserveState: true },
        );
    }

    function searchMenu(event: React.FormEvent): void {
        event.preventDefault();
        router.get(
            posIndex.url(slug),
            { search: search || undefined },
            { preserveScroll: true, preserveState: true },
        );
    }

    function changeStatus(order: OpenOrder, status: string): void {
        router.post(
            updateOrderStatus.url([slug, order.id]),
            { status },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Point of sale" />
            <div className="space-y-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Point of sale"
                        description="Take orders, send to kitchen, and settle bills from one screen."
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button asChild variant="outline">
                            <Link href={kitchen.url(slug)}>Kitchen board</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={orders.url(slug)}>All orders</Link>
                        </Button>
                        {shift ? (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setShiftSheetOpen(true)}
                                >
                                    <Clock3 className="mr-2 size-4" />
                                    Current shift
                                </Button>
                                <Button asChild variant="outline">
                                    <Link
                                        href={report.url([slug, shift.id], {
                                            query: { type: 'x' },
                                        })}
                                    >
                                        X report
                                    </Link>
                                </Button>
                                <Badge variant="secondary">
                                    Shift open · {shift.cashier ?? 'Cashier'}
                                </Badge>
                            </>
                        ) : (
                            <Badge variant="destructive">No open shift</Badge>
                        )}
                        {recentShifts.length > 0 && (
                            <Button
                                variant="ghost"
                                onClick={() => setRecentShiftsOpen(true)}
                            >
                                Recent shifts
                            </Button>
                        )}
                    </div>
                </div>

                {!shift && (
                    <div className="grid gap-4 lg:grid-cols-[420px_minmax(0,1fr)]">
                        <div className="rounded-lg border bg-card p-4 md:p-5">
                            <h2 className="font-medium">Open a shift</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Open a cashier shift before taking POS payments.
                            </p>
                            <Form
                                {...openShift.form(slug)}
                                className="mt-4 space-y-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="opening_float">
                                                Opening float
                                            </Label>
                                            <Input
                                                id="opening_float"
                                                name="opening_float"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                defaultValue="0"
                                                required
                                            />
                                            {errors.opening_float && (
                                                <p className="text-sm text-destructive">
                                                    {errors.opening_float}
                                                </p>
                                            )}
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="notes">Notes</Label>
                                            <Input
                                                id="notes"
                                                name="notes"
                                                placeholder="Optional"
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="w-full"
                                        >
                                            Open shift
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                        <div className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                            <p className="font-medium text-foreground">
                                Shift required
                            </p>
                            <p className="mt-1">
                                Open a shift to take orders and payments. Recent
                                shift history is available from the top bar.
                            </p>
                        </div>
                    </div>
                )}

                <div className="grid gap-4 2xl:grid-cols-[minmax(0,1.7fr)_420px]">
                    <div className="space-y-4">
                        <div className="rounded-lg border bg-card p-4">
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="font-medium">Tables</h2>
                                    <p className="text-sm text-muted-foreground">
                                        Select a free table for dine-in orders.
                                    </p>
                                </div>
                                {selectedTable && (
                                    <Badge variant="outline">
                                        Selected: {selectedTable.name}
                                    </Badge>
                                )}
                            </div>
                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                                {tables.map((table) => {
                                    const selected =
                                        String(
                                            form.data.restaurant_table_id,
                                        ) === String(table.id);
                                    const disabled =
                                        !table.isActive ||
                                        table.status === 'occupied' ||
                                        table.status === 'bill_requested';
                                    return (
                                        <button
                                            key={table.id}
                                            type="button"
                                            onClick={() => selectTable(table)}
                                            disabled={disabled}
                                            className={`rounded-lg border p-3 text-left text-sm transition ${statusClasses[table.status]} ${selected ? 'ring-2 ring-primary ring-offset-1' : ''} ${disabled ? 'cursor-not-allowed opacity-80' : 'hover:brightness-95'}`}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-medium">
                                                    {table.name}
                                                </span>
                                                <span className="text-xs">
                                                    {table.capacity}
                                                </span>
                                            </div>
                                            <p className="mt-2 text-xs font-medium">
                                                {table.statusLabel}
                                            </p>
                                            {table.activeOrder && (
                                                <p className="mt-1 truncate text-xs opacity-80">
                                                    {table.activeOrder.number}
                                                </p>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="rounded-lg border bg-card p-4">
                            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                                <div>
                                    <h2 className="font-medium">Menu</h2>
                                    <p className="text-sm text-muted-foreground">
                                        Tap an item to add it to the ticket.
                                    </p>
                                </div>
                                <form
                                    onSubmit={searchMenu}
                                    className="flex w-full gap-2 md:max-w-sm"
                                >
                                    <div className="relative flex-1">
                                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input
                                            ref={searchInputRef}
                                            value={search}
                                            onChange={(event) =>
                                                setSearch(event.target.value)
                                            }
                                            placeholder="Search or scan barcode…"
                                            className="pl-9"
                                        />
                                    </div>
                                    <Button type="submit" variant="outline">
                                        Search
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() =>
                                            searchInputRef.current?.focus()
                                        }
                                    >
                                        Scan
                                    </Button>
                                </form>
                            </div>

                            <div className="mt-3 flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        search.trim() !== ''
                                            ? 'default'
                                            : 'outline'
                                    }
                                    onClick={() =>
                                        search.trim() !== '' &&
                                        router.get(
                                            posIndex.url(slug),
                                            {},
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                            },
                                        )
                                    }
                                    disabled={search.trim() === ''}
                                >
                                    All categories
                                </Button>
                                {categories.map((category) => (
                                    <Button
                                        key={category.id}
                                        type="button"
                                        size="sm"
                                        variant={
                                            search.trim() === '' &&
                                            category.id === categoryId
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            selectCategory(category.id)
                                        }
                                    >
                                        {category.name}
                                    </Button>
                                ))}
                            </div>
                            {search.trim() !== '' && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    Searching across all categories for “
                                    {search.trim()}”.
                                </p>
                            )}

                            <div className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                {items.data.length === 0 ? (
                                    <div className="col-span-full rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                        No menu items match this search.
                                    </div>
                                ) : (
                                    items.data.map((item) => (
                                        <button
                                            key={item.id}
                                            type="button"
                                            onClick={() => addItem(item)}
                                            disabled={!item.isAvailable}
                                            className="flex items-center gap-3 rounded-lg border bg-background p-3 text-left transition hover:border-primary hover:bg-muted/20 disabled:cursor-not-allowed disabled:opacity-55"
                                        >
                                            {item.image ? (
                                                <img
                                                    src={item.image}
                                                    alt=""
                                                    className="size-14 shrink-0 rounded-md object-cover"
                                                />
                                            ) : (
                                                <div className="flex size-14 shrink-0 items-center justify-center rounded-md bg-muted">
                                                    <UtensilsCrossed className="size-5 text-muted-foreground" />
                                                </div>
                                            )}
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate font-medium">
                                                    {item.name}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {money(item.price)}
                                                </p>
                                                {!item.isAvailable && (
                                                    <p className="text-xs text-amber-600">
                                                        Unavailable
                                                    </p>
                                                )}
                                            </div>
                                            <div className="rounded-full border p-1.5">
                                                <Plus className="size-4" />
                                            </div>
                                        </button>
                                    ))
                                )}
                            </div>
                            <div className="mt-4">
                                <PaginationControls
                                    links={items.links}
                                    from={items.from}
                                    to={items.to}
                                    total={items.total}
                                    label="menu items"
                                />
                            </div>
                        </div>
                    </div>

                    <form
                        onSubmit={submitOrder}
                        className="h-fit space-y-4 rounded-lg border bg-card p-4 xl:sticky xl:top-4"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <div>
                                <h2 className="font-medium">Current ticket</h2>
                                <p className="text-sm text-muted-foreground">
                                    {form.data.items.length} item(s)
                                </p>
                            </div>
                            {form.data.items.length > 0 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => form.setData('items', [])}
                                >
                                    Clear
                                </Button>
                            )}
                        </div>

                        <div className="grid gap-3">
                            <div className="grid gap-2">
                                <Label htmlFor="customer_id">
                                    Customer (optional)
                                </Label>
                                <select
                                    id="customer_id"
                                    value={form.data.customer_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'customer_id',
                                            event.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">
                                        Walk-in / no customer
                                    </option>
                                    {customers.map((customer) => (
                                        <option
                                            key={customer.id}
                                            value={customer.id}
                                        >
                                            {customer.label}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.customer_id && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.customer_id}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="type">Order type</Label>
                                <select
                                    id="type"
                                    value={form.data.type}
                                    onChange={(event) =>
                                        form.setData('type', event.target.value)
                                    }
                                    className="h-9 rounded-md border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="dine_in">Dine-in</option>
                                    <option value="takeaway">Takeaway</option>
                                    <option value="room_service">
                                        Room service
                                    </option>
                                </select>
                            </div>

                            {form.data.type === 'room_service' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="booking_id">
                                        Checked-in booking
                                    </Label>
                                    <select
                                        id="booking_id"
                                        value={form.data.booking_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'booking_id',
                                                event.target.value,
                                            )
                                        }
                                        className="h-9 rounded-md border bg-background px-3 py-2 text-sm"
                                        required
                                    >
                                        <option value="">Select booking</option>
                                        {bookings.map((booking) => (
                                            <option
                                                key={booking.id}
                                                value={booking.id}
                                            >
                                                {booking.label}
                                            </option>
                                        ))}
                                    </select>
                                    {form.errors.booking_id && (
                                        <p className="text-sm text-destructive">
                                            {form.errors.booking_id}
                                        </p>
                                    )}
                                </div>
                            )}

                            {form.data.type === 'dine_in' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="table">Table</Label>
                                    <div className="flex items-center gap-2">
                                        <select
                                            id="table"
                                            value={
                                                form.data.restaurant_table_id
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'restaurant_table_id',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-9 flex-1 rounded-md border bg-background px-3 py-2 text-sm"
                                        >
                                            <option value="">No table</option>
                                            {tables
                                                .filter(
                                                    (table) => table.isActive,
                                                )
                                                .map((table) => (
                                                    <option
                                                        key={table.id}
                                                        value={table.id}
                                                    >
                                                        {table.name} ·{' '}
                                                        {table.statusLabel}
                                                    </option>
                                                ))}
                                        </select>
                                        {form.data.restaurant_table_id && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    form.setData(
                                                        'restaurant_table_id',
                                                        '',
                                                    )
                                                }
                                            >
                                                Clear
                                            </Button>
                                        )}
                                    </div>
                                    {form.errors.restaurant_table_id && (
                                        <p className="text-sm text-destructive">
                                            {form.errors.restaurant_table_id}
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>

                        <div className="max-h-[38vh] space-y-3 overflow-auto rounded-md border p-3">
                            {form.data.items.length === 0 ? (
                                <div className="py-8 text-center text-sm text-muted-foreground">
                                    <UtensilsCrossed className="mx-auto mb-2 size-5 opacity-50" />
                                    Tap menu items to start an order.
                                </div>
                            ) : (
                                form.data.items.map((item, index) => (
                                    <div
                                        key={`${item.menu_item_id}-${index}`}
                                        className="space-y-2 border-b pb-3 last:border-b-0 last:pb-0"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="leading-tight font-medium">
                                                    {item.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {money(item.price)} each
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                className="text-xs text-muted-foreground hover:text-foreground"
                                                onClick={() =>
                                                    removeItem(index)
                                                }
                                            >
                                                Remove
                                            </button>
                                        </div>
                                        <div className="flex items-center justify-between gap-2">
                                            <div className="flex items-center gap-1">
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="outline"
                                                    className="size-8"
                                                    onClick={() =>
                                                        changeQuantity(
                                                            index,
                                                            -1,
                                                        )
                                                    }
                                                >
                                                    <Minus className="size-3" />
                                                </Button>
                                                <span className="w-7 text-center text-sm">
                                                    {item.quantity}
                                                </span>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="outline"
                                                    className="size-8"
                                                    onClick={() =>
                                                        changeQuantity(index, 1)
                                                    }
                                                >
                                                    <Plus className="size-3" />
                                                </Button>
                                            </div>
                                            <span className="font-medium">
                                                {money(
                                                    item.price * item.quantity,
                                                )}
                                            </span>
                                        </div>
                                        <Input
                                            value={item.notes}
                                            onChange={(event) => {
                                                const next = [
                                                    ...form.data.items,
                                                ];
                                                next[index] = {
                                                    ...item,
                                                    notes: event.target.value,
                                                };
                                                form.setData('items', next);
                                            }}
                                            placeholder="Item note (optional)"
                                            className="h-8 text-xs"
                                        />
                                    </div>
                                ))
                            )}
                        </div>

                        <div className="grid gap-3">
                            <div className="grid gap-2">
                                <Label htmlFor="discount">Discount</Label>
                                <Input
                                    id="discount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={form.data.discount}
                                    onChange={(event) =>
                                        form.setData(
                                            'discount',
                                            event.target.value,
                                        )
                                    }
                                />
                                {form.errors.discount && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.discount}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="tip">Tip</Label>
                                <Input
                                    id="tip"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={form.data.tip}
                                    onChange={(event) =>
                                        form.setData('tip', event.target.value)
                                    }
                                    placeholder="0.00"
                                />
                                {form.errors.tip && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.tip}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="notes">Order notes</Label>
                                <Input
                                    id="notes"
                                    value={form.data.notes}
                                    onChange={(event) =>
                                        form.setData(
                                            'notes',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Allergies, timing, special requests"
                                />
                            </div>
                        </div>

                        <div className="space-y-1 rounded-md bg-muted/40 p-3 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    Subtotal
                                </span>
                                <span>{money(cartTotal)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    Discount
                                </span>
                                <span>
                                    -
                                    {money(
                                        Number.isFinite(discount)
                                            ? discount
                                            : 0,
                                    )}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    Tip
                                </span>
                                <span>
                                    {money(Number.isFinite(tip) ? tip : 0)}
                                </span>
                            </div>
                            <div className="flex justify-between border-t pt-2 font-semibold">
                                <span>Estimated total</span>
                                <span>{money(estimatedTotal)}</span>
                            </div>
                            {queuedCount > 0 ? (
                                <p className="text-xs text-amber-600">
                                    {queuedCount} queued order
                                    {queuedCount === 1 ? '' : 's'} waiting to
                                    send (offline queue — will retry
                                    automatically).
                                </p>
                            ) : null}
                        </div>

                        {form.errors.items && (
                            <p className="text-sm text-destructive">
                                {String(form.errors.items)}
                            </p>
                        )}
                        <Button
                            type="submit"
                            disabled={
                                form.processing ||
                                form.data.items.length === 0 ||
                                !shift
                            }
                            className="w-full"
                            size="lg"
                        >
                            {shift
                                ? 'Send to kitchen'
                                : 'Open shift to send order'}{' '}
                            <ChevronRight className="size-4" />
                        </Button>
                    </form>
                </div>

                {shift && (
                    <div className="rounded-lg border bg-card p-4">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="font-medium">Open orders</h2>
                                <p className="text-sm text-muted-foreground">
                                    Track active tickets and take payments.
                                </p>
                            </div>
                            <Badge variant="outline">
                                {openOrders.total ?? 0} active
                            </Badge>
                        </div>
                        <div className="grid gap-3 lg:grid-cols-2 2xl:grid-cols-3">
                            {openOrders.data.length === 0 ? (
                                <div className="col-span-full rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    No active orders.
                                </div>
                            ) : (
                                openOrders.data.map((order) => (
                                    <div
                                        key={order.id}
                                        className="rounded-lg border bg-background p-4"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Link
                                                        href={orderShow.url([
                                                            slug,
                                                            order.id,
                                                        ])}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {order.number}
                                                    </Link>
                                                    <Badge variant="secondary">
                                                        {order.statusLabel}
                                                    </Badge>
                                                </div>
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {order.table ?? 'No table'}
                                                </p>
                                                <p className="mt-2 line-clamp-2 text-xs text-muted-foreground">
                                                    {order.items
                                                        .map(
                                                            (item) =>
                                                                `${item.quantity}× ${item.name}`,
                                                        )
                                                        .join(', ') ||
                                                        'No items'}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="text-xs text-muted-foreground">
                                                    Outstanding
                                                </p>
                                                <p className="font-semibold">
                                                    {money(order.outstanding)}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {order.status === 'pending' &&
                                                can('order:prepare') && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            changeStatus(
                                                                order,
                                                                'preparing',
                                                            )
                                                        }
                                                    >
                                                        Start
                                                    </Button>
                                                )}
                                            {order.status === 'preparing' &&
                                                can('order:prepare') && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            changeStatus(
                                                                order,
                                                                'ready',
                                                            )
                                                        }
                                                    >
                                                        Mark ready
                                                    </Button>
                                                )}
                                            {order.status === 'ready' &&
                                                can('order:take') && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            changeStatus(
                                                                order,
                                                                'served',
                                                            )
                                                        }
                                                    >
                                                        Serve
                                                    </Button>
                                                )}
                                            {(order.status === 'pending' ||
                                                order.status === 'preparing') &&
                                                can('order:take') && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            changeStatus(
                                                                order,
                                                                'held',
                                                            )
                                                        }
                                                    >
                                                        Hold
                                                    </Button>
                                                )}
                                            {order.status === 'held' &&
                                                can('order:take') && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            changeStatus(
                                                                order,
                                                                'pending',
                                                            )
                                                        }
                                                    >
                                                        Resume
                                                    </Button>
                                                )}
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                asChild
                                            >
                                                <Link
                                                    href={orderTicket.url([
                                                        slug,
                                                        order.id,
                                                    ])}
                                                >
                                                    Ticket
                                                </Link>
                                            </Button>
                                        </div>

                                        {can('order:take') &&
                                            order.status !== 'held' && (
                                                <div className="mt-2 flex flex-wrap gap-2">
                                                    <Form
                                                        method="post"
                                                        action={`/${slug}/pos/orders/${order.id}/transfer-table`}
                                                        className="flex items-center gap-1"
                                                        options={{
                                                            preserveScroll: true,
                                                        }}
                                                    >
                                                        {({ processing }) => (
                                                            <>
                                                                <select
                                                                    name="restaurant_table_id"
                                                                    required
                                                                    className="h-8 rounded-md border bg-background px-2 text-xs"
                                                                    aria-label="Transfer to table"
                                                                    defaultValue=""
                                                                >
                                                                    <option
                                                                        value=""
                                                                        disabled
                                                                    >
                                                                        Transfer
                                                                        to…
                                                                    </option>
                                                                    {tables
                                                                        .filter(
                                                                            (
                                                                                table,
                                                                            ) =>
                                                                                table.isActive &&
                                                                                table.status ===
                                                                                    'free',
                                                                        )
                                                                        .map(
                                                                            (
                                                                                table,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        table.id
                                                                                    }
                                                                                    value={
                                                                                        table.id
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        table.name
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                </select>
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    Transfer
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                    <Form
                                                        method="post"
                                                        action={`/${slug}/pos/orders/${order.id}/items`}
                                                        className="flex items-center gap-1"
                                                        options={{
                                                            preserveScroll: true,
                                                        }}
                                                    >
                                                        {({ processing }) => (
                                                            <>
                                                                <select
                                                                    name="items[0][menu_item_id]"
                                                                    required
                                                                    className="h-8 max-w-40 rounded-md border bg-background px-2 text-xs"
                                                                    aria-label="Add item"
                                                                >
                                                                    <option
                                                                        value=""
                                                                        disabled
                                                                    >
                                                                        Add
                                                                        item…
                                                                    </option>
                                                                    {items.data
                                                                        .filter(
                                                                            (
                                                                                item,
                                                                            ) =>
                                                                                item.isAvailable,
                                                                        )
                                                                        .map(
                                                                            (
                                                                                item,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        item.id
                                                                                    }
                                                                                    value={
                                                                                        item.id
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        item.name
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                </select>
                                                                <Input
                                                                    name="items[0][quantity]"
                                                                    type="number"
                                                                    min="1"
                                                                    defaultValue="1"
                                                                    className="h-8 w-14"
                                                                    aria-label="Quantity"
                                                                />
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    Add
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                </div>
                                            )}

                                        {can('order:take') &&
                                            order.status !== 'held' &&
                                            order.paid === 0 && (
                                                <details className="mt-2 rounded-md border bg-muted/20 p-3">
                                                    <summary className="cursor-pointer list-none text-sm font-medium">
                                                        Merge · split bill
                                                    </summary>
                                                    <div className="mt-3 space-y-3">
                                                        {openOrders.data.filter(
                                                            (other) =>
                                                                other.id !==
                                                                    order.id &&
                                                                [
                                                                    'pending',
                                                                    'preparing',
                                                                    'held',
                                                                ].includes(
                                                                    other.status,
                                                                ),
                                                        ).length > 0 && (
                                                            <Form
                                                                method="post"
                                                                action={`/${slug}/pos/orders/${order.id}/merge`}
                                                                className="flex flex-wrap items-center gap-1"
                                                                options={{
                                                                    preserveScroll: true,
                                                                }}
                                                            >
                                                                {({
                                                                    processing,
                                                                }) => (
                                                                    <>
                                                                        <select
                                                                            name="source_order_id"
                                                                            required
                                                                            className="h-8 max-w-44 rounded-md border bg-background px-2 text-xs"
                                                                            aria-label="Order to merge into this one"
                                                                        >
                                                                            <option
                                                                                value=""
                                                                                disabled
                                                                            >
                                                                                Merge
                                                                                order…
                                                                            </option>
                                                                            {openOrders.data
                                                                                .filter(
                                                                                    (
                                                                                        other,
                                                                                    ) =>
                                                                                        other.id !==
                                                                                            order.id &&
                                                                                        [
                                                                                            'pending',
                                                                                            'preparing',
                                                                                            'held',
                                                                                        ].includes(
                                                                                            other.status,
                                                                                        ),
                                                                                )
                                                                                .map(
                                                                                    (
                                                                                        other,
                                                                                    ) => (
                                                                                        <option
                                                                                            key={
                                                                                                other.id
                                                                                            }
                                                                                            value={
                                                                                                other.id
                                                                                            }
                                                                                        >
                                                                                            {
                                                                                                other.number
                                                                                            }{' '}
                                                                                            ·{' '}
                                                                                            {money(
                                                                                                other.outstanding,
                                                                                            )}
                                                                                        </option>
                                                                                    ),
                                                                                )}
                                                                        </select>
                                                                        <Button
                                                                            type="submit"
                                                                            size="sm"
                                                                            variant="outline"
                                                                            disabled={
                                                                                processing
                                                                            }
                                                                        >
                                                                            Merge
                                                                            into
                                                                            this
                                                                            order
                                                                        </Button>
                                                                    </>
                                                                )}
                                                            </Form>
                                                        )}
                                                        <Form
                                                            method="post"
                                                            action={`/${slug}/pos/orders/${order.id}/split`}
                                                            className="flex flex-wrap items-center gap-1"
                                                            options={{
                                                                preserveScroll: true,
                                                            }}
                                                        >
                                                            {({
                                                                processing,
                                                            }) => (
                                                                <>
                                                                    <select
                                                                        name="items[0][order_item_id]"
                                                                        required
                                                                        className="h-8 max-w-44 rounded-md border bg-background px-2 text-xs"
                                                                        aria-label="Item to split off"
                                                                    >
                                                                        <option
                                                                            value=""
                                                                            disabled
                                                                        >
                                                                            Split
                                                                            item…
                                                                        </option>
                                                                        {order.items.map(
                                                                            (
                                                                                item,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        item.id
                                                                                    }
                                                                                    value={
                                                                                        item.id
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        item.quantity
                                                                                    }
                                                                                    ×{' '}
                                                                                    {
                                                                                        item.name
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </select>
                                                                    <Input
                                                                        name="items[0][quantity]"
                                                                        type="number"
                                                                        min="1"
                                                                        defaultValue="1"
                                                                        className="h-8 w-14"
                                                                        aria-label="Quantity to split"
                                                                    />
                                                                    <Button
                                                                        type="submit"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        disabled={
                                                                            processing
                                                                        }
                                                                    >
                                                                        Split
                                                                        bill
                                                                    </Button>
                                                                </>
                                                            )}
                                                        </Form>
                                                    </div>
                                                </details>
                                            )}

                                        {can('restaurant-payment:take') &&
                                            order.outstanding > 0 && (
                                                <details className="mt-3 rounded-md border bg-muted/20 p-3">
                                                    <summary className="flex cursor-pointer list-none items-center gap-2 text-sm font-medium">
                                                        <CreditCard className="size-4" />
                                                        Take payment
                                                    </summary>
                                                    <Form
                                                        {...storePayment.form([
                                                            slug,
                                                            order.id,
                                                        ])}
                                                        className="mt-3 space-y-3"
                                                        options={{
                                                            preserveScroll: true,
                                                        }}
                                                        onSuccess={() =>
                                                            setRows(order.id, [
                                                                {
                                                                    method: 'cash',
                                                                    amount: '',
                                                                    reference:
                                                                        '',
                                                                    booking_id:
                                                                        '',
                                                                    wallet_id:
                                                                        '',
                                                                },
                                                            ])
                                                        }
                                                    >
                                                        {({
                                                            errors,
                                                            processing,
                                                        }) => {
                                                            const rows =
                                                                getRows(order);
                                                            const total =
                                                                rows.reduce(
                                                                    (s, r) =>
                                                                        s +
                                                                        (Number(
                                                                            r.amount,
                                                                        ) || 0),
                                                                    0,
                                                                );
                                                            const remaining =
                                                                Math.max(
                                                                    0,
                                                                    order.outstanding -
                                                                        total,
                                                                );
                                                            return (
                                                                <>
                                                                    <div className="overflow-x-auto rounded-md border bg-background">
                                                                        <table className="w-full text-xs">
                                                                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                                                                <tr>
                                                                                    <th className="px-2 py-2 font-medium">
                                                                                        Method
                                                                                    </th>
                                                                                    <th className="px-2 py-2 font-medium">
                                                                                        Amount
                                                                                    </th>
                                                                                    <th className="px-2 py-2 font-medium">
                                                                                        Ref
                                                                                        /
                                                                                        Room
                                                                                        /
                                                                                        Wallet
                                                                                    </th>
                                                                                    <th className="w-10 px-2 py-2" />
                                                                                </tr>
                                                                            </thead>
                                                                            <tbody>
                                                                                {rows.map(
                                                                                    (
                                                                                        row,
                                                                                        index,
                                                                                    ) => (
                                                                                        <tr
                                                                                            key={
                                                                                                index
                                                                                            }
                                                                                            className="border-t align-top"
                                                                                        >
                                                                                            <td className="min-w-[120px] px-2 py-2">
                                                                                                <select
                                                                                                    name={`payments[${index}][method]`}
                                                                                                    value={
                                                                                                        row.method
                                                                                                    }
                                                                                                    onChange={(
                                                                                                        e,
                                                                                                    ) =>
                                                                                                        updateRow(
                                                                                                            order.id,
                                                                                                            index,
                                                                                                            {
                                                                                                                method: e
                                                                                                                    .target
                                                                                                                    .value,
                                                                                                            },
                                                                                                        )
                                                                                                    }
                                                                                                    className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                                                                                >
                                                                                                    {paymentMethods.map(
                                                                                                        (
                                                                                                            method,
                                                                                                        ) => (
                                                                                                            <option
                                                                                                                key={
                                                                                                                    method.value
                                                                                                                }
                                                                                                                value={
                                                                                                                    method.value
                                                                                                                }
                                                                                                            >
                                                                                                                {
                                                                                                                    method.label
                                                                                                                }
                                                                                                            </option>
                                                                                                        ),
                                                                                                    )}
                                                                                                </select>
                                                                                                {(
                                                                                                    errors as Record<
                                                                                                        string,
                                                                                                        string
                                                                                                    >
                                                                                                )[
                                                                                                    `payments.${index}.method`
                                                                                                ] && (
                                                                                                    <p className="mt-1 text-xs text-destructive">
                                                                                                        {
                                                                                                            (
                                                                                                                errors as Record<
                                                                                                                    string,
                                                                                                                    string
                                                                                                                >
                                                                                                            )[
                                                                                                                `payments.${index}.method`
                                                                                                            ]
                                                                                                        }
                                                                                                    </p>
                                                                                                )}
                                                                                            </td>
                                                                                            <td className="min-w-[110px] px-2 py-2">
                                                                                                <Input
                                                                                                    name={`payments[${index}][amount]`}
                                                                                                    type="number"
                                                                                                    min="0.01"
                                                                                                    step="0.01"
                                                                                                    value={
                                                                                                        row.amount
                                                                                                    }
                                                                                                    onChange={(
                                                                                                        e,
                                                                                                    ) =>
                                                                                                        updateRow(
                                                                                                            order.id,
                                                                                                            index,
                                                                                                            {
                                                                                                                amount: e
                                                                                                                    .target
                                                                                                                    .value,
                                                                                                            },
                                                                                                        )
                                                                                                    }
                                                                                                    className="h-9"
                                                                                                    required
                                                                                                />
                                                                                                {(
                                                                                                    errors as Record<
                                                                                                        string,
                                                                                                        string
                                                                                                    >
                                                                                                )[
                                                                                                    `payments.${index}.amount`
                                                                                                ] && (
                                                                                                    <p className="mt-1 text-xs text-destructive">
                                                                                                        {
                                                                                                            (
                                                                                                                errors as Record<
                                                                                                                    string,
                                                                                                                    string
                                                                                                                >
                                                                                                            )[
                                                                                                                `payments.${index}.amount`
                                                                                                            ]
                                                                                                        }
                                                                                                    </p>
                                                                                                )}
                                                                                            </td>
                                                                                            <td className="min-w-[180px] px-2 py-2">
                                                                                                <div className="grid gap-1">
                                                                                                    <Input
                                                                                                        name={`payments[${index}][reference]`}
                                                                                                        value={
                                                                                                            row.reference
                                                                                                        }
                                                                                                        onChange={(
                                                                                                            e,
                                                                                                        ) =>
                                                                                                            updateRow(
                                                                                                                order.id,
                                                                                                                index,
                                                                                                                {
                                                                                                                    reference:
                                                                                                                        e
                                                                                                                            .target
                                                                                                                            .value,
                                                                                                                },
                                                                                                            )
                                                                                                        }
                                                                                                        placeholder="Reference (optional)"
                                                                                                        className="h-8 text-xs"
                                                                                                    />
                                                                                                    {row.method ===
                                                                                                    'room' ? (
                                                                                                        <select
                                                                                                            name={`payments[${index}][booking_id]`}
                                                                                                            value={
                                                                                                                row.booking_id
                                                                                                            }
                                                                                                            onChange={(
                                                                                                                e,
                                                                                                            ) =>
                                                                                                                updateRow(
                                                                                                                    order.id,
                                                                                                                    index,
                                                                                                                    {
                                                                                                                        booking_id:
                                                                                                                            e
                                                                                                                                .target
                                                                                                                                .value,
                                                                                                                    },
                                                                                                                )
                                                                                                            }
                                                                                                            className="h-8 rounded-md border bg-background px-2 text-xs"
                                                                                                            required
                                                                                                        >
                                                                                                            <option value="">
                                                                                                                Select
                                                                                                                room
                                                                                                                booking
                                                                                                            </option>
                                                                                                            {bookings.map(
                                                                                                                (
                                                                                                                    booking,
                                                                                                                ) => (
                                                                                                                    <option
                                                                                                                        key={
                                                                                                                            booking.id
                                                                                                                        }
                                                                                                                        value={
                                                                                                                            booking.id
                                                                                                                        }
                                                                                                                    >
                                                                                                                        {
                                                                                                                            booking.label
                                                                                                                        }
                                                                                                                    </option>
                                                                                                                ),
                                                                                                            )}
                                                                                                        </select>
                                                                                                    ) : row.method ===
                                                                                                      'wallet' ? (
                                                                                                        <select
                                                                                                            name={`payments[${index}][wallet_id]`}
                                                                                                            value={
                                                                                                                row.wallet_id
                                                                                                            }
                                                                                                            onChange={(
                                                                                                                e,
                                                                                                            ) =>
                                                                                                                updateRow(
                                                                                                                    order.id,
                                                                                                                    index,
                                                                                                                    {
                                                                                                                        wallet_id:
                                                                                                                            e
                                                                                                                                .target
                                                                                                                                .value,
                                                                                                                    },
                                                                                                                )
                                                                                                            }
                                                                                                            className="h-8 rounded-md border bg-background px-2 text-xs"
                                                                                                        >
                                                                                                            <option value="">
                                                                                                                Auto
                                                                                                                wallet
                                                                                                            </option>
                                                                                                            {wallets.map(
                                                                                                                (
                                                                                                                    wallet,
                                                                                                                ) => (
                                                                                                                    <option
                                                                                                                        key={
                                                                                                                            wallet.id
                                                                                                                        }
                                                                                                                        value={
                                                                                                                            wallet.id
                                                                                                                        }
                                                                                                                    >
                                                                                                                        {
                                                                                                                            wallet.label
                                                                                                                        }
                                                                                                                    </option>
                                                                                                                ),
                                                                                                            )}
                                                                                                        </select>
                                                                                                    ) : (
                                                                                                        <span className="px-1 text-[11px] text-muted-foreground">
                                                                                                            No
                                                                                                            extra
                                                                                                            details
                                                                                                            needed
                                                                                                        </span>
                                                                                                    )}
                                                                                                </div>
                                                                                            </td>
                                                                                            <td className="px-2 py-2 text-right">
                                                                                                <Button
                                                                                                    type="button"
                                                                                                    variant="ghost"
                                                                                                    size="icon"
                                                                                                    className="size-8"
                                                                                                    onClick={() =>
                                                                                                        removeRow(
                                                                                                            order,
                                                                                                            index,
                                                                                                        )
                                                                                                    }
                                                                                                    disabled={
                                                                                                        rows.length ===
                                                                                                        1
                                                                                                    }
                                                                                                    aria-label="Remove row"
                                                                                                >
                                                                                                    <Trash2 className="size-4" />
                                                                                                </Button>
                                                                                            </td>
                                                                                        </tr>
                                                                                    ),
                                                                                )}
                                                                            </tbody>
                                                                        </table>
                                                                    </div>

                                                                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                                        <Button
                                                                            type="button"
                                                                            variant="outline"
                                                                            size="sm"
                                                                            onClick={() =>
                                                                                addRow(
                                                                                    order,
                                                                                )
                                                                            }
                                                                        >
                                                                            <Plus className="mr-1 size-3.5" />
                                                                            Add
                                                                            payment
                                                                            method
                                                                        </Button>
                                                                        <div className="text-muted-foreground">
                                                                            Due:{' '}
                                                                            <span className="font-medium text-foreground">
                                                                                {money(
                                                                                    order.outstanding,
                                                                                )}
                                                                            </span>
                                                                            <span className="mx-2">
                                                                                ·
                                                                            </span>
                                                                            Total:{' '}
                                                                            <span className="font-medium text-foreground">
                                                                                {money(
                                                                                    total,
                                                                                )}
                                                                            </span>
                                                                            <span className="mx-2">
                                                                                ·
                                                                            </span>
                                                                            Remaining:{' '}
                                                                            <span
                                                                                className={
                                                                                    remaining >
                                                                                    0.01
                                                                                        ? 'font-medium text-foreground'
                                                                                        : 'font-medium text-emerald-600'
                                                                                }
                                                                            >
                                                                                {money(
                                                                                    remaining,
                                                                                )}
                                                                            </span>
                                                                        </div>
                                                                    </div>

                                                                    {total -
                                                                        order.outstanding >
                                                                        0.01 &&
                                                                        rows.every(
                                                                            (
                                                                                r,
                                                                            ) =>
                                                                                r.method ===
                                                                                'cash',
                                                                        ) && (
                                                                            <p className="rounded-md bg-emerald-50 px-2 py-1 text-xs text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">
                                                                                Cash
                                                                                change:{' '}
                                                                                {money(
                                                                                    total -
                                                                                        order.outstanding,
                                                                                )}
                                                                            </p>
                                                                        )}
                                                                    {(
                                                                        errors as Record<
                                                                            string,
                                                                            string
                                                                        >
                                                                    )
                                                                        .amount && (
                                                                        <p className="text-xs text-destructive">
                                                                            {
                                                                                (
                                                                                    errors as Record<
                                                                                        string,
                                                                                        string
                                                                                    >
                                                                                )
                                                                                    .amount
                                                                            }
                                                                        </p>
                                                                    )}
                                                                    <Button
                                                                        type="submit"
                                                                        size="sm"
                                                                        disabled={
                                                                            processing
                                                                        }
                                                                        className="w-full sm:w-auto"
                                                                    >
                                                                        <Wallet className="mr-2 size-4" />
                                                                        Record
                                                                        payment
                                                                        {rows.length >
                                                                        1
                                                                            ? 's'
                                                                            : ''}
                                                                    </Button>
                                                                </>
                                                            );
                                                        }}
                                                    </Form>
                                                    {onlineProviders.length >
                                                    0 ? (
                                                        <Form
                                                            method="post"
                                                            action={`/${slug}/pos/orders/${order.id}/payment-link`}
                                                            className="mt-2 flex flex-wrap items-center gap-1"
                                                        >
                                                            {({
                                                                processing,
                                                            }) => (
                                                                <>
                                                                    <select
                                                                        name="provider"
                                                                        className="h-8 rounded-md border bg-background px-2 text-xs"
                                                                        aria-label="Online payment provider"
                                                                    >
                                                                        {onlineProviders.map(
                                                                            (
                                                                                provider,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        provider.value
                                                                                    }
                                                                                    value={
                                                                                        provider.value
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        provider.label
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </select>
                                                                    <Button
                                                                        type="submit"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        disabled={
                                                                            processing
                                                                        }
                                                                    >
                                                                        Pay
                                                                        online
                                                                        (payment
                                                                        link)
                                                                    </Button>
                                                                </>
                                                            )}
                                                        </Form>
                                                    ) : null}
                                                </details>
                                            )}
                                    </div>
                                ))
                            )}
                        </div>
                        <div className="mt-4">
                            <PaginationControls
                                links={openOrders.links}
                                from={openOrders.from}
                                to={openOrders.to}
                                total={openOrders.total}
                                label="active orders"
                            />
                        </div>
                    </div>
                )}

                <Sheet open={shiftSheetOpen} onOpenChange={setShiftSheetOpen}>
                    <SheetContent
                        side="right"
                        className="overflow-y-auto sm:max-w-lg"
                    >
                        <SheetHeader>
                            <SheetTitle>Current shift</SheetTitle>
                            <SheetDescription>
                                {shift
                                    ? `Opened ${shift.openedAt ?? '—'} · ${shift.cashier ?? 'Cashier'}`
                                    : 'No shift is currently open.'}
                            </SheetDescription>
                        </SheetHeader>
                        {shift ? (
                            <div className="space-y-5 px-4 pb-6">
                                <div className="grid grid-cols-3 gap-3 rounded-lg border p-3 text-sm">
                                    <div>
                                        <p className="text-muted-foreground">
                                            Orders
                                        </p>
                                        <p className="font-semibold">
                                            {shift.summary.orders}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground">
                                            Sales
                                        </p>
                                        <p className="font-semibold">
                                            {money(shift.summary.sales)}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground">
                                            Cash due
                                        </p>
                                        <p className="font-semibold">
                                            {money(shift.summary.expectedCash)}
                                        </p>
                                    </div>
                                </div>

                                <div>
                                    <p className="mb-2 text-sm font-medium">
                                        Payments by method
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {shift.summary.byMethod.map(
                                            (method) => (
                                                <Badge
                                                    key={method.method}
                                                    variant="outline"
                                                    className="capitalize"
                                                >
                                                    {method.method}:{' '}
                                                    {money(method.total)}
                                                </Badge>
                                            ),
                                        )}
                                        {shift.summary.byMethod.length ===
                                            0 && (
                                            <span className="text-sm text-muted-foreground">
                                                No payments yet.
                                            </span>
                                        )}
                                    </div>
                                </div>

                                <div className="space-y-3 rounded-lg border p-3">
                                    <p className="text-sm font-medium">
                                        Cash movement
                                    </p>
                                    <Form
                                        {...cashMovements.form([
                                            slug,
                                            shift.id,
                                        ])}
                                        className="grid gap-2"
                                    >
                                        {({ processing }) => (
                                            <>
                                                <select
                                                    name="type"
                                                    className="h-9 rounded-md border bg-background px-2 text-sm"
                                                >
                                                    <option value="in">
                                                        Cash in
                                                    </option>
                                                    <option value="out">
                                                        Cash out
                                                    </option>
                                                </select>
                                                <Input
                                                    name="amount"
                                                    type="number"
                                                    min="0.01"
                                                    step="0.01"
                                                    placeholder="Amount"
                                                    required
                                                />
                                                <Input
                                                    name="reason"
                                                    placeholder="Reason"
                                                    required
                                                />
                                                <Button
                                                    type="submit"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    Record cash movement
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                </div>

                                <div className="space-y-3 rounded-lg border border-destructive/30 p-3">
                                    <p className="text-sm font-medium">
                                        Close shift
                                    </p>
                                    <Form
                                        {...close.form([slug, shift.id])}
                                        className="grid gap-2"
                                    >
                                        {({ processing }) => (
                                            <>
                                                <Label htmlFor="counted_cash_sheet">
                                                    Counted cash
                                                </Label>
                                                <Input
                                                    id="counted_cash_sheet"
                                                    name="counted_cash"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    placeholder="0.00"
                                                    required
                                                />
                                                <Button
                                                    type="submit"
                                                    variant="destructive"
                                                    disabled={processing}
                                                >
                                                    Close shift
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                </div>

                                <div className="flex gap-2">
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="flex-1"
                                    >
                                        <Link
                                            href={report.url([slug, shift.id], {
                                                query: { type: 'x' },
                                            })}
                                        >
                                            X report
                                        </Link>
                                    </Button>
                                    <Button
                                        asChild
                                        variant="ghost"
                                        className="flex-1"
                                    >
                                        <Link
                                            href={report.url([slug, shift.id], {
                                                query: { type: 'z' },
                                            })}
                                        >
                                            Z report
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div className="px-4 pb-6 text-sm text-muted-foreground">
                                Open a shift to start taking POS payments.
                            </div>
                        )}
                    </SheetContent>
                </Sheet>

                <Sheet
                    open={recentShiftsOpen}
                    onOpenChange={setRecentShiftsOpen}
                >
                    <SheetContent
                        side="right"
                        className="overflow-y-auto sm:max-w-2xl"
                    >
                        <SheetHeader>
                            <SheetTitle>Recent shifts</SheetTitle>
                            <SheetDescription>
                                Closed shift history and Z reports.
                            </SheetDescription>
                        </SheetHeader>
                        <div className="px-4 pb-6">
                            {recentShifts.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No closed shifts yet.
                                </p>
                            ) : (
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-left text-muted-foreground">
                                            <tr>
                                                <th className="px-3 py-2 font-medium">
                                                    Cashier
                                                </th>
                                                <th className="px-3 py-2 font-medium">
                                                    Opened
                                                </th>
                                                <th className="px-3 py-2 font-medium">
                                                    Closed
                                                </th>
                                                <th className="px-3 py-2 text-right font-medium">
                                                    Expected
                                                </th>
                                                <th className="px-3 py-2 text-right font-medium">
                                                    Counted
                                                </th>
                                                <th className="px-3 py-2 text-right font-medium">
                                                    Variance
                                                </th>
                                                <th className="px-3 py-2 text-right font-medium">
                                                    Report
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {recentShifts.map((item) => (
                                                <tr
                                                    key={item.id}
                                                    className="border-t"
                                                >
                                                    <td className="px-3 py-2">
                                                        {item.cashier ?? '—'}
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap">
                                                        {item.openedAt ?? '—'}
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap">
                                                        {item.closedAt ?? '—'}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {money(
                                                            item.expectedCash,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {money(
                                                            item.countedCash,
                                                        )}
                                                    </td>
                                                    <td
                                                        className={`px-3 py-2 text-right ${item.variance < 0 ? 'text-destructive' : item.variance > 0 ? 'text-emerald-600' : ''}`}
                                                    >
                                                        {money(item.variance)}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="ghost"
                                                        >
                                                            <Link
                                                                href={report.url(
                                                                    [
                                                                        slug,
                                                                        item.id,
                                                                    ],
                                                                    {
                                                                        query: {
                                                                            type: 'z',
                                                                        },
                                                                    },
                                                                )}
                                                            >
                                                                Z report
                                                            </Link>
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    </SheetContent>
                </Sheet>
            </div>
        </>
    );
}
