import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/public/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '@/layouts/public/layout';

type OrderData = {
    number: string;
    status: string;
    statusLabel: string;
    typeLabel: string;
    table: string | null;
    subtotal: number;
    discount: number;
    tax: number;
    serviceCharge: number;
    total: number;
    paid: number;
    outstanding: number;
    notes: string | null;
    createdAt: string | null;
    items: Array<{
        name: string;
        quantity: number;
        unitPrice: number;
        notes: string | null;
        total: number;
    }>;
    payments?: Array<{
        provider: string;
        amount: number;
        statusLabel: string;
        reference: string;
        paidAt: string | null;
    }>;
};

type Props = {
    order: OrderData;
    hotelSlug: string;
    providers: Array<{ value: string; label: string }>;
    wallet: { balance: number; currency: string; maxAmount: number } | null;
};

const STEPS = ['pending', 'preparing', 'ready', 'served/delivered'];

export default function OrderShow({
    order,
    hotelSlug,
    providers,
    wallet,
}: Props) {
    const hotel = usePage().props.hotel!;
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [walletAmount, setWalletAmount] = useState(
        wallet ? String(wallet.maxAmount) : '',
    );
    const [provider, setProvider] = useState(providers[0]?.value ?? 'paystack');

    useEffect(() => {
        const timer = window.setInterval(() => {
            if (!['served', 'delivered', 'cancelled'].includes(order.status)) {
                router.reload({ only: ['order', 'wallet', 'providers'] });
            }
        }, 15000);

        return () => window.clearInterval(timer);
    }, [order.status]);

    const stepIndex =
        order.status === 'ready'
            ? 2
            : order.status === 'preparing'
              ? 1
              : order.status === 'served' || order.status === 'delivered'
                ? 3
                : 0;

    const payOnline = () => {
        router.post(`/h/${hotelSlug}/my-orders/${order.number}/pay`, {
            provider,
        });
    };

    const payWallet = (event: React.FormEvent) => {
        event.preventDefault();
        router.post(`/h/${hotelSlug}/my-orders/${order.number}/pay-wallet`, {
            amount: walletAmount,
        });
    };

    return (
        <PublicLayout title={`Order ${order.number}`}>
            <Head title={`Order ${order.number}`} />
            <div className="mx-auto max-w-3xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Restaurant order"
                    title={`Order ${order.number}`}
                    description={`${order.typeLabel}${order.table ? ` · ${order.table}` : ''} · placed ${order.createdAt ?? ''}`}
                />

                <div className="mt-6 flex items-center gap-3">
                    <Badge>{order.statusLabel}</Badge>
                    {order.status === 'cancelled' ? (
                        <span className="text-sm text-muted-foreground">
                            This order was cancelled.
                        </span>
                    ) : (
                        <span className="text-sm text-muted-foreground">
                            This page refreshes automatically while your order
                            is being prepared.
                        </span>
                    )}
                </div>

                {order.status !== 'cancelled' ? (
                    <ol className="mt-8 flex flex-wrap gap-2">
                        {STEPS.map((step, index) => (
                            <li
                                key={step}
                                className={`rounded-full border px-3 py-1.5 text-xs font-medium capitalize ${
                                    index <= stepIndex
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground'
                                }`}
                            >
                                {step}
                            </li>
                        ))}
                    </ol>
                ) : null}

                <section className="mt-8 rounded-xl border bg-card p-5">
                    <h2 className="font-semibold">Items</h2>
                    <ul className="mt-3 divide-y text-sm">
                        {order.items.map((item, index) => (
                            <li
                                key={index}
                                className="flex justify-between py-2"
                            >
                                <span>
                                    {item.quantity} × {item.name}
                                    {item.notes ? (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            ({item.notes})
                                        </span>
                                    ) : null}
                                </span>
                                <span>
                                    {item.total.toFixed(2)} {hotel.currency}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <dl className="mt-4 space-y-1 text-sm">
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Subtotal</dt>
                            <dd>{order.subtotal.toFixed(2)}</dd>
                        </div>
                        {order.discount > 0 ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Discount
                                </dt>
                                <dd>−{order.discount.toFixed(2)}</dd>
                            </div>
                        ) : null}
                        {order.tax > 0 ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">Tax</dt>
                                <dd>{order.tax.toFixed(2)}</dd>
                            </div>
                        ) : null}
                        {order.serviceCharge > 0 ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Service charge
                                </dt>
                                <dd>{order.serviceCharge.toFixed(2)}</dd>
                            </div>
                        ) : null}
                        <div className="flex justify-between font-semibold">
                            <dt>Total</dt>
                            <dd>
                                {order.total.toFixed(2)} {hotel.currency}
                            </dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Paid</dt>
                            <dd>{order.paid.toFixed(2)}</dd>
                        </div>
                        <div className="flex justify-between font-medium">
                            <dt>Outstanding</dt>
                            <dd>
                                {order.outstanding.toFixed(2)} {hotel.currency}
                            </dd>
                        </div>
                    </dl>
                    {order.notes ? (
                        <p className="mt-3 text-sm text-muted-foreground">
                            Notes: {order.notes}
                        </p>
                    ) : null}
                </section>

                {order.payments && order.payments.length > 0 ? (
                    <section className="mt-6 rounded-xl border bg-card p-5">
                        <h2 className="font-semibold">Payments</h2>
                        <ul className="mt-3 divide-y text-sm">
                            {order.payments.map((payment) => (
                                <li
                                    key={payment.reference}
                                    className="flex justify-between py-2"
                                >
                                    <span>
                                        {payment.provider} ·{' '}
                                        {payment.statusLabel}
                                        <span className="block text-xs text-muted-foreground">
                                            {payment.reference}
                                            {payment.paidAt
                                                ? ` · ${payment.paidAt}`
                                                : ''}
                                        </span>
                                    </span>
                                    <span>{payment.amount.toFixed(2)}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                ) : null}

                {order.outstanding > 0.01 && order.status !== 'cancelled' ? (
                    <section className="mt-6 space-y-5 rounded-xl border bg-card p-5">
                        <h2 className="font-semibold">Pay the balance</h2>

                        {providers.length > 0 ? (
                            <div className="flex flex-wrap items-end gap-2">
                                <div>
                                    <Label htmlFor="provider">Pay online</Label>
                                    <select
                                        id="provider"
                                        value={provider}
                                        onChange={(event) =>
                                            setProvider(event.target.value)
                                        }
                                        className="mt-1 rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        {providers.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Button type="button" onClick={payOnline}>
                                    Pay {order.outstanding.toFixed(2)}{' '}
                                    {hotel.currency} online
                                </Button>
                                <InputError message={errors.payment} />
                            </div>
                        ) : null}

                        {wallet ? (
                            <form
                                onSubmit={payWallet}
                                className="flex flex-wrap items-end gap-2"
                            >
                                <div>
                                    <Label htmlFor="wallet_amount">
                                        Pay with wallet (balance{' '}
                                        {wallet.balance.toFixed(2)})
                                    </Label>
                                    <Input
                                        id="wallet_amount"
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        max={wallet.maxAmount}
                                        value={walletAmount}
                                        onChange={(event) =>
                                            setWalletAmount(event.target.value)
                                        }
                                        className="mt-1 w-48"
                                    />
                                </div>
                                <Button type="submit" variant="outline">
                                    Pay from wallet
                                </Button>
                                <InputError message={errors.wallet} />
                            </form>
                        ) : null}

                        <p className="text-sm text-muted-foreground">
                            You can also pay at the hotel when your order is
                            handed over, or charge it to your room from the
                            restaurant desk.
                        </p>
                    </section>
                ) : null}

                <div className="mt-8 flex gap-3">
                    <Button variant="outline" asChild>
                        <Link href={`/h/${hotelSlug}/menu`}>Back to menu</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={`/h/${hotelSlug}/my-orders`}>
                            My orders
                        </Link>
                    </Button>
                </div>
            </div>
        </PublicLayout>
    );
}
