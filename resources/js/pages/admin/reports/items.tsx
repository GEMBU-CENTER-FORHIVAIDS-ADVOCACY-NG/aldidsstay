import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import ReportExportButtons from '@/components/report-export-buttons';
import ReportPrintButton from '@/components/report-print-button';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as reports, items as reportItems } from '@/routes/admin/reports';

type ItemSalesRow = {
    id: number;
    name: string;
    category: string;
    qty: number;
    total: number;
};

type ItemSalesPaginator = {
    current_page: number;
    data: ItemSalesRow[];
    links: Array<{
        active: boolean;
        label: string;
        url: string | null;
    }>;
    per_page: number;
    total: number;
};

type Props = {
    days: number;
    from: string;
    to: string;
    totals: { qty: number; total: number };
    items: ItemSalesPaginator;
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function ReportItems({ days, from, to, totals, items }: Props) {
    const slug = useCurrentTeamSlug();
    const itemsUrl = reportItems.url(slug);
    const reportUrl = reports.url(slug, {
        query: { scope: 'restaurant', days, from, to },
    });
    const exportUrl = (format: 'csv' | 'xlsx' | 'pdf') =>
        reportItems.url(slug, { query: { days, from, to, export: format } });
    const printUrl = reportItems.url(slug, {
        query: { days, from, to, export: 'pdf', print: 1 },
    });

    return (
        <>
            <Head title="Sales by items" />
            <div className="report-print-page space-y-6 p-4 print:p-0">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading
                            title="Sales by items"
                            description="Restaurant item quantities and revenue for the selected date range."
                        />
                        <p className="hidden text-sm text-muted-foreground print:block">
                            Period: {from} to {to}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <ReportExportButtons url={exportUrl} />
                        <ReportPrintButton url={printUrl} />
                        <Button asChild variant="outline">
                            <Link href={reportUrl}>
                                Back to restaurant report
                            </Link>
                        </Button>
                    </div>
                </div>

                <form
                    method="get"
                    action={itemsUrl}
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

                <div className="space-y-4">
                    <p className="text-sm text-muted-foreground">
                        Showing {items.data.length} of {items.total} items
                    </p>
                    <div className="theme-table-wrap overflow-x-auto print:overflow-visible">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Item
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Category
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Quantity sold
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Revenue
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.data.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={4}
                                        >
                                            No restaurant item sales in this
                                            date range.
                                        </td>
                                    </tr>
                                ) : (
                                    items.data.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="border-t align-top"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {item.name}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {item.category}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {item.qty}
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium">
                                                {money(item.total)}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                            <tfoot className="border-t bg-muted/50 font-semibold">
                                <tr>
                                    <td className="px-4 py-3" colSpan={2}>
                                        Grand total
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {totals.qty}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {money(totals.total)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {items.links.length > 2 ? (
                        <div className="flex flex-wrap gap-2 print:hidden">
                            {items.links.map((link, index) => (
                                <Button
                                    asChild
                                    key={`${link.label}-${index}`}
                                    size="sm"
                                    variant={
                                        link.active ? 'default' : 'outline'
                                    }
                                    disabled={!link.url}
                                >
                                    {link.url ? (
                                        <Link href={link.url}>
                                            {link.label}
                                        </Link>
                                    ) : (
                                        <span>{link.label}</span>
                                    )}
                                </Button>
                            ))}
                        </div>
                    ) : null}
                </div>
            </div>
        </>
    );
}

ReportItems.layout = (props: { currentTeam?: { slug: string } | null }) => {
    const slug = props.currentTeam?.slug ?? '';

    return {
        breadcrumbs: [
            {
                title: 'Restaurant report',
                href: reports.url(slug, { query: { scope: 'restaurant' } }),
            },
            {
                title: 'Sales by items',
                href: reportItems.url(slug),
            },
        ],
    };
};
