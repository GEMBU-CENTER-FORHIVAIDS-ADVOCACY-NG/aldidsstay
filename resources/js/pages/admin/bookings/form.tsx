import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Search, UserPlus, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as bookings, store } from '@/routes/admin/bookings';

type Option = { value: string | number; label: string; status?: string };
type GuestOption = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
};

export default function BookingForm({
    rooms,
    statuses,
    sources,
    guests = [],
}: {
    rooms: Option[];
    statuses: Option[];
    sources: Option[];
    guests?: GuestOption[];
}) {
    const slug = useCurrentTeamSlug();
    const [guestId, setGuestId] = useState('');
    const [guestQuery, setGuestQuery] = useState('');
    const selectedGuest = guests.find((guest) => String(guest.id) === guestId);
    const today = new Date().toLocaleDateString('en-CA');

    const filteredGuests = useMemo(() => {
        const query = guestQuery.trim().toLowerCase();

        if (query === '') {
            return guests.slice(0, 12);
        }

        return guests
            .filter((guest) =>
                [guest.name, guest.email ?? '', guest.phone ?? '']
                    .join(' ')
                    .toLowerCase()
                    .includes(query),
            )
            .slice(0, 12);
    }, [guestQuery, guests]);

    return (
        <>
            <Head title="New booking" />
            <div className="w-full space-y-4 p-4">
                <div className="space-y-2">
                    <Button variant="ghost" size="sm" asChild className="-ml-3">
                        <Link href={bookings.url(slug)}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Bookings
                        </Link>
                    </Button>
                    <Heading
                        title="New booking"
                        description="Create a walk-in, phone or manual reservation."
                    />
                </div>

                <Form {...store.form(slug)} className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
                                <div className="rounded-lg border bg-card p-4 md:p-5">
                                    <div className="mb-4">
                                        <h2 className="font-medium">
                                            Reservation details
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            Room, dates, and booking status.
                                        </p>
                                    </div>
                                    <div className="grid gap-4 md:grid-cols-2">
                                        <div className="grid gap-2 md:col-span-2">
                                            <Label htmlFor="room_id">
                                                Room
                                            </Label>
                                            <select
                                                id="room_id"
                                                name="room_id"
                                                className="h-9 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                required
                                            >
                                                <option value="">
                                                    Select room
                                                </option>
                                                {rooms.map((room) => (
                                                    <option
                                                        key={room.value}
                                                        value={room.value}
                                                    >
                                                        {room.label} (
                                                        {room.status})
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={errors.room_id}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="check_in">
                                                Check-in
                                            </Label>
                                            <Input
                                                id="check_in"
                                                name="check_in"
                                                type="date"
                                                defaultValue={today}
                                                required
                                            />
                                            <InputError
                                                message={errors.check_in}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="check_out">
                                                Check-out
                                            </Label>
                                            <Input
                                                id="check_out"
                                                name="check_out"
                                                type="date"
                                                required
                                            />
                                            <InputError
                                                message={errors.check_out}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="adults">
                                                Adults
                                            </Label>
                                            <Input
                                                id="adults"
                                                name="adults"
                                                type="number"
                                                min="1"
                                                defaultValue="1"
                                                required
                                            />
                                            <InputError
                                                message={errors.adults}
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
                                                defaultValue="0"
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="source">
                                                Source
                                            </Label>
                                            <select
                                                id="source"
                                                name="source"
                                                className="h-9 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                defaultValue="walk_in"
                                            >
                                                {sources.map((source) => (
                                                    <option
                                                        key={source.value}
                                                        value={source.value}
                                                    >
                                                        {source.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="status">
                                                Status
                                            </Label>
                                            <select
                                                id="status"
                                                name="status"
                                                className="h-9 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                defaultValue="confirmed"
                                            >
                                                {statuses.map((status) => (
                                                    <option
                                                        key={status.value}
                                                        value={status.value}
                                                    >
                                                        {status.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="grid gap-2 md:col-span-2">
                                            <Label htmlFor="promo_code">
                                                Promo code
                                            </Label>
                                            <Input
                                                id="promo_code"
                                                name="promo_code"
                                                placeholder="Optional"
                                            />
                                            <InputError
                                                message={errors.promo_code}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="rate_override">
                                                Rate override (manager)
                                            </Label>
                                            <Input
                                                id="rate_override"
                                                name="rate_override"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                placeholder="Room subtotal override"
                                            />
                                            <InputError
                                                message={errors.rate_override}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="rate_override_reason">
                                                Override reason
                                            </Label>
                                            <Input
                                                id="rate_override_reason"
                                                name="rate_override_reason"
                                                placeholder="Required with an override"
                                            />
                                            <InputError
                                                message={
                                                    errors.rate_override_reason
                                                }
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="rounded-lg border bg-card p-4 md:p-5">
                                    <div className="mb-4">
                                        <h2 className="font-medium">Guest</h2>
                                        <p className="text-sm text-muted-foreground">
                                            Select an existing guest or create a
                                            new one.
                                        </p>
                                    </div>
                                    <div className="grid gap-3">
                                        <Label htmlFor="guest_search">
                                            Find existing guest
                                        </Label>
                                        <input
                                            type="hidden"
                                            name="guest_id"
                                            value={guestId}
                                        />
                                        <div className="relative">
                                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                            <Input
                                                id="guest_search"
                                                value={guestQuery}
                                                onChange={(e) =>
                                                    setGuestQuery(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Search name, email or phone..."
                                                className="pl-9"
                                                autoComplete="off"
                                            />
                                        </div>
                                        <div className="max-h-44 overflow-auto rounded-md border bg-background">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setGuestId('');
                                                    setGuestQuery('');
                                                }}
                                                className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-muted/60 ${guestId === '' ? 'bg-muted/60 font-medium' : ''}`}
                                            >
                                                <UserPlus className="size-4 text-muted-foreground" />
                                                New guest
                                            </button>
                                            {filteredGuests.map((guest) => {
                                                const selected =
                                                    String(guest.id) ===
                                                    guestId;
                                                return (
                                                    <button
                                                        key={guest.id}
                                                        type="button"
                                                        onClick={() => {
                                                            setGuestId(
                                                                String(
                                                                    guest.id,
                                                                ),
                                                            );
                                                            setGuestQuery(
                                                                guest.name,
                                                            );
                                                        }}
                                                        className={`flex w-full flex-col px-3 py-2 text-left text-sm hover:bg-muted/60 ${selected ? 'bg-muted/60' : ''}`}
                                                    >
                                                        <span
                                                            className={
                                                                selected
                                                                    ? 'font-medium'
                                                                    : ''
                                                            }
                                                        >
                                                            {guest.name}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {[
                                                                guest.email,
                                                                guest.phone,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ') ||
                                                                'No contact details'}
                                                        </span>
                                                    </button>
                                                );
                                            })}
                                            {filteredGuests.length === 0 &&
                                                guestQuery.trim() !== '' && (
                                                    <p className="px-3 py-2 text-sm text-muted-foreground">
                                                        No guests found.
                                                    </p>
                                                )}
                                        </div>
                                        <InputError message={errors.guest_id} />

                                        {selectedGuest ? (
                                            <div className="flex items-start justify-between gap-3 rounded-md border bg-muted/30 p-3 text-sm">
                                                <div>
                                                    <p className="font-medium">
                                                        {selectedGuest.name}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {[
                                                            selectedGuest.email,
                                                            selectedGuest.phone,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ') ||
                                                            'No contact details'}
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => {
                                                        setGuestId('');
                                                        setGuestQuery('');
                                                    }}
                                                >
                                                    <X className="mr-1 size-4" />
                                                    Clear
                                                </Button>
                                            </div>
                                        ) : (
                                            <div className="grid gap-4 md:grid-cols-2">
                                                <div className="grid gap-2 md:col-span-2">
                                                    <Label htmlFor="full_name">
                                                        Guest name
                                                    </Label>
                                                    <Input
                                                        id="full_name"
                                                        name="full_name"
                                                        required={
                                                            !selectedGuest
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.full_name
                                                        }
                                                    />
                                                </div>
                                                <div className="grid gap-2">
                                                    <Label htmlFor="email">
                                                        Email
                                                    </Label>
                                                    <Input
                                                        id="email"
                                                        name="email"
                                                        type="email"
                                                    />
                                                    <InputError
                                                        message={errors.email}
                                                    />
                                                </div>
                                                <div className="grid gap-2">
                                                    <Label htmlFor="phone">
                                                        Phone
                                                    </Label>
                                                    <Input
                                                        id="phone"
                                                        name="phone"
                                                    />
                                                    <InputError
                                                        message={errors.phone}
                                                    />
                                                </div>
                                                <div className="grid gap-2">
                                                    <Label htmlFor="nationality">
                                                        Nationality
                                                    </Label>
                                                    <Input
                                                        id="nationality"
                                                        name="nationality"
                                                    />
                                                </div>
                                                <div className="grid gap-2">
                                                    <Label htmlFor="address">
                                                        Address
                                                    </Label>
                                                    <Input
                                                        id="address"
                                                        name="address"
                                                    />
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-lg border bg-card p-4 md:p-5">
                                <div className="grid gap-4 md:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="notes">
                                            Guest notes
                                        </Label>
                                        <Textarea
                                            id="notes"
                                            name="notes"
                                            rows={3}
                                        />
                                        <InputError message={errors.notes} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="internal_notes">
                                            Internal notes
                                        </Label>
                                        <Textarea
                                            id="internal_notes"
                                            name="internal_notes"
                                            rows={3}
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    Create booking
                                </Button>
                                <Button type="button" variant="outline" asChild>
                                    <Link href={bookings.url(slug)}>
                                        Cancel
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

BookingForm.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Bookings',
            href: bookings.url(props.currentTeam?.slug ?? ''),
        },
        { title: 'New booking' },
    ],
});
