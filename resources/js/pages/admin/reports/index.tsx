import { Form, Head, Link } from '@inertiajs/react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Legend,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as pos } from '@/routes/admin/pos';
import { index as reports } from '@/routes/admin/reports';

type Props = {
    days: number;
    metrics: {
        revenue: number;
        occupancyPercent: number;
        bookings: number;
        orders: number;
        roomCharges: number;
        openShiftId: number | null;
    };
    series: Array<{ date: string; revenue: number; orders: number }>;
    bookingsByStatus: Array<{ status: string; count: number }>;
    salesByMethod: Array<{ method: string; total: number }>;
    salesByHour: Array<{ hour: string; total: number }>;
    topMenuItems: Array<{ name: string; qty: number; total: number }>;
};

const COLORS = ['#0f172a', '#2563eb', '#16a34a', '#f59e0b', '#dc2626', '#7c3aed'];

function money(amount: number): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function ReportsIndex({
    days,
    metrics,
    series,
    bookingsByStatus,
    salesByMethod,
    salesByHour,
    topMenuItems,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Reports" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Reports"
                        description="Revenue, occupancy and restaurant performance for this hotel."
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Form {...reports.form(slug)} className="flex items-center gap-2">
                            <select
                                name="days"
                                defaultValue={String(days)}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="7">Last 7 days</option>
                                <option value="30">Last 30 days</option>
                                <option value="90">Last 90 days</option>
                            </select>
                            <Button type="submit" variant="outline">Apply</Button>
                        </Form>
                        <Button asChild variant="outline">
                            <Link href={pos.url()}>POS shift</Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <Metric label={`Revenue (${days}d)`} value={money(metrics.revenue)} />
                    <Metric label="Occupancy" value={`${metrics.occupancyPercent}%`} />
                    <Metric label="Bookings" value={String(metrics.bookings)} />
                    <Metric label="Orders" value={String(metrics.orders)} />
                    <Metric label="Room charges" value={money(metrics.roomCharges)} />
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <div className="rounded-lg border p-4">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="font-medium">Revenue &amp; orders</h2>
                            <span className="text-xs text-muted-foreground">Last {days} days</span>
                        </div>
                        <div className="h-72">
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart data={series} margin={{ top: 8, right: 8, bottom: 8, left: 8 }}>
                                    <CartesianGrid strokeDasharray="3 3" vertical={false} />
                                    <XAxis dataKey="date" fontSize={10} tickLine={false} axisLine={false} />
                                    <YAxis fontSize={10} tickLine={false} axisLine={false} />
                                    <Tooltip formatter={(value, name) => name === 'revenue' ? money(Number(value)) : Number(value)} />
                                    <Legend />
                                    <Bar dataKey="revenue" fill="var(--primary, #0f172a)" radius={[3, 3, 0, 0]} />
                                    <Bar dataKey="orders" fill="#2563eb" radius={[3, 3, 0, 0]} />
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                    </div>

                    <div className="rounded-lg border p-4">
                        <h2 className="mb-4 font-medium">Sales by payment method</h2>
                        <div className="h-72">
                            {salesByMethod.length === 0 ? (
                                <EmptyChart />
                            ) : (
                                <ResponsiveContainer width="100%" height="100%">
                                    <PieChart>
                                        <Pie
                                            data={salesByMethod}
                                            dataKey="total"
                                            nameKey="method"
                                            cx="50%"
                                            cy="50%"
                                            outerRadius={90}
                                            label={(entry) => entry.method}
                                        >
                                            {salesByMethod.map((row, index) => (
                                                <Cell key={row.method} fill={COLORS[index % COLORS.length]} />
                                            ))}
                                        </Pie>
                                        <Tooltip formatter={(value) => money(Number(value))} />
                                    </PieChart>
                                </ResponsiveContainer>
                            )}
                        </div>
                    </div>
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <div className="rounded-lg border p-4">
                        <h2 className="mb-4 font-medium">Today's sales by hour</h2>
                        <div className="h-64">
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart data={salesByHour} margin={{ top: 8, right: 8, bottom: 8, left: 8 }}>
                                    <CartesianGrid strokeDasharray="3 3" vertical={false} />
                                    <XAxis dataKey="hour" fontSize={10} tickLine={false} axisLine={false} interval={3} />
                                    <YAxis fontSize={10} tickLine={false} axisLine={false} />
                                    <Tooltip formatter={(value) => money(Number(value))} />
                                    <Bar dataKey="total" fill="#16a34a" radius={[3, 3, 0, 0]} />
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                    </div>

                    <div className="rounded-lg border p-4">
                        <h2 className="mb-4 font-medium">Bookings by status</h2>
                        <div className="h-64">
                            {bookingsByStatus.every((row) => row.count === 0) ? (
                                <EmptyChart />
                            ) : (
                                <ResponsiveContainer width="100%" height="100%">
                                    <PieChart>
                                        <Pie
                                            data={bookingsByStatus.filter((row) => row.count > 0)}
                                            dataKey="count"
                                            nameKey="status"
                                            cx="50%"
                                            cy="50%"
                                            outerRadius={90}
                                            label={({ name, value }) => `${name}: ${value}`}
                                        >
                                            {bookingsByStatus
                                                .filter((row) => row.count > 0)
                                                .map((row, index) => (
                                                    <Cell key={row.status} fill={COLORS[index % COLORS.length]} />
                                                ))}
                                        </Pie>
                                        <Tooltip />
                                    </PieChart>
                                </ResponsiveContainer>
                            )}
                        </div>
                    </div>
                </div>

                <div className="rounded-lg border p-4">
                    <h2 className="mb-4 font-medium">Top menu items</h2>
                    <table className="w-full text-sm">
                        <thead className="text-left text-muted-foreground">
                            <tr><th className="py-2">Item</th><th className="py-2 text-right">Qty</th><th className="py-2 text-right">Revenue</th></tr>
                        </thead>
                        <tbody>
                            {topMenuItems.length === 0 ? (
                                <tr><td className="py-4 text-muted-foreground" colSpan={3}>No order data yet.</td></tr>
                            ) : topMenuItems.map((item) => (
                                <tr key={item.name} className="border-t">
                                    <td className="py-2">{item.name}</td>
                                    <td className="py-2 text-right">{item.qty}</td>
                                    <td className="py-2 text-right">{money(item.total)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

function Metric({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border p-4">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-2 text-2xl font-semibold">{value}</p>
        </div>
    );
}

function EmptyChart() {
    return <div className="flex h-full items-center justify-center text-sm text-muted-foreground">No data for this period.</div>;
}

ReportsIndex.layout = { breadcrumbs: [{ title: 'Reports' }] };
