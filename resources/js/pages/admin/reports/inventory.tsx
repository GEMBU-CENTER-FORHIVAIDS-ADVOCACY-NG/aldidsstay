import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import ReportExportButtons from '@/components/report-export-buttons';
import ReportPrintButton from '@/components/report-print-button';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';

type InventoryItem = {
    id: number;
    name: string;
    sku: string | null;
    unit: string;
    currentStock: number;
    reorderLevel: number;
    unitCost: number | null;
    stockValue: number;
    isActive: boolean;
    isLowStock: boolean;
    movementsCount: number;
};

type MovementType = {
    type: string;
    count: number;
    qtyIn: number;
    qtyOut: number;
};

type Consumption = {
    name: string;
    unit: string;
    quantity: number;
    movements: number;
};

type RecentMovement = {
    id: number;
    item: string | null;
    unit: string | null;
    type: string;
    quantity: number;
    balanceAfter: number | null;
    reason: string | null;
    by: string | null;
    createdAt: string | null;
};

type Props = {
    days: number;
    from: string;
    to: string;
    report: {
        summary: {
            items: number;
            active: number;
            lowStock: number;
            outOfStock: number;
            stockValue: number;
            movements: number;
        };
        items: InventoryItem[];
        movementTypes: MovementType[];
        consumption: Consumption[];
        recentMovements: RecentMovement[];
    };
};

const movementLabels: Record<string, string> = {
    in: 'Stock in',
    out: 'Stock out',
    adjustment: 'Adjustment',
    sale: 'Sale',
    waste: 'Waste',
};

function quantity(value: number): string {
    return new Intl.NumberFormat('en-NG', { maximumFractionDigits: 3 }).format(
        value,
    );
}

function money(value: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 2,
    }).format(value);
}

export default function ReportInventory({ days, from, to, report }: Props) {
    const slug = useCurrentTeamSlug();
    const reportUrl = `/${slug}/reports/inventory`;
    const exportUrl = (format: 'csv' | 'xlsx' | 'pdf') =>
        `${reportUrl}?${new URLSearchParams({ days: String(days), from, to, export: format })}`;
    const printUrl = `${reportUrl}?${new URLSearchParams({ days: String(days), from, to, export: 'pdf', print: '1' })}`;
    const restaurantReportUrl = `/${slug}/reports?${new URLSearchParams({ scope: 'restaurant', days: String(days), from, to })}`;
    const inventoryUrl = `/${slug}/inventory`;

    return (
        <>
            <Head title="Inventory stock report" />
            <div className="report-print-page space-y-6 p-4 print:p-0">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading
                            title="Inventory stock report"
                            description="Current stock levels, stock value, consumption, and movements for the selected period."
                        />
                        <p className="hidden text-sm text-muted-foreground print:block">
                            Movement period: {from} to {to}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <ReportExportButtons url={exportUrl} />
                        <ReportPrintButton url={printUrl} />
                        <Button asChild variant="outline">
                            <Link href={inventoryUrl}>Manage inventory</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={restaurantReportUrl}>
                                Restaurant report
                            </Link>
                        </Button>
                    </div>
                </div>

                <form
                    method="get"
                    action={reportUrl}
                    className="flex flex-wrap items-end gap-3 print:hidden"
                >
                    <input type="hidden" name="days" value={days} />
                    <label className="grid gap-1 text-sm">
                        <span className="text-muted-foreground">From</span>
                        <input
                            type="date"
                            name="from"
                            defaultValue={from}
                            required
                            className="rounded-md border bg-background px-3 py-2"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span className="text-muted-foreground">To</span>
                        <input
                            type="date"
                            name="to"
                            defaultValue={to}
                            required
                            className="rounded-md border bg-background px-3 py-2"
                        />
                    </label>
                    <Button type="submit" variant="outline">
                        Apply dates
                    </Button>
                </form>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <StatCard
                        label="Inventory items"
                        value={report.summary.items}
                    />
                    <StatCard
                        label="Active items"
                        value={report.summary.active}
                    />
                    <StatCard
                        label="Low stock"
                        value={report.summary.lowStock}
                    />
                    <StatCard
                        label="Out of stock"
                        value={report.summary.outOfStock}
                    />
                    <StatCard
                        label="Stock value"
                        value={money(report.summary.stockValue)}
                    />
                    <StatCard
                        label="Period movements"
                        value={report.summary.movements}
                    />
                </div>

                <section className="space-y-3">
                    <h2 className="font-medium">Current stock levels</h2>
                    <div className="theme-table-wrap overflow-x-auto print:overflow-visible">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Item
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Current stock
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Reorder level
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Unit cost
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Stock value
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Status
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Movements
                                    </th>
                                    <th className="px-4 py-3 font-medium print:hidden">
                                        History
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.items.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No inventory items to report.
                                        </td>
                                    </tr>
                                ) : (
                                    report.items.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="border-t align-top"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {item.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {item.sku ?? 'No SKU'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                {quantity(item.currentStock)}{' '}
                                                {item.unit}
                                            </td>
                                            <td className="px-4 py-3">
                                                {quantity(item.reorderLevel)}{' '}
                                                {item.unit}
                                            </td>
                                            <td className="px-4 py-3">
                                                {item.unitCost === null
                                                    ? '—'
                                                    : money(item.unitCost)}
                                            </td>
                                            <td className="px-4 py-3 font-medium">
                                                {money(item.stockValue)}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap gap-1">
                                                    {item.isLowStock &&
                                                    item.isActive ? (
                                                        <Badge variant="destructive">
                                                            Low stock
                                                        </Badge>
                                                    ) : null}
                                                    <Badge
                                                        variant={
                                                            item.isActive
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {item.isActive
                                                            ? 'Active'
                                                            : 'Inactive'}
                                                    </Badge>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                {item.movementsCount}
                                            </td>
                                            <td className="px-4 py-3 print:hidden">
                                                <Link
                                                    className="text-primary underline-offset-4 hover:underline"
                                                    href={`${inventoryUrl}/${item.id}/movements`}
                                                >
                                                    View
                                                </Link>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>

                <div className="grid gap-6 xl:grid-cols-2">
                    <section className="space-y-3">
                        <h2 className="font-medium">Movement summary</h2>
                        <div className="theme-table-wrap overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Type
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Movements
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Stock in
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Stock out
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.movementTypes.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                No stock movements in this
                                                period.
                                            </td>
                                        </tr>
                                    ) : (
                                        report.movementTypes.map((movement) => (
                                            <tr
                                                key={movement.type}
                                                className="border-t"
                                            >
                                                <td className="px-4 py-3">
                                                    {movementLabels[
                                                        movement.type
                                                    ] ?? movement.type}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {movement.count}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {quantity(movement.qtyIn)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {quantity(movement.qtyOut)}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="space-y-3">
                        <h2 className="font-medium">
                            Stock consumption by item
                        </h2>
                        <div className="theme-table-wrap overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Item
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Consumed
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Movements
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.consumption.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={3}
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                No stock consumption in this
                                                period.
                                            </td>
                                        </tr>
                                    ) : (
                                        report.consumption.map((item) => (
                                            <tr
                                                key={item.name}
                                                className="border-t"
                                            >
                                                <td className="px-4 py-3">
                                                    {item.name}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {quantity(item.quantity)}{' '}
                                                    {item.unit}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {item.movements}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <section className="space-y-3">
                    <h2 className="font-medium">Recent stock movements</h2>
                    <div className="theme-table-wrap overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        When
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Item
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Type
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Change
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Balance after
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Reason
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        By
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.recentMovements.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No recent stock movements in this
                                            period.
                                        </td>
                                    </tr>
                                ) : (
                                    report.recentMovements.map((movement) => (
                                        <tr
                                            key={movement.id}
                                            className="border-t align-top"
                                        >
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {movement.createdAt ?? '—'}
                                            </td>
                                            <td className="px-4 py-3">
                                                {movement.item ??
                                                    'Unknown item'}
                                            </td>
                                            <td className="px-4 py-3">
                                                {movementLabels[
                                                    movement.type
                                                ] ?? movement.type}
                                            </td>
                                            <td
                                                className={`px-4 py-3 font-medium ${movement.quantity < 0 ? 'text-destructive' : 'text-emerald-600'}`}
                                            >
                                                {movement.quantity > 0
                                                    ? '+'
                                                    : ''}
                                                {quantity(movement.quantity)}{' '}
                                                {movement.unit ?? ''}
                                            </td>
                                            <td className="px-4 py-3">
                                                {movement.balanceAfter === null
                                                    ? '—'
                                                    : `${quantity(movement.balanceAfter)} ${movement.unit ?? ''}`}
                                            </td>
                                            <td className="px-4 py-3">
                                                {movement.reason ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {movement.by ?? '—'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </>
    );
}

ReportInventory.layout = (props: { currentTeam?: { slug: string } | null }) => {
    const slug = props.currentTeam?.slug ?? '';

    return {
        breadcrumbs: [
            {
                title: 'Restaurant report',
                href: `/${slug}/reports?scope=restaurant`,
            },
            {
                title: 'Inventory stock report',
                href: `/${slug}/reports/inventory`,
            },
        ],
    };
};
