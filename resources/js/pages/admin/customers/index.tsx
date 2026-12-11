import { Head, Link } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { create, index as customers, show } from '@/routes/admin/customers';
import type { Paginator } from '@/types/wallets';

type CustomerRow = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    isActive: boolean;
    ordersCount: number | null;
    walletBalance: number | null;
};

function money(amount: number | null): string {
    if (amount === null) return '—';
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);
}

export default function CustomersIndex({
    customers: paginated,
}: {
    customers: Paginator<CustomerRow>;
}) {
    const slug = useCurrentTeamSlug();

    const columns: ColumnDef<CustomerRow>[] = [
        {
            accessorKey: 'name',
            header: 'Name',
            cell: ({ row }) => (
                <Link
                    href={show.url([slug, row.original.id])}
                    className="font-medium hover:underline"
                >
                    {row.original.name}
                </Link>
            ),
        },
        {
            accessorKey: 'phone',
            header: 'Phone',
            cell: ({ row }) => row.original.phone ?? '—',
        },
        {
            accessorKey: 'email',
            header: 'Email',
            cell: ({ row }) => row.original.email ?? '—',
        },
        { accessorKey: 'ordersCount', header: 'Orders' },
        {
            accessorKey: 'walletBalance',
            header: 'Wallet',
            cell: ({ row }) => money(row.original.walletBalance),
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
            <Head title="Customers" />
            <div className="space-y-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Customers"
                        description="Restaurant customers. Each registered customer gets a wallet."
                    />
                    <Button asChild>
                        <Link href={create.url(slug)}>
                            <Plus className="mr-2 size-4" /> Add customer
                        </Link>
                    </Button>
                </div>
                <DataTable
                    columns={columns}
                    data={paginated.data}
                    searchPlaceholder="Search customers..."
                />
                <PaginationControls
                    links={paginated.links}
                    from={paginated.from}
                    to={paginated.to}
                    total={paginated.total}
                    label="customers"
                />
            </div>
        </>
    );
}

CustomersIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Customers',
            href: customers.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
