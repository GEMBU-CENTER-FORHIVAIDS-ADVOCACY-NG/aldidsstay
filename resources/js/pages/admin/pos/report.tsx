import { Head, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import Heading from '@/components/heading';
import ReportPrintButton from '@/components/report-print-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Row = {
    label?: string;
    method?: string;
    type?: string;
    reason?: string;
    quantity?: number;
    orders?: number;
    amount?: number;
    total?: number;
};

type Report = {
    type: string;
    shiftId: number;
    cashier: string | null;
    openedAt: string | null;
    closedAt: string | null;
    status: string;
    openingFloat: number;
    expectedCash: number;
    countedCash: number | null;
    variance: number | null;
    notes: string | null;
    orders: number;
    sales: number;
    byMethod: Row[];
    byCategory: Row[];
    byWaiter: Row[];
    byItem: Row[];
    movements: Row[];
};

type Props = { report: Report; downloadUrl: string; printUrl: string };

export default function PosReport({ report, downloadUrl, printUrl }: Props) {
    const currency = usePage().props.hotel?.currency ?? 'NGN';
    const money = (amount: number | null | undefined): string =>
        new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency,
            maximumFractionDigits: 2,
        }).format(amount ?? 0);
    const netCashMovements = report.movements.reduce(
        (total, row) =>
            total + (row.type === 'in' ? 1 : -1) * (row.amount ?? 0),
        0,
    );

    return (
        <>
            <Head title={`POS ${report.type} report`} />
            <div className="report-print-page space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Heading
                        title={`POS ${report.type} report`}
                        description={`Shift #${report.shiftId} · ${report.cashier ?? 'Unknown cashier'} · ${report.status}`}
                    />
                    <div className="flex gap-2">
                        <Badge variant="secondary">
                            Opened {report.openedAt ?? '—'}
                        </Badge>
                        <div className="flex gap-2 print:hidden">
                            <ReportPrintButton url={printUrl} />
                            <Button asChild variant="outline">
                                <a href={downloadUrl}>
                                    <Download className="size-4" /> Export CSV
                                </a>
                            </Button>
                        </div>
                    </div>
                </div>

                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <Card
                        label="Grand total orders"
                        value={String(report.orders)}
                    />
                    <Card
                        label="Grand total sales"
                        value={money(report.sales)}
                    />
                    <Card
                        label="Opening float"
                        value={money(report.openingFloat)}
                    />
                    <Card
                        label="Expected cash"
                        value={money(report.expectedCash)}
                    />
                    <Card
                        label="Counted cash"
                        value={money(report.countedCash)}
                    />
                    <Card label="Variance" value={money(report.variance)} />
                </div>

                {report.notes && (
                    <p className="rounded-lg border bg-background p-3 text-sm">
                        {report.notes}
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <TableCard title="Sales by method">
                        {report.byMethod.map((row, index) => (
                            <RowLine
                                key={`${row.method}-${index}`}
                                label={row.method ?? 'Unknown'}
                                value={money(row.total)}
                            />
                        ))}
                        <RowLine
                            label="Grand total"
                            value={money(
                                report.byMethod.reduce(
                                    (sum, row) => sum + (row.total ?? 0),
                                    0,
                                ),
                            )}
                            total
                        />
                    </TableCard>
                    <TableCard title="Sales by category">
                        {report.byCategory.map((row, index) => (
                            <RowLine
                                key={`${row.label}-${index}`}
                                label={`${row.label ?? 'Uncategorised'} (${row.quantity ?? 0})`}
                                value={money(row.total)}
                            />
                        ))}
                        <RowLine
                            label={`Grand total (${report.byCategory.reduce((sum, row) => sum + (row.quantity ?? 0), 0)})`}
                            value={money(
                                report.byCategory.reduce(
                                    (sum, row) => sum + (row.total ?? 0),
                                    0,
                                ),
                            )}
                            total
                        />
                    </TableCard>
                    <TableCard title="Sales by waiter">
                        {report.byWaiter.map((row, index) => (
                            <RowLine
                                key={`${row.label}-${index}`}
                                label={`${row.label ?? 'Unassigned'} (${row.orders ?? 0} orders)`}
                                value={money(row.total)}
                            />
                        ))}
                        <RowLine
                            label={`Grand total (${report.byWaiter.reduce((sum, row) => sum + (row.orders ?? 0), 0)} orders)`}
                            value={money(
                                report.byWaiter.reduce(
                                    (sum, row) => sum + (row.total ?? 0),
                                    0,
                                ),
                            )}
                            total
                        />
                    </TableCard>
                    <TableCard title="Top menu items">
                        {report.byItem.map((row, index) => (
                            <RowLine
                                key={`${row.label}-${index}`}
                                label={`${row.label ?? 'Item'} (${row.quantity ?? 0})`}
                                value={money(row.total)}
                            />
                        ))}
                        <RowLine
                            label={`Grand total (${report.byItem.reduce((sum, row) => sum + (row.quantity ?? 0), 0)})`}
                            value={money(
                                report.byItem.reduce(
                                    (sum, row) => sum + (row.total ?? 0),
                                    0,
                                ),
                            )}
                            total
                        />
                    </TableCard>
                    <TableCard title="Cash movements">
                        {report.movements.map((row) => (
                            <RowLine
                                key={
                                    row.type
                                        ? `${row.type}-${row.amount}`
                                        : String(row.amount)
                                }
                                label={`${row.type ?? 'cash'} · ${row.reason ?? ''}`}
                                value={money(row.amount)}
                            />
                        ))}
                        <RowLine
                            label="Net cash movement"
                            value={money(netCashMovements)}
                            total
                        />
                    </TableCard>
                </div>
            </div>
        </>
    );
}

function Card({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border bg-background p-4">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 font-semibold">{value}</p>
        </div>
    );
}

function TableCard({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-lg border bg-background p-4">
            <h2 className="mb-3 font-medium">{title}</h2>
            <div className="space-y-2 text-sm">{children}</div>
        </section>
    );
}

function RowLine({
    label,
    value,
    total = false,
}: {
    label: string;
    value: string;
    total?: boolean;
}) {
    return (
        <div
            className={`flex items-center justify-between gap-3 ${total ? 'border-t pt-2 font-semibold' : ''}`}
        >
            <span className={total ? '' : 'text-muted-foreground capitalize'}>
                {label}
            </span>
            <span className="font-medium">{value}</span>
        </div>
    );
}
