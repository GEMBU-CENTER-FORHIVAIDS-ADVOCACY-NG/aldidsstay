import { Form, Head, Link } from '@inertiajs/react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard, portfolio } from '@/routes';
import type { Paginator } from '@/types/wallets';

type Hotel = {
    id: number;
    name: string;
    slug: string;
    city: string | null;
    currency: string;
    revenue: number;
    occupancyPercent: number;
    roomsOccupied: number;
    roomsTotal: number;
    bookings: number;
    orders: number;
    series: Array<{ date: string; revenue: number }>;
};

type Props = {
    hotels: Paginator<Hotel>;
    revenueSeries: Array<{ date: string; revenue: number }>;
    days: number;
    totals: {
        revenue: number;
        hotels: number;
        bookings: number;
        orders: number;
    };
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function PortfolioIndex({
    hotels,
    revenueSeries,
    days,
    totals,
}: Props) {
    const series = revenueSeries.map(({ date, revenue }) => ({
        date: date.slice(5),
        revenue,
    }));
    const currency = hotels.data[0]?.currency ?? 'NGN';

    return (
        <>
            <Head title="Portfolio" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title="Portfolio"
                        description="Performance across every hotel you own."
                    />
                    <Form
                        {...portfolio.form()}
                        className="flex items-center gap-2"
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
                        <Button type="submit" variant="outline">
                            Apply
                        </Button>
                    </Form>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Metric label="Hotels" value={String(totals.hotels)} />
                    <Metric
                        label={`Revenue (${days}d)`}
                        value={money(totals.revenue, currency)}
                    />
                    <Metric
                        label="Active bookings"
                        value={String(totals.bookings)}
                    />
                    <Metric label="Orders" value={String(totals.orders)} />
                </div>

                <div className="theme-card p-4">
                    <h2 className="mb-4 font-medium">Revenue trend</h2>
                    <div className="h-64">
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
                                    fontSize={11}
                                    tickLine={false}
                                    axisLine={false}
                                />
                                <YAxis
                                    fontSize={11}
                                    tickLine={false}
                                    axisLine={false}
                                />
                                <Tooltip
                                    formatter={(value) =>
                                        money(Number(value), currency)
                                    }
                                />
                                <Bar
                                    dataKey="revenue"
                                    fill="var(--primary, #0f172a)"
                                    radius={[4, 4, 0, 0]}
                                />
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    {hotels.data.length === 0 ? (
                        <div className="theme-card p-6 text-sm text-muted-foreground xl:col-span-2">
                            You do not own any hotels yet.
                        </div>
                    ) : (
                        hotels.data.map((hotel) => (
                            <div
                                key={hotel.id}
                                className="theme-card space-y-4 p-4"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <h3 className="font-medium">
                                            {hotel.name}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {hotel.city ?? '—'}
                                        </p>
                                    </div>
                                    <Badge variant="secondary">
                                        {hotel.occupancyPercent}% occupied
                                    </Badge>
                                </div>

                                <div className="grid grid-cols-3 gap-3 text-sm">
                                    <div>
                                        <p className="text-muted-foreground">
                                            Revenue
                                        </p>
                                        <p className="font-medium">
                                            {money(
                                                hotel.revenue,
                                                hotel.currency,
                                            )}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground">
                                            Rooms
                                        </p>
                                        <p className="font-medium">
                                            {hotel.roomsOccupied}/
                                            {hotel.roomsTotal}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground">
                                            Bookings
                                        </p>
                                        <p className="font-medium">
                                            {hotel.bookings}
                                        </p>
                                    </div>
                                </div>

                                <div className="h-28">
                                    <ResponsiveContainer
                                        width="100%"
                                        height="100%"
                                    >
                                        <BarChart
                                            data={hotel.series.map((point) => ({
                                                date: point.date.slice(5),
                                                revenue: point.revenue,
                                            }))}
                                        >
                                            <XAxis dataKey="date" hide />
                                            <Tooltip
                                                formatter={(value) =>
                                                    money(
                                                        Number(value),
                                                        hotel.currency,
                                                    )
                                                }
                                            />
                                            <Bar
                                                dataKey="revenue"
                                                fill="var(--primary, #0f172a)"
                                                radius={[3, 3, 0, 0]}
                                            />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </div>

                                <Button asChild size="sm" variant="outline">
                                    <Link href={dashboard(hotel.slug)}>
                                        Open hotel
                                    </Link>
                                </Button>
                            </div>
                        ))
                    )}
                </div>
                <PaginationControls
                    links={hotels.links}
                    from={hotels.from}
                    to={hotels.to}
                    total={hotels.total}
                    label="hotels"
                />
            </div>
        </>
    );
}

function Metric({ label, value }: { label: string; value: string }) {
    return <StatCard label={label} value={value} />;
}

PortfolioIndex.layout = { breadcrumbs: [{ title: 'Portfolio' }] };
