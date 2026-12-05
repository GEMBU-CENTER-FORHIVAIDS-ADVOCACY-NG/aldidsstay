import { Form, Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronRight, Minus, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    index as orders,
    show as orderShow,
    store as storeOrder,
} from '@/routes/admin/orders';
import { kitchen } from '@/routes/admin/pos';
import {
    payments as storePayment,
    status as updateOrderStatus,
    ticket as orderTicket,
} from '@/routes/admin/pos/orders';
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
type Category = { id: number; name: string; items: MenuItem[] };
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
    items: Array<{ name: string; quantity: number }>;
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
    tables: Table[];
    openOrders: OpenOrder[];
    bookings: Array<{ id: number; label: string }>;
    wallets: Array<{ id: number; label: string }>;
    paymentMethods: Option[];
};

const statusClasses: Record<Table['status'], string> = {
    free: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    occupied:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200',
    bill_requested:
        'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-200',
    reserved:
        'border-violet-300 bg-violet-50 text-violet-800 dark:border-violet-800 dark:bg-violet-950 dark:text-violet-200',
    inactive: 'border-muted bg-muted text-muted-foreground',
};

export default function PosIndex({
    shift,
    recentShifts,
    categories,
    tables,
    openOrders,
    bookings,
    wallets,
    paymentMethods,
}: Props) {
    const slug = useCurrentTeamSlug();
    const page = usePage();
    const permissions = (page.props.permissions ?? {}) as Record<
        string,
        boolean
    >;
    const can = (permission: string): boolean =>
        permissions[permission] === true;
    const currency = page.props.hotel?.currency ?? 'NGN';
    const [activeCategory, setActiveCategory] = useState<number | null>(
        categories[0]?.id ?? null,
    );
    const [search, setSearch] = useState('');
    const [tendered, setTendered] = useState<Record<number, string>>({});
    const form = useForm({
        type: 'dine_in',
        channel: 'pos',
        restaurant_table_id: '',
        booking_id: '',
        notes: '',
        discount: '0',
        items: [] as CartItem[],
    });

    const money = (amount: number): string =>
        new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency,
            maximumFractionDigits: 2,
        }).format(amount);

    const visibleItems =
        categories
            .find((category) => category.id === activeCategory)
            ?.items.filter((item) =>
                item.name.toLowerCase().includes(search.toLowerCase().trim()),
            ) ?? [];
    const cartTotal = form.data.items.reduce(
        (sum, item) => sum + item.price * item.quantity,
        0,
    );

    function addItem(item: MenuItem): void {
        if (!item.isAvailable) {
            return;
        }

        const existing = form.data.items.findIndex(
            (line) => line.menu_item_id === item.id,
        );

        if (existing >= 0) {
            const items = [...form.data.items];
            items[existing] = {
                ...items[existing],
                quantity: items[existing].quantity + 1,
            };
            form.setData('items', items);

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
        const items = [...form.data.items];
        items[index] = {
            ...items[index],
            quantity: Math.max(1, items[index].quantity + delta),
        };
        form.setData('items', items);
    }

    function selectTable(table: Table): void {
        if (
            !table.isActive ||
            table.status === 'occupied' ||
            table.status === 'bill_requested'
        ) {
            return;
        }

        form.setData('restaurant_table_id', String(table.id));
        form.setData('type', 'dine_in');
    }

    function submitOrder(event: React.FormEvent): void {
        event.preventDefault();
        form.post(storeOrder.url(slug), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSearch('');
            },
        });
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
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Point of sale"
                        description="Take orders, hand them to the kitchen, and settle bills without leaving the counter."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={kitchen.url(slug)}>Kitchen board</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={orders.url(slug)}>All orders</Link>
                        </Button>
                        {shift && (
                            <Button asChild variant="outline">
                                <Link
                                    href={report.url([slug, shift.id], {
                                        query: { type: 'x' },
                                    })}
                                >
                                    X report
                                </Link>
                            </Button>
                        )}
                        {shift && (
                            <Badge variant="secondary">
                                Shift open · {shift.cashier ?? 'Cashier'}
                            </Badge>
                        )}
                    </div>
                </div>

                {!shift ? (
                    <div className="theme-card max-w-md p-4">
                        <h2 className="mb-3 font-medium">Open a shift</h2>
                        <Form {...openShift.form(slug)} className="space-y-3">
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
                                        <Input id="notes" name="notes" />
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
                ) : (
                    <div className="grid gap-4 lg:grid-cols-3">
                        <div className="theme-card p-4">
                            <h2 className="font-medium">Shift summary</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Opened {shift.openedAt}
                            </p>
                            <div className="mt-3 grid grid-cols-3 gap-2 text-sm">
                                <div>
                                    <p className="text-muted-foreground">
                                        Orders
                                    </p>
                                    <p className="font-medium">
                                        {shift.summary.orders}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">
                                        Sales
                                    </p>
                                    <p className="font-medium">
                                        {money(shift.summary.sales)}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">
                                        Cash due
                                    </p>
                                    <p className="font-medium">
                                        {money(shift.summary.expectedCash)}
                                    </p>
                                </div>
                            </div>
                            <div className="mt-3 space-y-1 text-sm">
                                {shift.summary.byMethod.map((method) => (
                                    <div
                                        key={method.method}
                                        className="flex justify-between capitalize"
                                    >
                                        <span>{method.method}</span>
                                        <span>{money(method.total)}</span>
                                    </div>
                                ))}
                            </div>
                            <div className="mt-4 space-y-3 border-t pt-3">
                                <Form
                                    {...cashMovements.form([slug, shift.id])}
                                    className="grid grid-cols-3 gap-2"
                                >
                                    {({ processing }) => (
                                        <>
                                            <select
                                                name="type"
                                                className="rounded-md border bg-background px-2 py-2 text-sm"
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
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Record
                                            </Button>
                                            <Input
                                                name="reason"
                                                placeholder="Reason"
                                                className="col-span-3"
                                                required
                                            />
                                        </>
                                    )}
                                </Form>
                                <Form
                                    {...close.form([slug, shift.id])}
                                    className="grid grid-cols-2 gap-2"
                                >
                                    {({ processing }) => (
                                        <>
                                            <Input
                                                name="counted_cash"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                placeholder="Counted cash"
                                                required
                                            />
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Close shift
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </div>
                        </div>

                        <div className="theme-card p-4 lg:col-span-2">
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="font-medium">Open orders</h2>
                                <Badge variant="outline">
                                    {openOrders.length} active
                                </Badge>
                            </div>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {openOrders.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No active orders.
                                    </p>
                                ) : (
                                    openOrders.map((order) => (
                                        <div
                                            key={order.id}
                                            className="theme-card space-y-3 p-3 text-sm"
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <Link
                                                        href={orderShow.url([
                                                            slug,
                                                            order.id,
                                                        ])}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {order.number}
                                                    </Link>
                                                    <p className="text-xs text-muted-foreground">
                                                        {order.table ??
                                                            'No table'}{' '}
                                                        · {order.statusLabel}
                                                    </p>
                                                    <p className="mt-1 text-xs text-muted-foreground">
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
                                                    <p className="font-medium">
                                                        {money(
                                                            order.outstanding,
                                                        )}
                                                    </p>
                                                    <Link
                                                        href={orderTicket.url([
                                                            slug,
                                                            order.id,
                                                        ])}
                                                        className="text-xs text-muted-foreground hover:underline"
                                                    >
                                                        Kitchen ticket
                                                    </Link>
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap gap-1">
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
                                            </div>

                                            {can('payment:take') &&
                                                order.outstanding > 0 && (
                                                    <Form
                                                        {...storePayment.form([
                                                            slug,
                                                            order.id,
                                                        ])}
                                                        className="grid grid-cols-2 gap-2 border-t pt-3"
                                                    >
                                                        {({
                                                            errors,
                                                            processing,
                                                        }) => (
                                                            <>
                                                                <select
                                                                    name="method"
                                                                    className="rounded-md border bg-background px-2 py-1 text-xs"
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
                                                                <Input
                                                                    name="amount"
                                                                    type="number"
                                                                    min="0.01"
                                                                    step="0.01"
                                                                    defaultValue={
                                                                        order.outstanding ||
                                                                        ''
                                                                    }
                                                                    placeholder="Amount"
                                                                    className="h-8 text-xs"
                                                                    onInput={(
                                                                        event,
                                                                    ) =>
                                                                        setTendered(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [order.id]:
                                                                                    event
                                                                                        .currentTarget
                                                                                        .value,
                                                                            }),
                                                                        )
                                                                    }
                                                                />
                                                                <Input
                                                                    name="reference"
                                                                    placeholder="Reference"
                                                                    className="col-span-2 h-8 text-xs"
                                                                />
                                                                <select
                                                                    name="booking_id"
                                                                    className="rounded-md border bg-background px-2 py-1 text-xs"
                                                                >
                                                                    <option value="">
                                                                        No room
                                                                        charge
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
                                                                <select
                                                                    name="wallet_id"
                                                                    className="rounded-md border bg-background px-2 py-1 text-xs"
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
                                                                <Input
                                                                    name="pin"
                                                                    type="password"
                                                                    placeholder="Wallet PIN"
                                                                    className="col-span-2 h-8 text-xs"
                                                                />
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                    className="col-span-2"
                                                                >
                                                                    Take payment
                                                                </Button>
                                                                {errors.amount && (
                                                                    <p className="col-span-2 text-xs text-destructive">
                                                                        {
                                                                            errors.amount
                                                                        }
                                                                    </p>
                                                                )}
                                                                {Number(
                                                                    tendered[
                                                                        order.id
                                                                    ] ?? 0,
                                                                ) >
                                                                    order.outstanding && (
                                                                    <p className="col-span-2 text-xs text-emerald-600">
                                                                        Change:{' '}
                                                                        {money(
                                                                            Number(
                                                                                tendered[
                                                                                    order
                                                                                        .id
                                                                                ],
                                                                            ) -
                                                                                order.outstanding,
                                                                        )}
                                                                    </p>
                                                                )}
                                                            </>
                                                        )}
                                                    </Form>
                                                )}
                                        </div>
                                    ))
                                )}
                            </div>
                        </div>
                    </div>
                )}

                <div className="theme-card p-4">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="font-medium">Tables</h2>
                        <p className="text-xs text-muted-foreground">
                            Tap a free table to attach it to the ticket.
                        </p>
                    </div>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-7">
                        {tables.map((table) => (
                            <button
                                key={table.id}
                                type="button"
                                onClick={() => selectTable(table)}
                                disabled={
                                    !table.isActive ||
                                    table.status === 'occupied' ||
                                    table.status === 'bill_requested'
                                }
                                className={`rounded-lg border p-3 text-left text-sm transition ${statusClasses[table.status]} ${
                                    String(form.data.restaurant_table_id) ===
                                    String(table.id)
                                        ? 'ring-2 ring-primary'
                                        : ''
                                } disabled:cursor-not-allowed`}
                            >
                                <div className="flex items-center justify-between">
                                    <span className="font-medium">
                                        {table.name}
                                    </span>
                                    <span className="text-xs">
                                        {table.capacity} seats
                                    </span>
                                </div>
                                <p className="mt-2 text-xs font-medium">
                                    {table.statusLabel}
                                </p>
                                {table.activeOrder && (
                                    <p className="text-xs opacity-80">
                                        {table.activeOrder.number}
                                    </p>
                                )}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="grid gap-4 xl:grid-cols-[1fr_360px]">
                    <div className="space-y-4 rounded-lg border bg-background p-4">
                        <div className="flex flex-wrap items-center gap-2">
                            {categories.map((category) => (
                                <Button
                                    key={category.id}
                                    type="button"
                                    size="sm"
                                    variant={
                                        category.id === activeCategory
                                            ? 'default'
                                            : 'outline'
                                    }
                                    onClick={() =>
                                        setActiveCategory(category.id)
                                    }
                                >
                                    {category.name}
                                </Button>
                            ))}
                        </div>

                        <div className="relative">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Search menu items"
                                className="pl-9"
                            />
                        </div>

                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {visibleItems.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No menu items match this search.
                                </p>
                            ) : (
                                visibleItems.map((item) => (
                                    <button
                                        key={item.id}
                                        type="button"
                                        onClick={() => addItem(item)}
                                        disabled={!item.isAvailable}
                                        className="flex min-h-20 items-center justify-between gap-3 rounded-md border p-3 text-left text-sm transition hover:border-primary disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <div className="flex min-w-0 items-center gap-3">
                                            {item.image && (
                                                <img
                                                    src={item.image}
                                                    alt=""
                                                    className="size-10 shrink-0 rounded object-cover"
                                                />
                                            )}
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {item.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {money(item.price)}
                                                    {!item.isAvailable &&
                                                        ' · Unavailable'}
                                                </p>
                                            </div>
                                        </div>
                                        <Plus className="size-4 shrink-0" />
                                    </button>
                                ))
                            )}
                        </div>
                    </div>

                    <form
                        onSubmit={submitOrder}
                        className="space-y-3 rounded-lg border bg-background p-4"
                    >
                        <h2 className="font-medium">Current ticket</h2>
                        <div className="grid gap-2">
                            <Label htmlFor="type">Order type</Label>
                            <select
                                id="type"
                                value={form.data.type}
                                onChange={(event) =>
                                    form.setData('type', event.target.value)
                                }
                                className="rounded-md border bg-background px-3 py-2 text-sm"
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
                                    className="rounded-md border bg-background px-3 py-2 text-sm"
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
                                        value={form.data.restaurant_table_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'restaurant_table_id',
                                                event.target.value,
                                            )
                                        }
                                        className="flex-1 rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option value="">No table</option>
                                        {tables
                                            .filter((table) => table.isActive)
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
                        <div className="grid gap-2">
                            <Label htmlFor="notes">Order notes</Label>
                            <Input
                                id="notes"
                                value={form.data.notes}
                                onChange={(event) =>
                                    form.setData('notes', event.target.value)
                                }
                                placeholder="Allergies, timing, special requests"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="discount">Discount</Label>
                            <Input
                                id="discount"
                                type="number"
                                min="0"
                                step="0.01"
                                value={form.data.discount}
                                onChange={(event) =>
                                    form.setData('discount', event.target.value)
                                }
                            />
                            {form.errors.discount && (
                                <p className="text-sm text-destructive">
                                    {form.errors.discount}
                                </p>
                            )}
                        </div>

                        <div className="max-h-64 space-y-2 overflow-auto border-y py-2">
                            {form.data.items.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Tap a menu item to start an order.
                                </p>
                            ) : (
                                form.data.items.map((item, index) => (
                                    <div
                                        key={item.menu_item_id}
                                        className="flex items-center justify-between gap-2 text-sm"
                                    >
                                        <div className="flex-1">
                                            <p className="font-medium">
                                                {item.name}
                                            </p>
                                            <Input
                                                value={item.notes}
                                                onChange={(event) => {
                                                    const items = [
                                                        ...form.data.items,
                                                    ];
                                                    items[index] = {
                                                        ...item,
                                                        notes: event.target
                                                            .value,
                                                    };
                                                    form.setData(
                                                        'items',
                                                        items,
                                                    );
                                                }}
                                                placeholder="Notes"
                                                className="mt-1 h-8 text-xs"
                                            />
                                        </div>
                                        <div className="flex items-center gap-1">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    changeQuantity(index, -1)
                                                }
                                            >
                                                <Minus className="size-3" />
                                            </Button>
                                            <span className="w-5 text-center">
                                                {item.quantity}
                                            </span>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    changeQuantity(index, 1)
                                                }
                                            >
                                                <Plus className="size-3" />
                                            </Button>
                                        </div>
                                        <span className="w-20 text-right">
                                            {money(item.price * item.quantity)}
                                        </span>
                                    </div>
                                ))
                            )}
                        </div>

                        <div className="flex justify-between font-medium">
                            <span>Estimated total</span>
                            <span>{money(cartTotal)}</span>
                        </div>
                        {form.errors.items && (
                            <p className="text-sm text-destructive">
                                {form.errors.items}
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
                        >
                            Send order <ChevronRight className="size-4" />
                        </Button>
                    </form>
                </div>

                {recentShifts.length > 0 && (
                    <div className="theme-card p-4">
                        <h2 className="mb-3 font-medium">Recent shifts</h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-left text-muted-foreground">
                                    <tr>
                                        <th className="py-2">Cashier</th>
                                        <th className="py-2">Opened</th>
                                        <th className="py-2">Closed</th>
                                        <th className="py-2 text-right">
                                            Expected
                                        </th>
                                        <th className="py-2 text-right">
                                            Counted
                                        </th>
                                        <th className="py-2 text-right">
                                            Variance
                                        </th>
                                        <th className="py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {recentShifts.map((item) => (
                                        <tr key={item.id} className="border-t">
                                            <td className="py-2">
                                                {item.cashier ?? '—'}
                                            </td>
                                            <td className="py-2 text-muted-foreground">
                                                {item.openedAt}
                                            </td>
                                            <td className="py-2 text-muted-foreground">
                                                {item.closedAt}
                                            </td>
                                            <td className="py-2 text-right">
                                                {money(item.expectedCash)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {money(item.countedCash)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {money(item.variance)}
                                            </td>
                                            <td className="py-2 text-right">
                                                <Link
                                                    href={report.url(
                                                        [slug, item.id],
                                                        {
                                                            query: {
                                                                type: 'z',
                                                            },
                                                        },
                                                    )}
                                                    className="text-xs hover:underline"
                                                >
                                                    Z report
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
