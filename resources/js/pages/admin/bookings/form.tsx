import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as bookings, store } from '@/routes/admin/bookings';

type Option = { value: string | number; label: string; status?: string };

export default function BookingForm({
    rooms,
    statuses,
    sources,
}: {
    rooms: Option[];
    statuses: Option[];
    sources: Option[];
}) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="New booking" />
            <div className="space-y-6 p-4">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={bookings.url(slug)}>
                        <ArrowLeft className="mr-2 h-4 w-4" />
                        Bookings
                    </Link>
                </Button>
                <Heading
                    title="New booking"
                    description="Create a walk-in, phone or manual reservation."
                />

                <Form {...store.form(slug)} className="max-w-3xl space-y-6">
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="room_id">Room</Label>
                                    <select
                                        id="room_id"
                                        name="room_id"
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                        required
                                    >
                                        <option value="">Select room</option>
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
                                    <Label htmlFor="source">Source</Label>
                                    <select
                                        id="source"
                                        name="source"
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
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
                                    <Label htmlFor="check_in">Check-in</Label>
                                    <Input
                                        id="check_in"
                                        name="check_in"
                                        type="date"
                                        required
                                    />
                                    <InputError message={errors.check_in} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="check_out">Check-out</Label>
                                    <Input
                                        id="check_out"
                                        name="check_out"
                                        type="date"
                                        required
                                    />
                                    <InputError message={errors.check_out} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="adults">Adults</Label>
                                    <Input
                                        id="adults"
                                        name="adults"
                                        type="number"
                                        min="1"
                                        defaultValue="1"
                                        required
                                    />
                                    <InputError message={errors.adults} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="children">Children</Label>
                                    <Input
                                        id="children"
                                        name="children"
                                        type="number"
                                        min="0"
                                        defaultValue="0"
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="status">Status</Label>
                                    <select
                                        id="status"
                                        name="status"
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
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
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="full_name">
                                        Guest name
                                    </Label>
                                    <Input
                                        id="full_name"
                                        name="full_name"
                                        required
                                    />
                                    <InputError message={errors.full_name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="email">Email</Label>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="phone">Phone</Label>
                                    <Input id="phone" name="phone" />
                                    <InputError message={errors.phone} />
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
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="address">Address</Label>
                                <Input id="address" name="address" />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="promo_code">Promo code</Label>
                                <Input
                                    id="promo_code"
                                    name="promo_code"
                                    placeholder="Optional"
                                />
                                <InputError message={errors.promo_code} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="notes">Guest notes</Label>
                                <Textarea id="notes" name="notes" />
                                <InputError message={errors.notes} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="internal_notes">
                                    Internal notes
                                </Label>
                                <Textarea
                                    id="internal_notes"
                                    name="internal_notes"
                                />
                            </div>

                            <Button type="submit" disabled={processing}>
                                Create booking
                            </Button>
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
