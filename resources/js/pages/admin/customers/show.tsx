import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { edit, index as customers } from '@/routes/admin/customers';
import { show as orderShow } from '@/routes/admin/orders';
import type { Paginator } from '@/types/wallets';

type OrderRow = {
    id: number;
    orderNumber: string;
    status: string;
    total: number;
    createdAt: string | null;
};
type Customer = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    notes: string | null;
    isActive: boolean;
    ordersCount: number | null;
    walletBalance: number | null;
    createdAt?: string | null;
};

function money(amount: number | null): string {
    if (amount === null) return '—';
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);
}

export default function CustomerShow({
    customer,
    orders,
}: {
    customer: Customer;
    orders: Paginator<OrderRow>;
}) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title={customer.name} />
            <div className="space-y-6 p-4">
                <Button variant="ghost" size="sm" asChild className="-ml-3">
                    <Link href={customers.url(slug)}>
                        <ArrowLeft className="mr-2 h-4 w-4" /> Customers
                    </Link>
                </Button>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-2">
                        <Heading
                            title={customer.name}
                            description={
                                customer.email ??
                                customer.phone ??
                                'Restaurant customer'
                            }
                        />
                        <div className="flex gap-2">
                            <Badge
                                variant={
                                    customer.isActive ? 'default' : 'secondary'
                                }
                            >
                                {customer.isActive ? 'Active' : 'Inactive'}
                            </Badge>
                            <Badge variant="outline">
                                Wallet: {money(customer.walletBalance)}
                            </Badge>
                        </div>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={edit.url([slug, customer.id])}>
                            <Pencil className="mr-2 size-4" />
                            Edit
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="theme-card space-y-2 p-4 text-sm">
                        <p>
                            <span className="text-muted-foreground">
                                Phone:
                            </span>{' '}
                            {customer.phone ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Email:
                            </span>{' '}
                            {customer.email ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Address:
                            </span>{' '}
                            {customer.address ?? '—'}
                        </p>
                    </div>
                    <div className="theme-card space-y-2 p-4 text-sm">
                        <p>
                            <span className="text-muted-foreground">
                                Orders:
                            </span>{' '}
                            {customer.ordersCount ?? 0}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Wallet balance:
                            </span>{' '}
                            {money(customer.walletBalance)}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                Notes:
                            </span>{' '}
                            {customer.notes ?? '—'}
                        </p>
                    </div>
                </div>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Order</th>
                                <th className="px-4 py-3 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Total
                                </th>
                                <th className="px-4 py-3 font-medium">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        No orders yet.
                                    </td>
                                </tr>
                            ) : (
                                orders.data.map((order) => (
                                    <tr key={order.id} className="border-t">
                                        <td className="px-4 py-3">
                                            <Link
                                                href={orderShow.url([
                                                    slug,
                                                    order.id,
                                                ])}
                                                className="font-medium hover:underline"
                                            >
                                                {order.orderNumber}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">
                                            {order.status}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {money(order.total)}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {order.createdAt ?? '—'}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
