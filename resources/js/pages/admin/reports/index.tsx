import { Head, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Legend,
    Line,
    LineChart,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import Heading from '@/components/heading';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as pos } from '@/routes/admin/pos';
import { index as reports } from '@/routes/admin/reports';

type Props = {
    days: number;
    from: string;
    to: string;
    metrics: {
        revenue: number;
        occupancyPercent: number;
        bookings: number;
        orders: number;
        roomCharges: number;
        openShiftId: number | null;
    };
    series: Array<{ date: string; revenue: number; orders: number }>;
    occupancySeries: Array<{
        date: string;
        occupancy: number;
        occupiedRooms: number;
    }>;
    bookingsByStatus: Array<{ status: string; count: number }>;
    bookingsBySource: Array<{ source: string; count: number; revenue: number }>;
    salesByMethod: Array<{ method: string; total: number }>;
    salesByHour: Array<{ hour: string; total: number }>;
    topMenuItems: Array<{ name: string; qty: number; total: number }>;
    restaurantSalesByCategory: Array<{ label: string; total: number }>;
    restaurantSalesByChannel: Array<{ label: string; total: number }>;
};

const COLORS = [
    '#0f172a',
    '#2563eb',
    '#16a34a',
    '#f59e0b',
    '#dc2626',
    '#7c3aed',
    '#0891b2',
    '#be185d',
];

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function ReportsIndex({
    days,
    from,
    to,
    metrics,
    series,
    occupancySeries,
    bookingsByStatus,
    bookingsBySource,
    salesByMethod,
    salesByHour,
    topMenuItems,
    restaurantSalesByCategory,
    restaurantSalesByChannel,
}: Props) {
    const slug = useCurrentTeamSlug();
    const exportUrl = (format: 'csv' | 'xlsx' | 'pdf') =>
        `${reports.url(slug)}?days=${days}&from=${from}&to=${to}&export=${format}`;

    return (
        <>
            <Head title="Reports" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Reports"
                        description="Revenue, occupancy, booking sources and restaurant performance for this hotel."
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <form
                            method="get"
                            action={reports.url(slug)}
                            className="flex flex-wrap items-center gap-2"
                        >
                            <select
                                name="days"
                                defaultValue={String(days)}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="7">Last 7 days</option>
                                <option value="30">Last 30 days</option>
                                <option value="90">Last 90 days</option>
                            </select>
                            <input
                                type="date"
                                name="from"
                                defaultValue={from}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            />
                            <input
                                type="date"
                                name="to"
                                defaultValue={to}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            />
                            <Button type="submit" variant="outline">
                                Apply
                            </Button>
                        </form>
                        <Button asChild variant="outline">
                            <a href={exportUrl('csv')}>
                                <Download className="mr-1 size-4" />
                                CSV
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <a href={exportUrl('xlsx')}>
                                <Download className="mr-1 size-4" />
                                Excel
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <a href={exportUrl('pdf')}>
                                <Download className="mr-1 size-4" />
                                PDF
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={pos.url(slug)}>POS shift</Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <Metric
                        label={`Revenue (${days}d)`}
                        value={money(metrics.revenue)}
                    />
                    <Metric
                        label="Occupancy now"
                        value={`${metrics.occupancyPercent}%`}
                    />
                    <Metric label="Bookings" value={String(metrics.bookings)} />
                    <Metric label="Orders" value={String(metrics.orders)} />
                    <Metric
                        label="Room charges"
                        value={money(metrics.roomCharges)}
                    />
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <ChartCard
                        title="Revenue & orders"
                        subtitle={`Last ${days} days`}
                    >
                        <ResponsiveContainer width="100%" height="100%">
                            <BarChart
                                data={series}
                                margin={{
                                    top: 8,
                                    right: 8,
                                    bottom: 8,
                                    left: 8,
                                }}
                            >
                                <CartesianGrid
                                    strokeDasharray="3 3"
                                    vertical={false}
                                />
                                <XAxis
                                    dataKey="date"
                                    fontSize={10}
                                    tickLine={false}
                                    axisLine={false}
                                />
                                <YAxis
                                    fontSize={10}
                                    tickLine={false}
                                    axisLine={false}
                                />
                                <Tooltip
                                    formatter={(value, name) =>
                                        name === 'revenue'
                                            ? money(Number(value))
                                            : Number(value)
                                    }
                                />
                                <Legend />
                                <Bar
                                    dataKey="revenue"
                                    fill="var(--primary, #0f172a)"
                                    radius={[3, 3, 0, 0]}
                                />
                                <Bar
                                    dataKey="orders"
                                    fill="#2563eb"
                                    radius={[3, 3, 0, 0]}
                                />
                            </BarChart>
                        </ResponsiveContainer>
                    </ChartCard>

                    <ChartCard
                        title="Occupancy over time"
                        subtitle="Percent of rooms occupied nightly"
                    >
                        <ResponsiveContainer width="100%" height="100%">
                            <LineChart
                                data={occupancySeries}
                                margin={{
                                    top: 8,
                                    right: 8,
                                    bottom: 8,
                                    left: 8,
                                }}
                            >
                                <CartesianGrid
                                    strokeDasharray="3 3"
                                    vertical={false}
                                />
                                <XAxis
                                    dataKey="date"
                                    fontSize={10}
                                    tickLine={false}
                                    axisLine={false}
                                />
                                <YAxis
                                    fontSize={10}
                                    tickLine={false}
                                    axisLine={false}
                                    domain={[0, 100]}
                                />
                                <Tooltip
                                    formatter={(value, name) =>
                                        name === 'occupancy'
                                            ? `${Number(value)}%`
                                            : Number(value)
                                    }
                                />
                                <Line
                                    type="monotone"
                                    dataKey="occupancy"
                                    stroke="#16a34a"
                                    strokeWidth={2}
                                    dot={false}
                                />
                            </LineChart>
                        </ResponsiveContainer>
                    </ChartCard>
                </div>

                <div className="grid gap-4 xl:grid-cols-3">
                    <ChartCard title="Bookings by source">
                        {bookingsBySource.length === 0 ? (
                            <EmptyChart />
                        ) : (
                            <ResponsiveContainer width="100%" height="100%">
                                <PieChart>
                                    <Pie
                                        data={bookingsBySource}
                                        dataKey="count"
                                        nameKey="source"
                                        outerRadius={80}
                                        label={(entry) =>
                                            String(
                                                (entry as { source?: string })
                                                    .source ?? '',
                                            )
                                        }
                                    >
                                        {bookingsBySource.map((row, index) => (
                                            <Cell
                                                key={row.source}
                                                fill={
                                                    COLORS[
                                                        index % COLORS.length
                                                    ]
                                                }
                                            />
                                        ))}
                                    </Pie>
                                    <Tooltip />
                                </PieChart>
                            </ResponsiveContainer>
                        )}
                    </ChartCard>
                    <ChartCard title="Sales by payment method">
                        {salesByMethod.length === 0 ? (
                            <EmptyChart />
                        ) : (
                            <ResponsiveContainer width="100%" height="100%">
                                <PieChart>
                                    <Pie
                                        data={salesByMethod}
                                        dataKey="total"
                                        nameKey="method"
                                        outerRadius={80}
                                        label={(entry) =>
                                            String(
                                                (entry as { method?: string })
                                                    .method ?? '',
                                            )
                                        }
                                    >
                                        {salesByMethod.map((row, index) => (
                                            <Cell
                                                key={row.method}
                                                fill={
                                                    COLORS[
                                                        index % COLORS.length
                                                    ]
                                                }
                                            />
                                        ))}
                                    </Pie>
                                    <Tooltip
                                        formatter={(value) =>
                                            money(Number(value))
                                        }
                                    />
                                </PieChart>
                            </ResponsiveContainer>
                        )}
                    </ChartCard>
                    <ChartCard title="Restaurant sales by channel">
                        {restaurantSalesByChannel.length === 0 ? (
                            <EmptyChart />
                        ) : (
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart
                                    data={restaurantSalesByChannel}
                                    margin={{
                                        top: 8,
                                        right: 8,
                                        bottom: 8,
                                        left: 8,
                                    }}
                                >
                                    <CartesianGrid
                                        strokeDasharray="3 3"
                                        vertical={false}
                                    />
                                    <XAxis
                                        dataKey="label"
                                        fontSize={11}
                                        tickLine={false}
                                        axisLine={false}
                                    />
                                    <YAxis
                                        fontSize={10}
                                        tickLine={false}
                                        axisLine={false}
                                    />
                                    <Tooltip
                                        formatter={(value) =>
                                            money(Number(value))
                                        }
                                    />
                                    <Bar
                                        dataKey="total"
                                        fill="#7c3aed"
                                        radius={[3, 3, 0, 0]}
                                    />
                                </BarChart>
                            </ResponsiveContainer>
                        )}
                    </ChartCard>
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <ChartCard title="Today's sales by hour">
                        <ResponsiveContainer width="100%" height="100%">
                            <BarChart
                                data={salesByHour}
                                margin={{
                                    top: 8,
                                    right: 8,
                                    bottom: 8,
                                    left: 8,
                                }}
                            >
                                <CartesianGrid
                                    strokeDasharray="3 3"
                                    vertical={false}
                                />
                                <XAxis
                                    dataKey="hour"
                                    fontSize={10}
                                    tickLine={false}
                                    axisLine={false}
                                    interval={3}
                                />
                                <YAxis
                                    fontSize={10}
                                    tickLine={false}
                                    axisLine={false}
                                />
                                <Tooltip
                                    formatter={(value) => money(Number(value))}
                                />
                                <Bar
                                    dataKey="total"
                                    fill="#16a34a"
                                    radius={[3, 3, 0, 0]}
                                />
                            </BarChart>
                        </ResponsiveContainer>
                    </ChartCard>
                    <ChartCard title="Restaurant sales by category">
                        {restaurantSalesByCategory.length === 0 ? (
                            <EmptyChart />
                        ) : (
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart
                                    data={restaurantSalesByCategory}
                                    margin={{
                                        top: 8,
                                        right: 8,
                                        bottom: 8,
                                        left: 8,
                                    }}
                                >
                                    <CartesianGrid
                                        strokeDasharray="3 3"
                                        vertical={false}
                                    />
                                    <XAxis
                                        dataKey="label"
                                        fontSize={10}
                                        tickLine={false}
                                        axisLine={false}
                                    />
                                    <YAxis
                                        fontSize={10}
                                        tickLine={false}
                                        axisLine={false}
                                    />
                                    <Tooltip
                                        formatter={(value) =>
                                            money(Number(value))
                                        }
                                    />
                                    <Bar
                                        dataKey="total"
                                        fill="#0ea5e9"
                                        radius={[3, 3, 0, 0]}
                                    />
                                </BarChart>
                            </ResponsiveContainer>
                        )}
                    </ChartCard>
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <div className="theme-card p-4">
                        <h2 className="mb-4 font-medium">Bookings by status</h2>
                        <div className="space-y-2 text-sm">
                            {bookingsByStatus.map((row) => (
                                <div
                                    key={row.status}
                                    className="flex items-center justify-between border-b py-1 last:border-0"
                                >
                                    <span>{row.status}</span>
                                    <span className="font-medium">
                                        {row.count}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                    <div className="theme-card p-4">
                        <h2 className="mb-4 font-medium">Top menu items</h2>
                        <table className="w-full text-sm">
                            <thead className="text-left text-muted-foreground">
                                <tr>
                                    <th className="py-2">Item</th>
                                    <th className="py-2 text-right">Qty</th>
                                    <th className="py-2 text-right">Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                {topMenuItems.length === 0 ? (
                                    <tr>
                                        <td
                                            className="py-4 text-muted-foreground"
                                            colSpan={3}
                                        >
                                            No order data yet.
                                        </td>
                                    </tr>
                                ) : (
                                    topMenuItems.map((item) => (
                                        <tr
                                            key={item.name}
                                            className="border-t"
                                        >
                                            <td className="py-2">
                                                {item.name}
                                            </td>
                                            <td className="py-2 text-right">
                                                {item.qty}
                                            </td>
                                            <td className="py-2 text-right">
                                                {money(item.total)}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </>
    );
}

function Metric({ label, value }: { label: string; value: string }) {
    return <StatCard label={label} value={value} />;
}

function ChartCard({
    title,
    subtitle,
    children,
}: {
    title: string;
    subtitle?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="theme-card p-4">
            <div className="mb-4 flex items-center justify-between">
                <h2 className="font-medium">{title}</h2>
                {subtitle ? (
                    <span className="text-xs text-muted-foreground">
                        {subtitle}
                    </span>
                ) : null}
            </div>
            <div className="h-72">{children}</div>
        </div>
    );
}

function EmptyChart() {
    return (
        <div className="flex h-full items-center justify-center text-sm text-muted-foreground">
            No data for this period.
        </div>
    );
}

ReportsIndex.layout = { breadcrumbs: [{ title: 'Reports' }] };
