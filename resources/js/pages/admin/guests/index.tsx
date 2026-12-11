import { Head, Link } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { DataTable } from '@/components/data-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { create, show } from '@/routes/admin/guests';
import type { Paginator } from '@/types/wallets';

type GuestRow = {
    id: number;
    fullName: string;
    email: string | null;
    phone: string | null;
    idType: string | null;
    idNumber: string | null;
    isActive: boolean;
    bookingsCount: number | null;
};

export default function GuestsIndex({
    guests: paginated,
}: {
    guests: Paginator<GuestRow>;
}) {
    const slug = useCurrentTeamSlug();

    const columns: ColumnDef<GuestRow>[] = [
        {
            accessorKey: 'fullName',
            header: 'Name',
            cell: ({ row }) => (
                <Link
                    href={show.url([slug, row.original.id])}
                    className="font-medium hover:underline"
                >
                    {row.original.fullName}
                </Link>
            ),
        },
        { accessorKey: 'phone', header: 'Phone' },
        { accessorKey: 'email', header: 'Email' },
        { accessorKey: 'idNumber', header: 'ID number' },
        {
            accessorKey: 'bookingsCount',
            header: 'Bookings',
            cell: ({ row }) => row.original.bookingsCount ?? '—',
        },
        {
            accessorKey: 'isActive',
            header: 'Status',
            cell: ({ row }) => (
                <Badge
                    variant={row.original.isActive ? 'default' : 'secondary'}
                >
                    {row.original.isActive ? 'Active' : 'Inactive'}
                </Badge>
            ),
        },
    ];

    return (
        <>
            <Head title="Guests" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Guests"
                        description="Hotel-scoped guest profiles, stay history and wallets."
                    />
                    <Button asChild>
                        <Link href={create.url(slug)}>
                            <Plus className="mr-2 h-4 w-4" />
                            New guest
                        </Link>
                    </Button>
                </div>
                <DataTable
                    columns={columns}
                    data={paginated.data}
                    searchPlaceholder="Search guests…"
                    enablePagination={false}
                />
                <PaginationControls
                    links={paginated.links}
                    from={paginated.from}
                    to={paginated.to}
                    total={paginated.total}
                    label="guests"
                />
            </div>
        </>
    );
}

GuestsIndex.layout = { breadcrumbs: [{ title: 'Guests' }] };
