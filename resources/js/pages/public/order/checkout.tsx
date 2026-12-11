import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { useCart } from '@/components/public/cart';
import { formatMoney } from '@/components/public/room-card';
import { EmptyState } from '@/components/public/empty-state';
import { PageHeader } from '@/components/public/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '@/layouts/public/layout';

type TableOption = {
    id: number;
    name: string;
    capacity: number;
    location: string | null;
};

type Props = {
    tables: TableOption[];
    providers: Array<{ value: string; label: string }>;
    walletEnabled: boolean;
    walletBalance: number;
    checkedInBookings: Array<{ reference: string; roomNumber: string }>;
    prefill: { name: string; email: string; phone: string };
};

function CheckoutContent({
    tables,
    providers,
    walletEnabled,
    walletBalance,
    checkedInBookings,
    prefill,
}: Props) {
    const hotel = usePage().props.hotel!;
    const cart = useCart();
    const [type, setType] = useState('takeaway');
    const [paymentMethod, setPaymentMethod] = useState('pay_at_hotel');
    const [walletAmount, setWalletAmount] = useState('');

    const form = useForm({
        type: 'takeaway',
        restaurant_table_id: '',
        booking_reference: checkedInBookings[0]?.reference ?? '',
        contact_name: prefill.name,
        contact_phone: prefill.phone,
        contact_email: prefill.email,
        notes: '',
        payment_method: 'pay_at_hotel',
        wallet_amount: '',
        items: cart.items.map((item) => ({
            menu_item_id: item.menuItemId,
            quantity: item.quantity,
            notes: item.notes,
        })),
    });

    const errors = form.errors as Record<string, string>;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            type,
            payment_method: paymentMethod,
            items: cart.items.map((item) => ({
                menu_item_id: item.menuItemId,
                quantity: item.quantity,
                notes: item.notes,
            })),
            wallet_amount:
                paymentMethod === 'wallet' && walletAmount.trim()
                    ? walletAmount
                    : undefined,
            restaurant_table_id:
                type === 'dine_in' ? data.restaurant_table_id : undefined,
            booking_reference:
                type === 'room_service' ? data.booking_reference : undefined,
        }));
        const snapshot = cart.items;
        form.post(`/h/${hotel.slug}/orders`, {
            // Clear before the request: onSuccess fires after Inertia has
            // swapped in the next page (whose provider re-reads the basket
            // from localStorage), which would resurrect the ordered items.
            onBefore: () => {
                cart.clear();
                return true;
            },
            onSuccess: () => cart.clear(),
            onError: () => cart.restoreItems(snapshot),
        });
    };

    return (
        <div className="mx-auto max-w-3xl px-4 py-16 sm:px-6 lg:px-8">
            <PageHeader
                eyebrow="Restaurant"
                title="Checkout"
                description="Review your basket, choose how you would like the order handled, and send it to the kitchen."
            />

            {cart.items.length === 0 ? (
                <div className="mt-12">
                    <EmptyState
                        title="Your basket is empty"
                        description="Add some dishes from the menu first."
                    />
                    <div className="mt-6 text-center">
                        <Button asChild>
                            <Link href={`/h/${hotel.slug}/menu`}>
                                Browse the menu
                            </Link>
                        </Button>
                    </div>
                </div>
            ) : (
                <form onSubmit={submit} className="mt-10 space-y-8">
                    <section className="rounded-xl border bg-card p-5">
                        <h2 className="font-semibold">Your items</h2>
                        <ul className="mt-3 divide-y text-sm">
                            {cart.items.map((item) => (
                                <li
                                    key={item.menuItemId}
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
                                    <span className="font-medium">
                                        {formatMoney(
                                            item.price * item.quantity,
                                            hotel.currency,
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="mt-3 text-right text-sm text-muted-foreground">
                            Subtotal before tax and service charge:{' '}
                            <span className="font-semibold text-foreground">
                                {formatMoney(cart.subtotal, hotel.currency)}
                            </span>
                        </p>
                        <InputError message={errors.items} />
                    </section>

                    <section className="space-y-4 rounded-xl border bg-card p-5">
                        <h2 className="font-semibold">Order details</h2>
                        <div>
                            <Label htmlFor="type">Order type</Label>
                            <select
                                id="type"
                                value={type}
                                onChange={(event) =>
                                    setType(event.target.value)
                                }
                                className="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="takeaway">Takeaway</option>
                                <option value="dine_in">Dine in</option>
                                <option value="room_service">
                                    Room service
                                </option>
                            </select>
                            <InputError message={errors.type} />
                        </div>

                        {type === 'dine_in' ? (
                            <div>
                                <Label htmlFor="table">Table</Label>
                                <select
                                    id="table"
                                    value={form.data.restaurant_table_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'restaurant_table_id',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">Choose a table</option>
                                    {tables.map((table) => (
                                        <option key={table.id} value={table.id}>
                                            {table.name} · {table.capacity}{' '}
                                            seats
                                            {table.location
                                                ? ` · ${table.location}`
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={errors.restaurant_table_id}
                                />
                            </div>
                        ) : null}

                        {type === 'room_service' ? (
                            <div>
                                <Label htmlFor="booking_reference">
                                    Booking reference
                                </Label>
                                {checkedInBookings.length > 0 ? (
                                    <select
                                        id="booking_reference"
                                        value={form.data.booking_reference}
                                        onChange={(event) =>
                                            form.setData(
                                                'booking_reference',
                                                event.target.value,
                                            )
                                        }
                                        className="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        {checkedInBookings.map((booking) => (
                                            <option
                                                key={booking.reference}
                                                value={booking.reference}
                                            >
                                                {booking.reference} · Room{' '}
                                                {booking.roomNumber}
                                            </option>
                                        ))}
                                    </select>
                                ) : (
                                    <Input
                                        id="booking_reference"
                                        value={form.data.booking_reference}
                                        onChange={(event) =>
                                            form.setData(
                                                'booking_reference',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="HTL-…"
                                    />
                                )}
                                <InputError
                                    message={errors.booking_reference}
                                />
                            </div>
                        ) : null}

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="contact_name">Name</Label>
                                <Input
                                    id="contact_name"
                                    value={form.data.contact_name}
                                    onChange={(event) =>
                                        form.setData(
                                            'contact_name',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError message={errors.contact_name} />
                            </div>
                            <div>
                                <Label htmlFor="contact_phone">Phone</Label>
                                <Input
                                    id="contact_phone"
                                    value={form.data.contact_phone}
                                    onChange={(event) =>
                                        form.setData(
                                            'contact_phone',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.contact_phone} />
                            </div>
                        </div>
                        <div>
                            <Label htmlFor="contact_email">
                                Email for your confirmation
                            </Label>
                            <Input
                                id="contact_email"
                                type="email"
                                value={form.data.contact_email}
                                onChange={(event) =>
                                    form.setData(
                                        'contact_email',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={errors.contact_email} />
                        </div>
                        <div>
                            <Label htmlFor="notes">Notes for the kitchen</Label>
                            <Input
                                id="notes"
                                value={form.data.notes}
                                onChange={(event) =>
                                    form.setData('notes', event.target.value)
                                }
                                placeholder="Allergies, timing, special requests"
                            />
                            <InputError message={errors.notes} />
                        </div>
                    </section>

                    <section className="space-y-4 rounded-xl border bg-card p-5">
                        <h2 className="font-semibold">Payment</h2>
                        <div>
                            <Label htmlFor="payment_method">
                                How would you like to pay?
                            </Label>
                            <select
                                id="payment_method"
                                value={paymentMethod}
                                onChange={(event) =>
                                    setPaymentMethod(event.target.value)
                                }
                                className="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="pay_at_hotel">
                                    {type === 'room_service'
                                        ? 'Charge to my room'
                                        : 'Pay at the hotel'}
                                </option>
                                {walletEnabled ? (
                                    <option value="wallet">
                                        Pay with wallet (balance{' '}
                                        {walletBalance.toFixed(2)}{' '}
                                        {hotel.currency})
                                    </option>
                                ) : null}
                                {providers.map((provider) => (
                                    <option
                                        key={provider.value}
                                        value={provider.value}
                                    >
                                        Pay online with {provider.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.payment_method} />
                        </div>
                        {paymentMethod === 'wallet' ? (
                            <div>
                                <Label htmlFor="wallet_amount">
                                    Amount from wallet (leave blank for the full
                                    total)
                                </Label>
                                <Input
                                    id="wallet_amount"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    max={Math.min(walletBalance, cart.subtotal)}
                                    value={walletAmount}
                                    onChange={(event) =>
                                        setWalletAmount(event.target.value)
                                    }
                                />
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Any remainder can be paid at the hotel or
                                    online from your order page.
                                </p>
                                <InputError
                                    message={
                                        errors.wallet_amount ?? errors.wallet
                                    }
                                />
                            </div>
                        ) : null}
                    </section>

                    <Button
                        type="submit"
                        size="lg"
                        className="w-full"
                        disabled={form.processing}
                    >
                        Place order
                    </Button>
                </form>
            )}
        </div>
    );
}

export default function Checkout(props: Props) {
    return (
        <PublicLayout title="Checkout">
            <Head title="Order checkout" />
            <CheckoutContent {...props} />
        </PublicLayout>
    );
}
