import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { create, edit, index, store, update } from '@/routes/admin/room-types';
import type { RoomTypeData } from '@/types/admin';

type Props = { roomType: RoomTypeData | null };

export default function RoomTypeForm({ roomType }: Props) {
    const slug = useCurrentTeamSlug();
    const isEditing = roomType !== null;

    return (
        <>
            <Head
                title={isEditing ? `Edit ${roomType.name}` : 'New room type'}
            />
            <div className="w-full space-y-4 p-4">
                <div className="space-y-2">
                    <Button variant="ghost" size="sm" asChild className="-ml-3">
                        <Link href={index.url(slug)}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Room types
                        </Link>
                    </Button>
                    <Heading
                        title={isEditing ? 'Edit room type' : 'New room type'}
                        description="Room types group bookable rooms and set their base price."
                    />
                </div>

                <Form
                    {...(isEditing
                        ? update.form([slug, roomType.id])
                        : store.form(slug))}
                    encType="multipart/form-data"
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="rounded-lg border bg-card p-4 md:p-5">
                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <div className="grid gap-2 xl:col-span-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            defaultValue={roomType?.name ?? ''}
                                            required
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="base_price">
                                            Base price
                                        </Label>
                                        <Input
                                            id="base_price"
                                            name="base_price"
                                            type="number"
                                            min={0}
                                            step="0.01"
                                            defaultValue={
                                                roomType?.basePrice ?? ''
                                            }
                                            required
                                        />
                                        <InputError
                                            message={errors.base_price}
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="description">
                                            Description
                                        </Label>
                                        <Textarea
                                            id="description"
                                            name="description"
                                            defaultValue={
                                                roomType?.description ?? ''
                                            }
                                            rows={3}
                                        />
                                        <InputError
                                            message={errors.description}
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="image">
                                            Room image
                                        </Label>
                                        <Input
                                            id="image"
                                            name="image"
                                            type="file"
                                            accept="image/*"
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Add a photo to this room type’s
                                            public gallery (up to 5 MB).
                                        </p>
                                        <InputError message={errors.image} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="capacity">
                                            Capacity
                                        </Label>
                                        <Input
                                            id="capacity"
                                            name="capacity"
                                            type="number"
                                            min={1}
                                            defaultValue={
                                                roomType?.capacity ?? 2
                                            }
                                            required
                                        />
                                        <InputError message={errors.capacity} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="bed_type">
                                            Bed type
                                        </Label>
                                        <Input
                                            id="bed_type"
                                            name="bed_type"
                                            defaultValue={
                                                roomType?.bedType ?? ''
                                            }
                                        />
                                        <InputError message={errors.bed_type} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="size">Size (sqm)</Label>
                                        <Input
                                            id="size"
                                            name="size"
                                            type="number"
                                            min={0}
                                            defaultValue={roomType?.size ?? ''}
                                        />
                                        <InputError message={errors.size} />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="amenities">
                                            Amenities
                                        </Label>
                                        <Input
                                            id="amenities"
                                            name="amenities"
                                            placeholder="Wi-Fi, Air conditioning, Minibar"
                                            defaultValue={
                                                roomType?.amenities.join(
                                                    ', ',
                                                ) ?? ''
                                            }
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Separate each amenity with a comma.
                                        </p>
                                        <InputError
                                            message={errors.amenities}
                                        />
                                    </div>
                                    <div className="flex items-center gap-2 md:col-span-2 xl:col-span-3">
                                        <input
                                            type="hidden"
                                            name="is_active"
                                            value="0"
                                        />
                                        <input
                                            id="is_active"
                                            name="is_active"
                                            type="checkbox"
                                            value="1"
                                            defaultChecked={
                                                roomType?.isActive ?? true
                                            }
                                            className="size-4 rounded border border-input shadow-xs"
                                        />
                                        <Label htmlFor="is_active">
                                            Active and bookable
                                        </Label>
                                        <InputError
                                            message={errors.is_active}
                                        />
                                    </div>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    {isEditing
                                        ? 'Save changes'
                                        : 'Create room type'}
                                </Button>
                                <Button asChild variant="outline">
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

RoomTypeForm.layout = (props: {
    currentTeam?: { slug: string } | null;
    roomType?: RoomTypeData | null;
}) => ({
    breadcrumbs: [
        { title: 'Room types', href: index.url(props.currentTeam?.slug ?? '') },
        {
            title: props.roomType
                ? `Edit ${props.roomType.name}`
                : 'New room type',
            href: props.roomType
                ? edit.url([props.currentTeam?.slug ?? '', props.roomType.id])
                : create.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
