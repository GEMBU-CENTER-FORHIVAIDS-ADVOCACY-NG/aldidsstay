import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import ReportExportButtons from '@/components/report-export-buttons';
import ReportPrintButton from '@/components/report-print-button';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    customers as reportCustomers,
    index as reports,
} from '@/routes/admin/reports';

type CustomerSalesRow = {
    id: number | null;
    name: string;
    email: string | null;
    orders: number;
    total: number;
};

type CustomerSalesPaginator = {
    current_page: number;
    data: CustomerSalesRow[];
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
    totals: { orders: number; total: number };
    customers: CustomerSalesPaginator;
};

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function ReportCustomers({
    days,
    from,
    to,
    totals,
    customers,
}: Props) {
    const slug = useCurrentTeamSlug();
    const customersUrl = reportCustomers.url(slug);
    const reportUrl = reports.url(slug, {
        query: { scope: 'restaurant', days, from, to },
    });
    const exportUrl = (format: 'csv' | 'xlsx' | 'pdf') =>
        reportCustomers.url(slug, {
            query: { days, from, to, export: format },
        });
    const printUrl = reportCustomers.url(slug, {
        query: { days, from, to, export: 'pdf', print: 1 },
    });

    return (
        <>
            <Head title="Sales by customer" />
            <div className="report-print-page space-y-6 p-4 print:p-0">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading
                            title="Sales by customer"
                            description="Restaurant customer orders and revenue for the selected date range."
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
                    action={customersUrl}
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
                        Showing {customers.data.length} of {customers.total}{' '}
                        customers
                    </p>
                    <div className="theme-table-wrap overflow-x-auto print:overflow-visible">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Customer
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Email
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Orders
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Revenue
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {customers.data.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={4}
                                        >
                                            No restaurant customer sales in this
                                            date range.
                                        </td>
                                    </tr>
                                ) : (
                                    customers.data.map((customer) => (
                                        <tr
                                            key={customer.id ?? 'walk-in'}
                                            className="border-t align-top"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {customer.name}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {customer.email ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {customer.orders}
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium">
                                                {money(customer.total)}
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
                                        {totals.orders}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {money(totals.total)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {customers.links.length > 2 ? (
                        <div className="flex flex-wrap gap-2 print:hidden">
                            {customers.links.map((link, index) => (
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

ReportCustomers.layout = (props: { currentTeam?: { slug: string } | null }) => {
    const slug = props.currentTeam?.slug ?? '';

    return {
        breadcrumbs: [
            {
                title: 'Restaurant report',
                href: reports.url(slug, { query: { scope: 'restaurant' } }),
            },
            {
                title: 'Sales by customer',
                href: reportCustomers.url(slug),
            },
        ],
    };
};
