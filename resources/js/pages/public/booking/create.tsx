import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, CheckCircle2, Users } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { formatMoney } from '@/components/public/room-card';
import { PageHeader } from '@/components/public/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import * as bookingRoute from '@/routes/public/booking';
import { rooms as roomsRoute } from '@/routes/public';
import type { PricingQuote } from '@/types';

type RoomOption = {
    id: number;
    name: string;
    slug: string;
    basePrice: number;
    capacity: number;
};
type RoomChoice = { id: number; number: string; floor: number | null };
type SelectedType = {
    id: number;
    name: string;
    slug: string;
    basePrice: number;
    capacity: number;
};

type Props = {
    roomTypes: RoomOption[];
    selectedRoomType: SelectedType | null;
    rooms: RoomChoice[];
    pricing: PricingQuote | null;
    dates: { check_in: string; check_out: string; capacity: number };
    currency: string;
};

export default function BookingCreate({
    roomTypes,
    selectedRoomType,
    rooms,
    pricing,
    dates,
    currency,
}: Props) {
    const hotel = usePage().props.hotel!;
    const user = usePage().props.auth.user;
    const [search, setSearch] = useState({
        check_in: dates.check_in,
        check_out: dates.check_out,
        capacity: String(dates.capacity),
        room: selectedRoomType?.slug ?? '',
    });
    const form = useForm({
        room_id: rooms[0]?.id ? String(rooms[0].id) : '',
        check_in: dates.check_in,
        check_out: dates.check_out,
        adults: '2',
        children: '0',
        full_name: user?.name ?? '',
        email: user?.email ?? '',
        phone: '',
        address: '',
        nationality: '',
        notes: '',
        promo_code: (usePage().props as any).promo?.code ?? '',
        create_account: false,
        password: '',
        password_confirmation: '',
    });

    const addDays = (value: string, days: number): string => {
        const [year, month, day] = value.split('-').map(Number);
        const date = new Date(year, month - 1, day + days);

        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    };

    const updateSearch = (event: FormEvent) => {
        event.preventDefault();

        // A same-day range is never a valid stay: bump check-out to the
        // next day (the server normalizes the same way) so the inputs,
        // the quote and the submitted booking all agree.
        let { check_out: checkOut } = search;
        if (search.check_in && checkOut && checkOut <= search.check_in) {
            checkOut = addDays(search.check_in, 1);
            setSearch({ ...search, check_out: checkOut });
        }

        router.get(
            bookingRoute.create(hotel.slug).url,
            {
                check_in: search.check_in || undefined,
                check_out: checkOut || undefined,
                capacity: search.capacity || undefined,
                room: search.room || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const props = page.props as unknown as Props;

                    // preserveState keeps the old form state, so re-sync
                    // the booking form to the searched dates/rooms —
                    // otherwise it submits the first page-load values.
                    form.setData((data) => ({
                        ...data,
                        check_in: props.dates.check_in,
                        check_out: props.dates.check_out,
                        room_id: props.rooms[0]?.id
                            ? String(props.rooms[0].id)
                            : '',
                    }));
                    setSearch((current) => ({
                        ...current,
                        check_in: props.dates.check_in,
                        check_out: props.dates.check_out,
                    }));
                },
            },
        );
    };

    const scrollToErrors = () => {
        document
            .getElementById('booking-form-errors')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!form.data.check_in || !form.data.check_out) {
            form.setError(
                'check_out',
                'Please choose check-in and check-out dates.',
            );
            scrollToErrors();

            return;
        }

        if (form.data.check_out <= form.data.check_in) {
            form.setError(
                'check_out',
                'Check-out must be after check-in. Please pick a later check-out date above.',
            );
            scrollToErrors();

            return;
        }

        form.post(bookingRoute.store(hotel.slug).url, {
            preserveScroll: true,
            onError: scrollToErrors,
        });
    };

    const textField = (
        name: 'full_name' | 'email' | 'phone' | 'address' | 'nationality',
        label: string,
        type = 'text',
    ) => (
        <div className="space-y-1.5">
            <Label htmlFor={name}>
                {label}
                {!user ? ' *' : ''}
            </Label>
            <Input
                id={name}
                type={type}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
                aria-invalid={Boolean(form.errors[name])}
            />
            {form.errors[name] ? (
                <p className="text-sm text-destructive">{form.errors[name]}</p>
            ) : null}
        </div>
    );

    return (
        <PublicLayout title="Book your stay">
            <Head title="Book your stay" />

            <div className="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8">
                <Link
                    href={roomsRoute(hotel.slug)}
                    className="mb-6 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to rooms
                </Link>
                <PageHeader
                    eyebrow="Reservation"
                    title="Book your stay"
                    description="Choose your dates and room, then tell us who is staying. You will receive a confirmation by email."
                />

                <form
                    onSubmit={updateSearch}
                    className="mt-10 rounded-xl border bg-card p-5"
                >
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-1.5">
                            <Label htmlFor="check_in">Check in</Label>
                            <Input
                                id="check_in"
                                type="date"
                                min={new Date().toISOString().slice(0, 10)}
                                value={search.check_in}
                                onChange={(event) => {
                                    const checkIn = event.target.value;
                                    setSearch({
                                        ...search,
                                        check_in: checkIn,
                                        check_out:
                                            checkIn &&
                                            search.check_out <= checkIn
                                                ? addDays(checkIn, 1)
                                                : search.check_out,
                                    });
                                }}
                            />
                            {form.errors.check_in ? (
                                <p className="text-sm text-destructive">
                                    {form.errors.check_in}
                                </p>
                            ) : null}
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="check_out">Check out</Label>
                            <Input
                                id="check_out"
                                type="date"
                                min={
                                    search.check_in
                                        ? addDays(search.check_in, 1)
                                        : undefined
                                }
                                value={search.check_out}
                                onChange={(event) =>
                                    setSearch({
                                        ...search,
                                        check_out: event.target.value,
                                    })
                                }
                            />
                            {form.errors.check_out ? (
                                <p className="text-sm text-destructive">
                                    {form.errors.check_out}
                                </p>
                            ) : null}
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="capacity">Guests</Label>
                            <Select
                                value={search.capacity}
                                onValueChange={(value) =>
                                    setSearch({ ...search, capacity: value })
                                }
                            >
                                <SelectTrigger id="capacity">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {[1, 2, 3, 4, 5, 6].map((count) => (
                                        <SelectItem
                                            key={count}
                                            value={String(count)}
                                        >
                                            {count}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="room_type">Room type</Label>
                            <Select
                                value={search.room || undefined}
                                onValueChange={(value) =>
                                    setSearch({ ...search, room: value })
                                }
                            >
                                <SelectTrigger id="room_type">
                                    <SelectValue placeholder="Any room" />
                                </SelectTrigger>
                                <SelectContent>
                                    {roomTypes.map((roomType) => (
                                        <SelectItem
                                            key={roomType.id}
                                            value={roomType.slug}
                                        >
                                            {roomType.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <Button type="submit" variant="secondary" className="mt-5">
                        Update availability
                    </Button>
                </form>

                <div className="mt-10 grid gap-10 lg:grid-cols-[1fr_360px]">
                    <form onSubmit={submit} className="space-y-8">
                        {rooms.length ? (
                            <section className="rounded-xl border bg-card p-6">
                                <h2 className="flex items-center gap-2 text-lg font-semibold">
                                    <CalendarDays className="h-5 w-5 text-primary" />{' '}
                                    1. Choose a room
                                </h2>
                                <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                    {rooms.map((room) => (
                                        <label
                                            key={room.id}
                                            className={`flex cursor-pointer items-center justify-between rounded-lg border p-4 text-sm ${
                                                form.data.room_id ===
                                                String(room.id)
                                                    ? 'border-primary bg-primary/5'
                                                    : ''
                                            }`}
                                        >
                                            <span className="flex items-center gap-2">
                                                <input
                                                    type="radio"
                                                    name="room_id"
                                                    value={room.id}
                                                    checked={
                                                        form.data.room_id ===
                                                        String(room.id)
                                                    }
                                                    onChange={() =>
                                                        form.setData(
                                                            'room_id',
                                                            String(room.id),
                                                        )
                                                    }
                                                />
                                                Room {room.number}
                                                {room.floor
                                                    ? ` · Floor ${room.floor}`
                                                    : ''}
                                            </span>
                                            {selectedRoomType ? (
                                                <span className="text-muted-foreground">
                                                    {formatMoney(
                                                        selectedRoomType.basePrice,
                                                        currency,
                                                    )}
                                                </span>
                                            ) : null}
                                        </label>
                                    ))}
                                </div>
                                {form.errors.room_id ? (
                                    <p className="mt-2 text-sm text-destructive">
                                        {form.errors.room_id}
                                    </p>
                                ) : null}
                            </section>
                        ) : (
                            <EmptyState
                                title="No rooms available"
                                description="Try different dates or another room type."
                            />
                        )}

                        <section className="rounded-xl border bg-card p-6">
                            <h2 className="flex items-center gap-2 text-lg font-semibold">
                                <Users className="h-5 w-5 text-primary" /> 2.
                                Guest details
                            </h2>
                            <div className="mt-5 grid gap-5 sm:grid-cols-2">
                                {textField('full_name', 'Full name')}
                                {textField('email', 'Email address', 'email')}
                                {textField('phone', 'Phone number', 'tel')}
                                {textField('nationality', 'Nationality')}
                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label htmlFor="address">Address</Label>
                                    <Input
                                        id="address"
                                        value={form.data.address}
                                        onChange={(event) =>
                                            form.setData(
                                                'address',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="adults">Adults</Label>
                                    <Input
                                        id="adults"
                                        type="number"
                                        min="1"
                                        max="20"
                                        value={form.data.adults}
                                        onChange={(event) =>
                                            form.setData(
                                                'adults',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    {form.errors.adults ? (
                                        <p className="text-sm text-destructive">
                                            {form.errors.adults}
                                        </p>
                                    ) : null}
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="children">Children</Label>
                                    <Input
                                        id="children"
                                        type="number"
                                        min="0"
                                        max="10"
                                        value={form.data.children}
                                        onChange={(event) =>
                                            form.setData(
                                                'children',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                {form.errors.children ? (
                                    <p className="text-sm text-destructive sm:col-span-2">
                                        {form.errors.children}
                                    </p>
                                ) : null}
                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label htmlFor="promo_code">
                                        Promo code
                                    </Label>
                                    <Input
                                        id="promo_code"
                                        value={form.data.promo_code}
                                        onChange={(event) =>
                                            form.setData(
                                                'promo_code',
                                                event.target.value.toUpperCase(),
                                            )
                                        }
                                        placeholder="Optional"
                                    />
                                    {form.errors.promo_code ? (
                                        <p className="text-sm text-destructive">
                                            {form.errors.promo_code}
                                        </p>
                                    ) : null}
                                </div>
                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label htmlFor="notes">
                                        Special requests
                                    </Label>
                                    <Textarea
                                        id="notes"
                                        rows={3}
                                        value={form.data.notes}
                                        onChange={(event) =>
                                            form.setData(
                                                'notes',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>

                            {!user ? (
                                <div className="mt-6 space-y-4 border-t pt-6">
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            id="create_account"
                                            checked={form.data.create_account}
                                            onCheckedChange={(checked) =>
                                                form.setData(
                                                    'create_account',
                                                    checked === true,
                                                )
                                            }
                                        />
                                        Create an account to track this booking
                                        and fund a wallet
                                    </label>
                                    {form.data.create_account ? (
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="password">
                                                    Password
                                                </Label>
                                                <Input
                                                    id="password"
                                                    type="password"
                                                    value={form.data.password}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'password',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                {form.errors.password ? (
                                                    <p className="text-sm text-destructive">
                                                        {form.errors.password}
                                                    </p>
                                                ) : null}
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="password_confirmation">
                                                    Confirm password
                                                </Label>
                                                <Input
                                                    id="password_confirmation"
                                                    type="password"
                                                    value={
                                                        form.data
                                                            .password_confirmation
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'password_confirmation',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                        </div>
                                    ) : null}
                                </div>
                            ) : null}
                        </section>

                        {Object.keys(form.errors).length > 0 ? (
                            <div
                                id="booking-form-errors"
                                role="alert"
                                className="rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive"
                            >
                                <p className="font-medium">
                                    Please fix the following before booking:
                                </p>
                                <ul className="mt-1 list-disc pl-5">
                                    {Object.entries(form.errors).map(
                                        ([field, message]) => (
                                            <li key={field}>{message}</li>
                                        ),
                                    )}
                                </ul>
                            </div>
                        ) : null}

                        <Button
                            type="submit"
                            size="lg"
                            disabled={form.processing || !rooms.length}
                        >
                            Request booking
                        </Button>
                    </form>

                    <aside className="h-fit rounded-xl border bg-card p-6 lg:sticky lg:top-24">
                        <h2 className="font-semibold">Price summary</h2>
                        {pricing ? (
                            <div className="mt-4 space-y-3 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">
                                        {formatMoney(
                                            pricing.nightly_rate,
                                            currency,
                                        )}{' '}
                                        × {pricing.nights}{' '}
                                        {pricing.nights === 1
                                            ? 'night'
                                            : 'nights'}
                                    </span>
                                    <span>
                                        {formatMoney(
                                            pricing.subtotal,
                                            currency,
                                        )}
                                    </span>
                                </div>
                                {pricing.discount > 0 ? (
                                    <div className="flex justify-between text-emerald-600">
                                        <span>
                                            Discount
                                            {(usePage().props as any).promo
                                                ?.code
                                                ? ` (${(usePage().props as any).promo.code})`
                                                : ''}
                                        </span>
                                        <span>
                                            -
                                            {formatMoney(
                                                pricing.discount,
                                                currency,
                                            )}
                                        </span>
                                    </div>
                                ) : null}
                                {pricing.tax > 0 ? (
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            Tax
                                        </span>
                                        <span>
                                            {formatMoney(pricing.tax, currency)}
                                        </span>
                                    </div>
                                ) : null}
                                {pricing.service_charge > 0 ? (
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            Service charge
                                        </span>
                                        <span>
                                            {formatMoney(
                                                pricing.service_charge,
                                                currency,
                                            )}
                                        </span>
                                    </div>
                                ) : null}
                                <div className="flex justify-between border-t pt-3 text-base font-semibold">
                                    <span>Total</span>
                                    <span>
                                        {formatMoney(pricing.total, currency)}
                                    </span>
                                </div>
                                <p className="flex items-start gap-2 rounded-lg bg-muted p-3 text-xs text-muted-foreground">
                                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                                    Your room is not charged yet. Our team will
                                    confirm your booking.
                                </p>
                            </div>
                        ) : (
                            <p className="mt-4 text-sm text-muted-foreground">
                                Select a room type to see the price.
                            </p>
                        )}
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
