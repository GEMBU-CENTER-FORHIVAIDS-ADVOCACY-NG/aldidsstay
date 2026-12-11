import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';

type Item = {
    id: number;
    name: string;
    sku: string | null;
    unit: string;
    currentStock: number;
    reorderLevel: number;
    isLowStock: boolean;
};
type Movement = {
    id: number;
    type: string;
    quantity: number;
    balanceAfter: number | null;
    reason: string | null;
    createdBy: string | null;
    createdAt: string | null;
};
type Props = { item: Item; movements: Paginator<Movement> };

const labels: Record<string, string> = {
    in: 'Stock in',
    out: 'Stock out',
    adjustment: 'Adjustment',
    sale: 'Sale',
    waste: 'Waste',
};

export default function InventoryMovements({ item, movements }: Props) {
    const slug = useCurrentTeamSlug();
    return (
        <>
            <Head title={`Stock history · ${item.name}`} />
            <div className="space-y-6 p-4">
                <Button variant="ghost" size="sm" asChild className="-ml-3">
                    <Link href={`/${slug}/inventory`}>
                        <ArrowLeft className="mr-2 h-4 w-4" />
                        Inventory
                    </Link>
                </Button>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={item.name}
                        description={`Current stock: ${item.currentStock} ${item.unit}${item.sku ? ` · SKU ${item.sku}` : ''}`}
                    />
                    {item.isLowStock && (
                        <Badge variant="destructive">Low stock</Badge>
                    )}
                </div>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">When</th>
                                <th className="px-4 py-3 font-medium">Type</th>
                                <th className="px-4 py-3 font-medium">
                                    Change
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Balance
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Reason
                                </th>
                                <th className="px-4 py-3 font-medium">By</th>
                            </tr>
                        </thead>
                        <tbody>
                            {movements.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        No stock movements yet.
                                    </td>
                                </tr>
                            ) : (
                                movements.data.map((m) => (
                                    <tr key={m.id} className="border-t">
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {m.createdAt ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    m.quantity < 0
                                                        ? 'outline'
                                                        : 'secondary'
                                                }
                                            >
                                                {labels[m.type] ?? m.type}
                                            </Badge>
                                        </td>
                                        <td
                                            className={`px-4 py-3 font-medium ${m.quantity < 0 ? 'text-destructive' : 'text-emerald-600'}`}
                                        >
                                            {m.quantity > 0 ? '+' : ''}
                                            {m.quantity} {item.unit}
                                        </td>
                                        <td className="px-4 py-3">
                                            {m.balanceAfter === null
                                                ? '—'
                                                : `${m.balanceAfter} ${item.unit}`}
                                        </td>
                                        <td className="px-4 py-3">
                                            {m.reason ?? '—'}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {m.createdBy ?? '—'}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <PaginationControls
                    links={movements.links}
                    from={movements.from}
                    to={movements.to}
                    total={movements.total}
                    label="movements"
                />
            </div>
        </>
    );
}

InventoryMovements.layout = (props: {
    currentTeam?: { slug: string } | null;
    item?: Item;
}) => ({
    breadcrumbs: [
        {
            title: 'Inventory',
            href: `/${props.currentTeam?.slug ?? ''}/inventory`,
        },
        { title: props.item?.name ?? 'Stock history' },
    ],
});
