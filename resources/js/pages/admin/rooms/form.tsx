import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { create, edit, index, store, update } from '@/routes/admin/rooms';
import type { Option, RoomData } from '@/types/admin';

type Props = {
    room: RoomData | null;
    roomTypes: Option[];
    statuses: Option[];
};

export default function RoomForm({ room, roomTypes, statuses }: Props) {
    const slug = useCurrentTeamSlug();
    const isEditing = room !== null;

    return (
        <>
            <Head title={isEditing ? `Edit room ${room.number}` : 'New room'} />

            <div className="mx-auto max-w-3xl space-y-6 p-4">
                <Heading
                    title={isEditing ? 'Edit room' : 'New room'}
                    description="Rooms belong to a room type and are bookable when available."
                />

                <Form
                    {...(isEditing
                        ? update.form([slug, room.id])
                        : store.form(slug))}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="number">Room number</Label>
                                    <Input
                                        id="number"
                                        name="number"
                                        defaultValue={room?.number ?? ''}
                                        required
                                    />
                                    <InputError message={errors.number} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="floor">Floor</Label>
                                    <Input
                                        id="floor"
                                        name="floor"
                                        defaultValue={room?.floor ?? ''}
                                    />
                                    <InputError message={errors.floor} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="room_type_id">
                                        Room type
                                    </Label>
                                    <select
                                        id="room_type_id"
                                        name="room_type_id"
                                        defaultValue={
                                            room?.roomTypeId ??
                                            roomTypes[0]?.value ??
                                            ''
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none"
                                        required
                                    >
                                        {roomTypes.map((type) => (
                                            <option
                                                key={type.value}
                                                value={type.value}
                                            >
                                                {type.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.room_type_id} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="status">Status</Label>
                                    <select
                                        id="status"
                                        name="status"
                                        defaultValue={
                                            room?.status ?? 'available'
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none"
                                        required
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
                                    <InputError message={errors.status} />
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="notes">Notes</Label>
                                <Textarea
                                    id="notes"
                                    name="notes"
                                    defaultValue={room?.notes ?? ''}
                                />
                                <InputError message={errors.notes} />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button type="submit" disabled={processing}>
                                    {isEditing ? 'Save changes' : 'Create room'}
                                </Button>
                                <Button asChild variant="ghost">
                                    <Link href={index.url(slug)}>Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

RoomForm.layout = (props: {
    currentTeam?: { slug: string } | null;
    room?: RoomData | null;
}) => ({
    breadcrumbs: [
        { title: 'Rooms', href: index.url(props.currentTeam?.slug ?? '') },
        {
            title: props.room ? `Edit ${props.room.number}` : 'New room',
            href: props.room
                ? edit.url([props.currentTeam?.slug ?? '', props.room.id])
                : create.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
