import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    create,
    destroy,
    edit,
    index as roomTypes,
} from '@/routes/admin/room-types';
import type { RoomTypeData } from '@/types/admin';
import type { Paginator } from '@/types/wallets';

type Props = {
    roomTypes: Paginator<RoomTypeData>;
};

export default function RoomTypesIndex({ roomTypes: result }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Room types" />

            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Room types"
                        description="Manage the room categories guests can book."
                    />
                    <Button asChild>
                        <Link href={create.url(slug)}>New room type</Link>
                    </Button>
                </div>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">
                                    Base price
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Capacity
                                </th>
                                <th className="px-4 py-3 font-medium">Rooms</th>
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
                                        colSpan={6}
                                    >
                                        No room types yet.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((roomType) => (
                                    <tr className="border-t" key={roomType.id}>
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {roomType.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {roomType.slug}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {new Intl.NumberFormat().format(
                                                roomType.basePrice,
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            {roomType.capacity}
                                        </td>
                                        <td className="px-4 py-3">
                                            {roomType.roomsCount}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    roomType.isActive
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {roomType.isActive
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </Badge>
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
                                                            roomType.id,
                                                        ])}
                                                    >
                                                        Edit
                                                    </Link>
                                                </Button>
                                                <Form
                                                    {...destroy.form([
                                                        slug,
                                                        roomType.id,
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
                    label="room types"
                />
            </div>
        </>
    );
}

RoomTypesIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Room types',
            href: roomTypes.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
