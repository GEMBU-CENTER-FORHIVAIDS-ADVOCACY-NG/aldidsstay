import { Form, Head, Link, useForm } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as orders, show as orderShow, store as storeOrder } from '@/routes/admin/orders';
import { index as pos } from '@/routes/admin/pos';
import { cashMovements, close, store as openShift } from '@/routes/admin/pos/shifts';

type MenuItem = { id: number; name: string; price: number; image: string | null };
type Category = { id: number; name: string; items: MenuItem[] };
type Table = { id: number; name: string; capacity: number; isActive: boolean };
type OpenOrder = {
    id: number;
    number: string;
    status: string;
    statusLabel: string;
    table: string | null;
    total: number;
    outstanding: number;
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
        movements: Array<{ id: number; type: string; amount: number; reason: string; user: string | null }>;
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
type Props = {
    shift: Shift | null;
    recentShifts: ClosedShift[];
    categories: Category[];
    tables: Table[];
    openOrders: OpenOrder[];
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);
}

export default function PosIndex({ shift, recentShifts, categories, tables, openOrders }: Props) {
    const slug = useCurrentTeamSlug();
    const [activeCategory, setActiveCategory] = useState<number | null>(categories[0]?.id ?? null);
    const form = useForm({
        type: 'dine_in',
        channel: 'pos',
        restaurant_table_id: '',
        notes: '',
        discount: '0',
        items: [] as CartItem[],
    });

    const visibleItems = categories.find((category) => category.id === activeCategory)?.items ?? [];
    const cartTotal = form.data.items.reduce((sum, item) => sum + item.price * item.quantity, 0);

    function addItem(item: MenuItem): void {
        const existing = form.data.items.findIndex((line) => line.menu_item_id === item.id);

        if (existing >= 0) {
            const items = [...form.data.items];
            items[existing] = { ...items[existing], quantity: items[existing].quantity + 1 };
            form.setData('items', items);

            return;
        }

        form.setData('items', [
            ...form.data.items,
            { menu_item_id: item.id, quantity: 1, notes: '', name: item.name, price: item.price },
        ]);
    }

    function changeQuantity(index: number, delta: number): void {
        const items = [...form.data.items];
        items[index] = { ...items[index], quantity: Math.max(1, items[index].quantity + delta) };
        form.setData('items', items);
    }

    function submitOrder(event: React.FormEvent): void {
        event.preventDefault();
        form.post(storeOrder.url(slug), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title="POS" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading title="Point of sale" description="Fast order entry for dine-in and takeaway." />
                    <div className="flex gap-2">
                        <Button asChild variant="outline"><Link href={orders.url(slug)}>All orders</Link></Button>
                        {shift && <Badge variant="secondary">Shift open · {shift.cashier ?? 'Cashier'}</Badge>}
                    </div>
                </div>

                {! shift ? (
                    <div className="max-w-md rounded-lg border p-4">
                        <h2 className="mb-3 font-medium">Open a shift</h2>
                        <Form {...openShift.form(slug)} className="space-y-3">
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="opening_float">Opening float</Label>
                                        <Input id="opening_float" name="opening_float" type="number" min="0" step="0.01" defaultValue="0" required />
                                        {errors.opening_float && <p className="text-sm text-destructive">{errors.opening_float}</p>}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="notes">Notes</Label>
                                        <Input id="notes" name="notes" />
                                    </div>
                                    <Button type="submit" disabled={processing} className="w-full">Open shift</Button>
                                </>
                            )}
                        </Form>
                    </div>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-3">
                        <div className="rounded-lg border p-4">
                            <h2 className="font-medium">Shift summary</h2>
                            <p className="mt-1 text-sm text-muted-foreground">Opened {shift.openedAt}</p>
                            <div className="mt-3 grid grid-cols-3 gap-2 text-sm">
                                <div><p className="text-muted-foreground">Orders</p><p className="font-medium">{shift.summary.orders}</p></div>
                                <div><p className="text-muted-foreground">Sales</p><p className="font-medium">{money(shift.summary.sales)}</p></div>
                                <div><p className="text-muted-foreground">Cash due</p><p className="font-medium">{money(shift.summary.expectedCash)}</p></div>
                            </div>
                            <div className="mt-3 space-y-1 text-sm">
                                {shift.summary.byMethod.map((method) => (
                                    <div key={method.method} className="flex justify-between capitalize"><span>{method.method}</span><span>{money(method.total)}</span></div>
                                ))}
                            </div>
                            <div className="mt-4 space-y-3 border-t pt-3">
                                <Form {...cashMovements.form([slug, shift.id])} className="grid grid-cols-3 gap-2">
                                    {({ processing }) => (
                                        <>
                                            <select name="type" className="rounded-md border bg-background px-2 py-2 text-sm">
                                                <option value="in">Cash in</option>
                                                <option value="out">Cash out</option>
                                            </select>
                                            <Input name="amount" type="number" min="0.01" step="0.01" placeholder="Amount" required />
                                            <Button type="submit" size="sm" disabled={processing}>Record</Button>
                                            <Input name="reason" placeholder="Reason" className="col-span-3" required />
                                        </>
                                    )}
                                </Form>
                                <Form {...close.form([slug, shift.id])} className="grid grid-cols-2 gap-2">
                                    {({ processing }) => (
                                        <>
                                            <Input name="counted_cash" type="number" min="0" step="0.01" placeholder="Counted cash" required />
                                            <Button type="submit" variant="destructive" size="sm" disabled={processing}>Close shift</Button>
                                        </>
                                    )}
                                </Form>
                            </div>
                        </div>

                        <div className="rounded-lg border p-4 lg:col-span-2">
                            <h2 className="mb-3 font-medium">Open orders</h2>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {openOrders.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No active orders.</p>
                                ) : openOrders.map((order) => (
                                    <Link
                                        key={order.id}
                                        href={orderShow.url([slug, order.id])}
                                        className="flex items-center justify-between rounded-md border p-3 text-sm hover:bg-muted/50"
                                    >
                                        <div>
                                            <p className="font-medium">{order.number}</p>
                                            <p className="text-xs text-muted-foreground">{order.table ?? 'No table'} · {order.statusLabel}</p>
                                        </div>
                                        <span>{money(order.outstanding)}</span>
                                    </Link>
                                ))}
                            </div>
                        </div>
                    </div>
                )}

                <div className="grid gap-4 xl:grid-cols-[1fr_360px]">
                    <div className="space-y-4 rounded-lg border p-4">
                        <div className="flex flex-wrap gap-2">
                            {categories.map((category) => (
                                <Button
                                    key={category.id}
                                    type="button"
                                    size="sm"
                                    variant={category.id === activeCategory ? 'default' : 'outline'}
                                    onClick={() => setActiveCategory(category.id)}
                                >
                                    {category.name}
                                </Button>
                            ))}
                        </div>

                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {visibleItems.length === 0 ? (
                                <p className="text-sm text-muted-foreground">No available items in this category.</p>
                            ) : visibleItems.map((item) => (
                                <button
                                    key={item.id}
                                    type="button"
                                    onClick={() => addItem(item)}
                                    className="flex min-h-20 items-center justify-between rounded-md border p-3 text-left text-sm transition hover:border-primary"
                                >
                                    <div>
                                        <p className="font-medium">{item.name}</p>
                                        <p className="text-xs text-muted-foreground">{money(item.price)}</p>
                                    </div>
                                    <Plus className="size-4" />
                                </button>
                            ))}
                        </div>
                    </div>

                    <form onSubmit={submitOrder} className="space-y-3 rounded-lg border p-4">
                        <h2 className="font-medium">Current ticket</h2>
                        <div className="grid gap-2">
                            <Label htmlFor="type">Order type</Label>
                            <select
                                id="type"
                                value={form.data.type}
                                onChange={(event) => form.setData('type', event.target.value)}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="dine_in">Dine-in</option>
                                <option value="takeaway">Takeaway</option>
                                <option value="room_service">Room service</option>
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="table">Table</Label>
                            <select
                                id="table"
                                value={form.data.restaurant_table_id}
                                onChange={(event) => form.setData('restaurant_table_id', event.target.value)}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="">No table</option>
                                {tables.map((table) => <option key={table.id} value={table.id}>{table.name} ({table.capacity})</option>)}
                            </select>
                            {form.errors.restaurant_table_id && <p className="text-sm text-destructive">{form.errors.restaurant_table_id}</p>}
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="discount">Discount</Label>
                            <Input
                                id="discount"
                                name="discount"
                                type="number"
                                min="0"
                                step="0.01"
                                value={form.data.discount}
                                onChange={(event) => form.setData('discount', event.target.value)}
                            />
                            {form.errors.discount && <p className="text-sm text-destructive">{form.errors.discount}</p>}
                        </div>

                        <div className="max-h-64 space-y-2 overflow-auto border-y py-2">
                            {form.data.items.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Tap a menu item to start an order.</p>
                            ) : form.data.items.map((item, index) => (
                                <div key={item.menu_item_id} className="flex items-center justify-between gap-2 text-sm">
                                    <div className="flex-1">
                                        <p className="font-medium">{item.name}</p>
                                        <Input
                                            value={item.notes}
                                            onChange={(event) => {
                                                const items = [...form.data.items];
                                                items[index] = { ...item, notes: event.target.value };
                                                form.setData('items', items);
                                            }}
                                            placeholder="Notes"
                                            className="mt-1 h-8 text-xs"
                                        />
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <Button type="button" size="icon" variant="ghost" onClick={() => changeQuantity(index, -1)}><Minus className="size-3" /></Button>
                                        <span className="w-5 text-center">{item.quantity}</span>
                                        <Button type="button" size="icon" variant="ghost" onClick={() => changeQuantity(index, 1)}><Plus className="size-3" /></Button>
                                    </div>
                                    <span className="w-16 text-right">{money(item.price * item.quantity)}</span>
                                </div>
                            ))}
                        </div>

                        <div className="flex justify-between font-medium"><span>Estimated total</span><span>{money(cartTotal)}</span></div>
                        {form.errors.items && <p className="text-sm text-destructive">{form.errors.items}</p>}
                        <Button type="submit" disabled={form.processing || form.data.items.length === 0 || ! shift} className="w-full">
                            Send order
                        </Button>
                    </form>
                </div>

                {recentShifts.length > 0 && (
                    <div className="rounded-lg border p-4">
                        <h2 className="mb-3 font-medium">Recent shifts</h2>
                        <table className="w-full text-sm">
                            <thead className="text-left text-muted-foreground"><tr><th className="py-2">Cashier</th><th className="py-2">Opened</th><th className="py-2">Closed</th><th className="py-2 text-right">Expected</th><th className="py-2 text-right">Counted</th><th className="py-2 text-right">Variance</th></tr></thead>
                            <tbody>
                                {recentShifts.map((item) => (
                                    <tr key={item.id} className="border-t">
                                        <td className="py-2">{item.cashier ?? '—'}</td>
                                        <td className="py-2 text-muted-foreground">{item.openedAt}</td>
                                        <td className="py-2 text-muted-foreground">{item.closedAt}</td>
                                        <td className="py-2 text-right">{money(item.expectedCash)}</td>
                                        <td className="py-2 text-right">{money(item.countedCash)}</td>
                                        <td className="py-2 text-right">{money(item.variance)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

PosIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [{ title: 'POS', href: props.currentTeam ? pos.url(props.currentTeam.slug) : '/' }],
});
