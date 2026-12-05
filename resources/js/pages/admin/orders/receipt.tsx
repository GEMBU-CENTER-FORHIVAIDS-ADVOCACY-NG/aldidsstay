import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { index as orders, show as orderShow } from '@/routes/admin/orders';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';

type Item = {
    name: string;
    quantity: number;
    unitPrice: number;
    total: number;
};
type Payment = { method: string; amount: number; reference: string | null };
type Order = {
    id: number;
    number: string;
    typeLabel: string;
    channelLabel: string;
    table: string | null;
    guestName: string | null;
    room: string | null;
    subtotal: number;
    discount: number;
    tax: number;
    serviceCharge: number;
    total: number;
    paid: number;
    outstanding: number;
    items: Item[];
    payments: Payment[];
    onlinePayments: Payment[];
};
type Props = {
    order: Order;
    hotel: { name: string; address: string | null; phone: string | null };
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function OrderReceipt({ order, hotel }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title={`Receipt ${order.number}`} />
            <div className="mx-auto max-w-sm space-y-4 p-4 print:p-0">
                <div className="flex justify-between gap-2 print:hidden">
                    <Button asChild variant="ghost" size="icon">
                        <Link href={orderShow.url([slug, order.id])}>
                            <ArrowLeft className="size-4" />
                        </Link>
                    </Button>
                    <div className="flex gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href={orders.url(slug)}>Orders</Link>
                        </Button>
                        <Button size="sm" onClick={() => window.print()}>
                            <Printer className="mr-2 size-4" />
                            Print
                        </Button>
                    </div>
                </div>

                <div className="border p-4 font-mono text-sm">
                    <div className="text-center">
                        <h1 className="text-lg font-bold uppercase">
                            {hotel.name}
                        </h1>
                        {hotel.address && (
                            <p className="text-xs">{hotel.address}</p>
                        )}
                        {hotel.phone && (
                            <p className="text-xs">{hotel.phone}</p>
                        )}
                    </div>

                    <div className="my-4 border-y border-dashed py-2 text-xs">
                        <div className="flex justify-between">
                            <span>Order</span>
                            <span>{order.number}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Type</span>
                            <span>{order.typeLabel}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Channel</span>
                            <span>{order.channelLabel}</span>
                        </div>
                        {order.table && (
                            <div className="flex justify-between">
                                <span>Table</span>
                                <span>{order.table}</span>
                            </div>
                        )}
                        {order.room && (
                            <div className="flex justify-between">
                                <span>Room</span>
                                <span>{order.room}</span>
                            </div>
                        )}
                        {order.guestName && (
                            <div className="flex justify-between">
                                <span>Guest</span>
                                <span>{order.guestName}</span>
                            </div>
                        )}
                    </div>

                    <table className="w-full text-xs">
                        <thead>
                            <tr className="border-b text-left">
                                <th className="py-1">Item</th>
                                <th className="py-1 text-right">Qty</th>
                                <th className="py-1 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {order.items.map((item, index) => (
                                <tr
                                    key={index}
                                    className="border-b border-dashed"
                                >
                                    <td className="py-1">{item.name}</td>
                                    <td className="py-1 text-right">
                                        {item.quantity}
                                    </td>
                                    <td className="py-1 text-right">
                                        {money(item.total)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    <div className="mt-3 space-y-1 text-xs">
                        <div className="flex justify-between">
                            <span>Subtotal</span>
                            <span>{money(order.subtotal)}</span>
                        </div>
                        {order.discount > 0 && (
                            <div className="flex justify-between">
                                <span>Discount</span>
                                <span>-{money(order.discount)}</span>
                            </div>
                        )}
                        <div className="flex justify-between">
                            <span>Tax</span>
                            <span>{money(order.tax)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Service charge</span>
                            <span>{money(order.serviceCharge)}</span>
                        </div>
                        <div className="flex justify-between border-t pt-1 text-sm font-bold">
                            <span>Total</span>
                            <span>{money(order.total)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Paid</span>
                            <span>{money(order.paid)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Balance</span>
                            <span>{money(order.outstanding)}</span>
                        </div>
                    </div>

                    {[...order.payments, ...order.onlinePayments].length >
                        0 && (
                        <div className="mt-4 border-t border-dashed pt-2 text-xs">
                            <p className="mb-1 font-semibold">Payments</p>
                            {[...order.payments, ...order.onlinePayments].map(
                                (payment, index) => (
                                    <div
                                        key={index}
                                        className="flex justify-between"
                                    >
                                        <span className="capitalize">
                                            {payment.method}
                                            {payment.reference
                                                ? ` · ${payment.reference}`
                                                : ''}
                                        </span>
                                        <span>{money(payment.amount)}</span>
                                    </div>
                                ),
                            )}
                        </div>
                    )}

                    <p className="mt-6 text-center text-xs">
                        Thank you for your patronage
                    </p>
                </div>
            </div>
        </>
    );
}
