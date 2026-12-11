import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    cancel,
    checkIn,
    checkOut,
    folio,
    index as bookings,
    noShow,
    update,
} from '@/routes/admin/bookings';
import { store as storeCharge } from '@/routes/admin/bookings/charges';
import { store as storePayment } from '@/routes/admin/bookings/payments';
import { show as guestShow } from '@/routes/admin/guests';
import { refund } from '@/routes/admin/payments';

type Charge = {
    id: number;
    description: string;
    amount: number;
    source: string | null;
    postedBy: string | null;
    createdAt: string | null;
};
type Refund = {
    id: number;
    amount: number;
    reason: string;
    status: string;
    destination: string;
    createdAt: string | null;
};
type Payment = {
    id: number;
    reference: string;
    provider: string;
    providerLabel: string;
    status: string;
    statusLabel: string;
    amount: number;
    paidAt: string | null;
    refunded: number;
    refundable: boolean;
    refundToWallet: boolean;
    refunds: Refund[];
};
type RoomOption = { value: number; label: string; status: string };
type Booking = {
    id: number;
    reference: string;
    status: string;
    statusLabel: string;
    sourceLabel: string | null;
    checkIn: string | null;
    checkOut: string | null;
    adults: number;
    children: number;
    roomNumber: string | null;
    roomType: string | null;
    roomId?: number;
    guestId: number | null;
    guestName: string;
    guestEmail: string | null;
    guestPhone: string | null;
    total: number;
    depositPaid: number;
    outstanding: number;
    notes: string | null;
    internalNotes: string | null;
    checkedInAt: string | null;
    checkedOutAt: string | null;
    cancelledAt: string | null;
    charges: Charge[];
    payments: Payment[];
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);
}

type PaymentRow = { method: string; amount: string };

export default function BookingShow({
    booking,
    rooms = [],
}: {
    booking: Booking;
    rooms?: RoomOption[];
}) {
    const slug = useCurrentTeamSlug();
    const canEdit = !['cancelled', 'no_show', 'checked_out'].includes(
        booking.status,
    );
    const [paymentRows, setPaymentRows] = useState<PaymentRow[]>([
        { method: 'cash', amount: '' },
    ]);

    const paymentTotal = useMemo(
        () =>
            paymentRows.reduce(
                (sum, row) => sum + (Number(row.amount) || 0),
                0,
            ),
        [paymentRows],
    );
    const remainingAfterRows = Math.max(0, booking.outstanding - paymentTotal);

    const setRow = (index: number, patch: Partial<PaymentRow>) => {
        setPaymentRows((rows) =>
            rows.map((row, i) => (i === index ? { ...row, ...patch } : row)),
        );
    };
    const addRow = () =>
        setPaymentRows((rows) => [
            ...rows,
            { method: 'cash', amount: remainingAfterRows.toFixed(2) },
        ]);
    const removeRow = (index: number) =>
        setPaymentRows((rows) => rows.filter((_, i) => i !== index));

    return (
        <>
            <Head title={`Booking ${booking.reference}`} />
            <div className="space-y-6 p-4">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={bookings.url(slug)}>
                        <ArrowLeft className="mr-2 h-4 w-4" />
                        Bookings
                    </Link>
                </Button>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={booking.reference}
                        description={`${booking.guestName} · ${booking.roomType ?? 'Room'} ${booking.roomNumber ?? ''}`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={folio.url([slug, booking.id])}>
                                Print folio
                            </Link>
                        </Button>
                        {booking.guestId ? (
                            <Button asChild variant="ghost">
                                <Link
                                    href={guestShow.url([
                                        slug,
                                        booking.guestId,
                                    ])}
                                >
                                    Guest profile
                                </Link>
                            </Button>
                        ) : null}
                        <Badge
                            variant={
                                booking.status === 'cancelled'
                                    ? 'secondary'
                                    : 'default'
                            }
                        >
                            {booking.statusLabel}
                        </Badge>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    {booking.status === 'confirmed' && (
                        <Form {...checkIn.form([slug, booking.id])}>
                            {({ processing }) => (
                                <Button disabled={processing}>Check in</Button>
                            )}
                        </Form>
                    )}
                    {booking.status === 'checked_in' && (
                        <Form {...checkOut.form([slug, booking.id])}>
                            {({ processing }) => (
                                <Button disabled={processing}>Check out</Button>
                            )}
                        </Form>
                    )}
                    {['pending', 'confirmed'].includes(booking.status) && (
                        <Form {...noShow.form([slug, booking.id])}>
                            {({ processing }) => (
                                <Button variant="outline" disabled={processing}>
                                    Mark no-show
                                </Button>
                            )}
                        </Form>
                    )}
                    {!['cancelled', 'no_show', 'checked_out'].includes(
                        booking.status,
                    ) &&
                        booking.outstanding > 0 && (
                            <Form
                                method="post"
                                action={`/${slug}/bookings/${booking.id}/payment-link`}
                            >
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Send payment link
                                    </Button>
                                )}
                            </Form>
                        )}
                    {!['cancelled', 'no_show', 'checked_out'].includes(
                        booking.status,
                    ) && (
                        <Form {...cancel.form([slug, booking.id])}>
                            {({ processing }) => (
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Cancel booking
                                </Button>
                            )}
                        </Form>
                    )}
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label="Total" value={money(booking.total)} />
                    <StatCard label="Paid" value={money(booking.depositPaid)} />
                    <StatCard
                        label="Outstanding"
                        value={money(booking.outstanding)}
                    />
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="theme-card space-y-2 p-4 text-sm">
                        <p>
                            <span className="text-muted-foreground">
                                Guest:
                            </span>{' '}
                            {booking.guestName}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Email:
                            </span>{' '}
                            {booking.guestEmail ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Phone:
                            </span>{' '}
                            {booking.guestPhone ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Source:
                            </span>{' '}
                            {booking.sourceLabel ?? '—'}
                        </p>
                    </div>
                    <div className="theme-card space-y-2 p-4 text-sm">
                        <p>
                            <span className="text-muted-foreground">
                                Check-in:
                            </span>{' '}
                            {booking.checkIn}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Check-out:
                            </span>{' '}
                            {booking.checkOut}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Guests:
                            </span>{' '}
                            {booking.adults} adults, {booking.children} children
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Checked in:
                            </span>{' '}
                            {booking.checkedInAt ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Checked out:
                            </span>{' '}
                            {booking.checkedOutAt ?? '—'}
                        </p>
                    </div>
                </div>

                {canEdit && (
                    <div className="theme-card p-4">
                        <h2 className="mb-4 font-medium">Edit booking</h2>
                        <Form
                            {...update.form([slug, booking.id])}
                            className="grid gap-4 md:grid-cols-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="room_id">Room</Label>
                                        <select
                                            id="room_id"
                                            name="room_id"
                                            defaultValue={booking.roomId ?? ''}
                                            className="rounded-md border bg-background px-3 py-2 text-sm"
                                        >
                                            {rooms.map((room) => (
                                                <option
                                                    key={room.value}
                                                    value={room.value}
                                                >
                                                    {room.label} ({room.status})
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.room_id} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="check_in">
                                            Check-in
                                        </Label>
                                        <Input
                                            id="check_in"
                                            name="check_in"
                                            type="date"
                                            defaultValue={booking.checkIn ?? ''}
                                        />
                                        <InputError message={errors.check_in} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="check_out">
                                            Check-out
                                        </Label>
                                        <Input
                                            id="check_out"
                                            name="check_out"
                                            type="date"
                                            defaultValue={
                                                booking.checkOut ?? ''
                                            }
                                        />
                                        <InputError
                                            message={errors.check_out}
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Extending checkout adds room charges
                                            for the extra nights to the guest
                                            folio.
                                        </p>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="adults">Adults</Label>
                                        <Input
                                            id="adults"
                                            name="adults"
                                            type="number"
                                            min="1"
                                            defaultValue={booking.adults}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="children">
                                            Children
                                        </Label>
                                        <Input
                                            id="children"
                                            name="children"
                                            type="number"
                                            min="0"
                                            defaultValue={booking.children}
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="notes">
                                            Guest notes
                                        </Label>
                                        <Textarea
                                            id="notes"
                                            name="notes"
                                            defaultValue={booking.notes ?? ''}
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="internal_notes">
                                            Internal notes
                                        </Label>
                                        <Textarea
                                            id="internal_notes"
                                            name="internal_notes"
                                            defaultValue={
                                                booking.internalNotes ?? ''
                                            }
                                        />
                                    </div>
                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Save changes
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </div>
                )}

                <div className="theme-table-wrap">
                    <div className="border-b px-4 py-3 font-medium">
                        Folio charges
                    </div>
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2">Description</th>
                                <th className="px-4 py-2">Source</th>
                                <th className="px-4 py-2 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {booking.charges.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-6 text-center text-muted-foreground"
                                        colSpan={3}
                                    >
                                        No charges.
                                    </td>
                                </tr>
                            ) : (
                                booking.charges.map((charge) => (
                                    <tr key={charge.id} className="border-t">
                                        <td className="px-4 py-2">
                                            {charge.description}
                                        </td>
                                        <td className="px-4 py-2 text-muted-foreground">
                                            {charge.source ?? '—'}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {money(charge.amount)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                    <div className="border-t p-4">
                        <Form
                            {...storeCharge.form([slug, booking.id])}
                            className="grid gap-3 md:grid-cols-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="description">
                                            Description
                                        </Label>
                                        <Input
                                            id="description"
                                            name="description"
                                            required
                                        />
                                        <InputError
                                            message={errors.description}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="amount">Amount</Label>
                                        <Input
                                            id="amount"
                                            name="amount"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            required
                                        />
                                        <InputError message={errors.amount} />
                                    </div>
                                    <div className="flex items-end">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="w-full"
                                        >
                                            Add charge
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </div>
                </div>

                <div className="theme-table-wrap">
                    <div className="border-b px-4 py-3 font-medium">
                        Folio payments
                    </div>
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2">Reference</th>
                                <th className="px-4 py-2">Method</th>
                                <th className="px-4 py-2">Status</th>
                                <th className="px-4 py-2 text-right">Amount</th>
                                <th className="px-4 py-2 text-right">
                                    Refunded
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {(booking.payments ?? []).length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-6 text-center text-muted-foreground"
                                        colSpan={5}
                                    >
                                        No payments recorded.
                                    </td>
                                </tr>
                            ) : (
                                (booking.payments ?? []).map((payment) => (
                                    <tr
                                        key={payment.id}
                                        className="border-t align-top"
                                    >
                                        <td className="px-4 py-2">
                                            {payment.reference}
                                            <span className="block text-xs text-muted-foreground">
                                                {payment.paidAt}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2">
                                            {payment.providerLabel}
                                        </td>
                                        <td className="px-4 py-2">
                                            {payment.statusLabel}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {money(payment.amount)}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {money(payment.refunded)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                    <div className="space-y-4 border-t p-4">
                        {booking.outstanding > 0 ? (
                            <Form
                                {...storePayment.form([slug, booking.id])}
                                className="space-y-3"
                                options={{ preserveScroll: true }}
                                onSuccess={() =>
                                    setPaymentRows([
                                        { method: 'cash', amount: '' },
                                    ])
                                }
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="text-sm font-medium">
                                                    Record payment
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    Add one or more payment
                                                    methods. Totals are applied
                                                    to the folio balance.
                                                </p>
                                            </div>
                                            <p className="text-sm text-muted-foreground">
                                                Outstanding:{' '}
                                                <span className="font-medium text-foreground">
                                                    {money(booking.outstanding)}
                                                </span>
                                            </p>
                                        </div>

                                        <div className="overflow-x-auto rounded-md border">
                                            <table className="w-full text-sm">
                                                <thead className="bg-muted/50 text-left">
                                                    <tr>
                                                        <th className="px-3 py-2 font-medium">
                                                            Method
                                                        </th>
                                                        <th className="px-3 py-2 font-medium">
                                                            Amount
                                                        </th>
                                                        <th className="w-16 px-3 py-2" />
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {paymentRows.map(
                                                        (row, index) => (
                                                            <tr
                                                                key={index}
                                                                className="border-t"
                                                            >
                                                                <td className="px-3 py-2">
                                                                    <select
                                                                        name={`payments[${index}][provider]`}
                                                                        value={
                                                                            row.method
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setRow(
                                                                                index,
                                                                                {
                                                                                    method: e
                                                                                        .target
                                                                                        .value,
                                                                                },
                                                                            )
                                                                        }
                                                                        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                                    >
                                                                        <option value="cash">
                                                                            Cash
                                                                        </option>
                                                                        <option value="pos">
                                                                            POS
                                                                            card
                                                                        </option>
                                                                        <option value="bank_transfer">
                                                                            Bank
                                                                            transfer
                                                                        </option>
                                                                        <option value="wallet">
                                                                            Guest
                                                                            wallet
                                                                        </option>
                                                                        <option value="other">
                                                                            Other
                                                                        </option>
                                                                    </select>
                                                                    <InputError
                                                                        message={
                                                                            (
                                                                                errors as Record<
                                                                                    string,
                                                                                    string
                                                                                >
                                                                            )[
                                                                                `payments.${index}.provider`
                                                                            ]
                                                                        }
                                                                    />
                                                                </td>
                                                                <td className="px-3 py-2">
                                                                    <Input
                                                                        name={`payments[${index}][amount]`}
                                                                        type="number"
                                                                        min="0.01"
                                                                        max={
                                                                            booking.outstanding
                                                                        }
                                                                        step="0.01"
                                                                        value={
                                                                            row.amount
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setRow(
                                                                                index,
                                                                                {
                                                                                    amount: e
                                                                                        .target
                                                                                        .value,
                                                                                },
                                                                            )
                                                                        }
                                                                        placeholder="0.00"
                                                                        required
                                                                    />
                                                                    <InputError
                                                                        message={
                                                                            (
                                                                                errors as Record<
                                                                                    string,
                                                                                    string
                                                                                >
                                                                            )[
                                                                                `payments.${index}.amount`
                                                                            ]
                                                                        }
                                                                    />
                                                                </td>
                                                                <td className="px-3 py-2 text-right">
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        onClick={() =>
                                                                            removeRow(
                                                                                index,
                                                                            )
                                                                        }
                                                                        disabled={
                                                                            paymentRows.length ===
                                                                            1
                                                                        }
                                                                        aria-label="Remove payment row"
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

                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={addRow}
                                            >
                                                <Plus className="mr-2 size-4" />
                                                Add payment method
                                            </Button>
                                            <div className="text-sm text-muted-foreground">
                                                Total:{' '}
                                                <span className="font-medium text-foreground">
                                                    {money(paymentTotal)}
                                                </span>
                                                <span className="mx-2">·</span>
                                                Remaining:{' '}
                                                <span
                                                    className={
                                                        remainingAfterRows >
                                                        0.01
                                                            ? 'font-medium text-foreground'
                                                            : 'font-medium text-emerald-600'
                                                    }
                                                >
                                                    {money(remainingAfterRows)}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                Record payment
                                                {paymentRows.length > 1
                                                    ? 's'
                                                    : ''}
                                            </Button>
                                            <InputError
                                                message={errors.payment}
                                            />
                                        </div>
                                    </>
                                )}
                            </Form>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                This booking is fully paid.
                            </p>
                        )}

                        {(booking.payments ?? [])
                            .filter((payment) => payment.refundable)
                            .map((payment) => (
                                <Form
                                    key={payment.id}
                                    {...refund.form([slug, payment.reference])}
                                    className="grid gap-3 rounded-md bg-muted/40 p-3 md:grid-cols-4"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <p className="text-sm md:col-span-4">
                                                Refund {payment.reference}{' '}
                                                (available{' '}
                                                {money(
                                                    payment.amount -
                                                        payment.refunded,
                                                )}
                                                )
                                            </p>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`amount-${payment.id}`}
                                                >
                                                    Amount
                                                </Label>
                                                <Input
                                                    id={`amount-${payment.id}`}
                                                    name="amount"
                                                    type="number"
                                                    min="0.01"
                                                    step="0.01"
                                                    defaultValue={
                                                        payment.amount -
                                                        payment.refunded
                                                    }
                                                    required
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`destination-${payment.id}`}
                                                >
                                                    Destination
                                                </Label>
                                                <select
                                                    id={`destination-${payment.id}`}
                                                    name="destination"
                                                    defaultValue={
                                                        payment.refundToWallet
                                                            ? 'wallet'
                                                            : 'original'
                                                    }
                                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                                >
                                                    {!payment.refundToWallet ? (
                                                        <option value="original">
                                                            Original method
                                                        </option>
                                                    ) : null}
                                                    <option value="wallet">
                                                        Guest wallet
                                                    </option>
                                                </select>
                                            </div>
                                            <div className="grid gap-2 md:col-span-2">
                                                <Label
                                                    htmlFor={`reason-${payment.id}`}
                                                >
                                                    Reason
                                                </Label>
                                                <Input
                                                    id={`reason-${payment.id}`}
                                                    name="reason"
                                                    required
                                                />
                                            </div>
                                            <div className="md:col-span-4">
                                                <Button
                                                    type="submit"
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    Issue refund
                                                </Button>
                                                <InputError
                                                    message={errors.refund}
                                                />
                                            </div>
                                        </>
                                    )}
                                </Form>
                            ))}
                    </div>
                </div>
            </div>
        </>
    );
}

BookingShow.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Bookings',
            href: bookings.url(props.currentTeam?.slug ?? ''),
        },
        { title: 'Booking detail' },
    ],
});
