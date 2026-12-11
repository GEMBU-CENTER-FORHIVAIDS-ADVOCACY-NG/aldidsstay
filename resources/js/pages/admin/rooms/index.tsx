import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    create,
    destroy,
    edit,
    index as rooms,
    status,
} from '@/routes/admin/rooms';
import type { Option, RoomData } from '@/types/admin';
import type { Paginator } from '@/types/wallets';

type Props = {
    rooms: Paginator<RoomData>;
    statuses: Option[];
};

export default function RoomsIndex({ rooms: result, statuses }: Props) {
    const slug = useCurrentTeamSlug();
    return (
        <>
            <Head title="Rooms" />

            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Rooms"
                        description="Track individual rooms and their housekeeping status."
                    />
                    <Button asChild>
                        <Link href={create.url(slug)}>New room</Link>
                    </Button>
                </div>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Room</th>
                                <th className="px-4 py-3 font-medium">Type</th>
                                <th className="px-4 py-3 font-medium">Floor</th>
                                <th className="px-4 py-3 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={5}
                                    >
                                        No rooms yet.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((room) => (
                                    <tr className="border-t" key={room.id}>
                                        <td className="px-4 py-3 font-medium">
                                            {room.number}
                                        </td>
                                        <td className="px-4 py-3">
                                            {room.roomType ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {room.floor ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Form
                                                {...status.form([
                                                    slug,
                                                    room.id,
                                                ])}
                                                className="flex items-center gap-2"
                                            >
                                                {({ processing }) => (
                                                    <>
                                                        <select
                                                            name="status"
                                                            defaultValue={
                                                                room.status
                                                            }
                                                            className="rounded-md border bg-background px-2 py-1 text-xs"
                                                        >
                                                            {statuses.map(
                                                                (status) => (
                                                                    <option
                                                                        key={
                                                                            status.value
                                                                        }
                                                                        value={
                                                                            status.value
                                                                        }
                                                                    >
                                                                        {
                                                                            status.label
                                                                        }
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                        <Button
                                                            size="sm"
                                                            variant="secondary"
                                                            type="submit"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Set
                                                        </Button>
                                                    </>
                                                )}
                                            </Form>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={edit.url([
                                                            slug,
                                                            room.id,
                                                        ])}
                                                    >
                                                        Edit
                                                    </Link>
                                                </Button>
                                                <Form
                                                    {...destroy.form([
                                                        slug,
                                                        room.id,
                                                    ])}
                                                >
                                                    <Button
                                                        size="sm"
                                                        type="submit"
                                                        variant="destructive"
                                                    >
                                                        Delete
                                                    </Button>
                                                </Form>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <PaginationControls
                    links={result.links}
                    from={result.from}
                    to={result.to}
                    total={result.total}
                    label="rooms"
                />
            </div>
        </>
    );
}

RoomsIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        { title: 'Rooms', href: rooms.url(props.currentTeam?.slug ?? '') },
    ],
});
