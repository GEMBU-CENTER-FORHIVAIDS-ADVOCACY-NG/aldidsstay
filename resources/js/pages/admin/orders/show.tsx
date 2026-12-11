import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    index as orders,
    receipt,
    status as updateStatus,
} from '@/routes/admin/orders';
import { store as storePayment } from '@/routes/admin/orders/payments';

type Item = {
    id: number;
    name: string;
    quantity: number;
    unitPrice: number;
    notes: string | null;
    total: number;
};
type Payment = {
    id: number;
    method: string;
    amount: number;
    reference: string | null;
    receiver: string | null;
    paidAt: string | null;
};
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
    cashier: string | null;
    notes: string | null;
    subtotal: number;
    discount: number;
    tax: number;
    serviceCharge: number;
    total: number;
    paid: number;
    outstanding: number;
    bookingReference: string | null;
    room: string | null;
    items: Item[];
    payments: Payment[];
    onlinePayments: Payment[];
};
type Option = { value: string; label: string };
type Props = {
    order: Order;
    statuses: Option[];
    paymentMethods: Option[];
    bookings: Array<{ id: number; label: string }>;
    wallets: Array<{ id: number; label: string }>;
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function OrderShow({
    order,
    statuses,
    paymentMethods,
    bookings,
    wallets,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title={`Order ${order.number}`} />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-3">
                        <Button asChild size="icon" variant="ghost">
                            <Link href={orders.url(slug)}>
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <Heading
                            title={`Order ${order.number}`}
                            description={`${order.typeLabel} · ${order.channelLabel}`}
                        />
                        <Badge>{order.statusLabel}</Badge>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={receipt.url([slug, order.id])}>
                            Print receipt
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-4 md:grid-cols-4">
                    <Card label="Total" value={money(order.total)} />
                    <Card label="Paid" value={money(order.paid)} />
                    <Card
                        label="Outstanding"
                        value={money(order.outstanding)}
                    />
                    <Card label="Waiter" value={order.waiter ?? '—'} />
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <div className="theme-card p-4">
                        <h2 className="mb-4 font-medium">Items</h2>
                        <table className="w-full text-sm">
                            <thead className="text-left text-muted-foreground">
                                <tr>
                                    <th className="py-2">Item</th>
                                    <th className="py-2 text-right">Qty</th>
                                    <th className="py-2 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {order.items.map((item) => (
                                    <tr key={item.id} className="border-t">
                                        <td className="py-2">
                                            {item.name}
                                            {item.notes && (
                                                <div className="text-xs text-muted-foreground">
                                                    {item.notes}
                                                </div>
                                            )}
                                        </td>
                                        <td className="py-2 text-right">
                                            {item.quantity}
                                        </td>
                                        <td className="py-2 text-right">
                                            {money(item.total)}
                                        </td>
                                        <td className="py-2 text-right">
                                            {order.paid === 0 &&
                                            [
                                                'pending',
                                                'preparing',
                                                'held',
                                            ].includes(order.status) ? (
                                                <Form
                                                    method="post"
                                                    action={`/${slug}/pos/orders/${order.id}/items/${item.id}/void`}
                                                    className="inline-flex items-center gap-1"
                                                >
                                                    {({
                                                        processing,
                                                        errors,
                                                    }) => (
                                                        <>
                                                            <Input
                                                                name="reason"
                                                                placeholder="Void reason"
                                                                required
                                                                maxLength={200}
                                                                className="h-7 w-28 text-xs"
                                                                aria-label={`Reason for voiding ${item.name}`}
                                                            />
                                                            <Button
                                                                type="submit"
                                                                size="sm"
                                                                variant="destructive"
                                                                disabled={
                                                                    processing
                                                                }
                                                            >
                                                                Void
                                                            </Button>
                                                            {errors.reason && (
                                                                <span className="text-xs text-destructive">
                                                                    {
                                                                        errors.reason
                                                                    }
                                                                </span>
                                                            )}
                                                        </>
                                                    )}
                                                </Form>
                                            ) : null}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <div className="mt-4 space-y-1 border-t pt-3 text-sm">
                            <Line label="Subtotal" value={order.subtotal} />
                            <Line label="Discount" value={-order.discount} />
                            <Line label="Tax" value={order.tax} />
                            <Line
                                label="Service charge"
                                value={order.serviceCharge}
                            />
                            <Line label="Total" value={order.total} bold />
                        </div>
                    </div>

                    <div className="space-y-4">
                        <div className="theme-card p-4">
                            <h2 className="mb-4 font-medium">Update status</h2>
                            <Form
                                {...updateStatus.form([slug, order.id])}
                                className="flex items-end gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid flex-1 gap-2">
                                            <Label htmlFor="status">
                                                Status
                                            </Label>
                                            <select
                                                id="status"
                                                name="status"
                                                defaultValue={order.status}
                                                className="rounded-md border bg-background px-3 py-2 text-sm"
                                            >
                                                {statuses.map((option) => (
                                                    <option
                                                        key={option.value}
                                                        value={option.value}
                                                    >
                                                        {option.label}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={errors.status}
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Update
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>

                        {order.outstanding > 0 ? (
                            <div className="theme-card p-4">
                                <h2 className="mb-4 font-medium">
                                    Record payment
                                </h2>
                                <Form
                                    {...storePayment.form([slug, order.id])}
                                    className="grid gap-3 md:grid-cols-2"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="method">
                                                    Method
                                                </Label>
                                                <select
                                                    id="method"
                                                    name="method"
                                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                                >
                                                    {paymentMethods.map(
                                                        (method) => (
                                                            <option
                                                                key={
                                                                    method.value
                                                                }
                                                                value={
                                                                    method.value
                                                                }
                                                            >
                                                                {method.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="amount">
                                                    Amount
                                                </Label>
                                                <Input
                                                    id="amount"
                                                    name="amount"
                                                    type="number"
                                                    min="0.01"
                                                    step="0.01"
                                                    defaultValue={
                                                        order.outstanding || ''
                                                    }
                                                    required
                                                />
                                                <InputError
                                                    message={errors.amount}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="reference">
                                                    Reference (optional)
                                                </Label>
                                                <Input
                                                    id="reference"
                                                    name="reference"
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="booking_id">
                                                    Checked-in booking (room
                                                    charge)
                                                </Label>
                                                <select
                                                    id="booking_id"
                                                    name="booking_id"
                                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                                    defaultValue=""
                                                >
                                                    <option value="">
                                                        Select booking
                                                    </option>
                                                    {bookings.map((booking) => (
                                                        <option
                                                            key={booking.id}
                                                            value={booking.id}
                                                        >
                                                            {booking.label}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError
                                                    message={errors.booking_id}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="wallet_id">
                                                    Wallet (wallet payment)
                                                </Label>
                                                <select
                                                    id="wallet_id"
                                                    name="wallet_id"
                                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                                    defaultValue=""
                                                >
                                                    <option value="">
                                                        Auto-detect from guest
                                                    </option>
                                                    {wallets.map((wallet) => (
                                                        <option
                                                            key={wallet.id}
                                                            value={wallet.id}
                                                        >
                                                            {wallet.label}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError
                                                    message={errors.wallet_id}
                                                />
                                            </div>
                                            <div className="flex items-end md:col-span-2">
                                                <Button
                                                    type="submit"
                                                    disabled={processing}
                                                    className="w-full"
                                                >
                                                    Record payment
                                                </Button>
                                            </div>
                                        </>
                                    )}
                                </Form>
                            </div>
                        ) : (
                            <div className="theme-card p-4">
                                <h2 className="mb-2 font-medium">Payment</h2>
                                <p className="text-sm text-muted-foreground">
                                    This order is fully paid.
                                </p>
                            </div>
                        )}
                    </div>
                </div>

                <div className="theme-card p-4">
                    <h2 className="mb-4 font-medium">Payments</h2>
                    <table className="w-full text-sm">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="py-2">Method</th>
                                <th className="py-2">Reference</th>
                                <th className="py-2">Received by</th>
                                <th className="py-2 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {[...order.payments, ...order.onlinePayments]
                                .length === 0 ? (
                                <tr>
                                    <td
                                        className="py-6 text-center text-muted-foreground"
                                        colSpan={4}
                                    >
                                        No payments recorded.
                                    </td>
                                </tr>
                            ) : (
                                [
                                    ...order.payments,
                                    ...order.onlinePayments,
                                ].map((payment) => (
                                    <tr
                                        key={`${payment.method}-${payment.id}`}
                                        className="border-t"
                                    >
                                        <td className="py-2 capitalize">
                                            {payment.method}
                                        </td>
                                        <td className="py-2 text-muted-foreground">
                                            {payment.reference ?? '—'}
                                        </td>
                                        <td className="py-2">
                                            {payment.receiver ?? '—'}
                                        </td>
                                        <td className="py-2 text-right">
                                            {money(payment.amount)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

function Card({ label, value }: { label: string; value: string }) {
    return <StatCard label={label} value={value} />;
}

function Line({
    label,
    value,
    bold = false,
}: {
    label: string;
    value: number;
    bold?: boolean;
}) {
    return (
        <div
            className={`flex justify-between ${bold ? 'font-medium' : 'text-muted-foreground'}`}
        >
            <span>{label}</span>
            <span>{money(value)}</span>
        </div>
    );
}

OrderShow.layout = (props: {
    currentTeam?: { slug: string } | null;
    order?: Order;
}) => ({
    breadcrumbs: [
        {
            title: 'Orders',
            href: props.currentTeam ? orders.url(props.currentTeam.slug) : '/',
        },
        { title: props.order?.number ?? 'Order' },
    ],
});
