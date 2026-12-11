import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as payments, refund } from '@/routes/admin/payments';
import type { Option } from '@/types/admin';

type PaymentData = {
    id: number;
    reference: string;
    gatewayReference: string | null;
    provider: string;
    providerLabel: string;
    status: string;
    statusLabel: string;
    amount: number;
    currency: string;
    paidAt: string | null;
    booking: string | null;
    refundable: boolean;
    refundToWallet: boolean;
    defaultRefundDestination: 'original' | 'wallet';
};

type Paginator<T> = {
    data: T[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    meta?: { total?: number };
};

type Props = {
    payments: Paginator<PaymentData>;
    filters: { status: string; provider: string; from: string; to: string };
    statuses: Option[];
    providers: Option[];
    summary: { collected: number; refunded: number; failed: number };
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export default function PaymentsIndex({
    payments: result,
    filters,
    statuses,
    providers,
    summary,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Payments" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Payments"
                    description="Review online collections and issue refunds for this hotel."
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <StatCard
                        label="Collected"
                        value={money(summary.collected, 'NGN')}
                    />
                    <StatCard
                        label="Refunded"
                        value={money(summary.refunded, 'NGN')}
                    />
                    <StatCard label="Failed attempts" value={summary.failed} />
                </div>

                <form className="flex flex-wrap gap-3" method="get">
                    <select
                        name="status"
                        defaultValue={filters.status}
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                    >
                        <option value="">All statuses</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>
                    <select
                        name="provider"
                        defaultValue={filters.provider}
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                    >
                        <option value="">All providers</option>
                        {providers.map((provider) => (
                            <option key={provider.value} value={provider.value}>
                                {provider.label}
                            </option>
                        ))}
                    </select>
                    <Input
                        type="date"
                        name="from"
                        defaultValue={filters.from}
                        className="w-44"
                        aria-label="From date"
                    />
                    <Input
                        type="date"
                        name="to"
                        defaultValue={filters.to}
                        className="w-44"
                        aria-label="To date"
                    />
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <a
                            href={`/${slug}/payments/export?${new URLSearchParams(
                                {
                                    ...(filters.status
                                        ? { status: filters.status }
                                        : {}),
                                    ...(filters.provider
                                        ? { provider: filters.provider }
                                        : {}),
                                    ...(filters.from
                                        ? { from: filters.from }
                                        : {}),
                                    ...(filters.to ? { to: filters.to } : {}),
                                },
                            ).toString()}`}
                        >
                            Export CSV
                        </a>
                    </Button>
                </form>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">
                                    Reference
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Booking
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Provider
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Amount
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Receipt
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Refund
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={7}
                                    >
                                        No payments found.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((payment) => (
                                    <tr
                                        className="border-t align-top"
                                        key={payment.id}
                                    >
                                        <td className="px-4 py-3">
                                            <p className="font-medium">
                                                {payment.reference}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {payment.gatewayReference ??
                                                    '—'}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            {payment.booking ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {payment.providerLabel}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    payment.status ===
                                                    'successful'
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {payment.statusLabel}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {money(
                                                payment.amount,
                                                payment.currency,
                                            )}
                                            <p className="text-xs font-normal text-muted-foreground">
                                                {payment.paidAt ?? 'Not paid'}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <a
                                                href={`/${slug}/payments/${payment.reference}/receipt`}
                                                className="text-sm underline"
                                            >
                                                PDF
                                            </a>
                                        </td>
                                        <td className="px-4 py-3">
                                            {payment.refundable ? (
                                                <details className="w-56">
                                                    <summary className="cursor-pointer text-sm">
                                                        Refund
                                                    </summary>
                                                    <Form
                                                        {...refund.form([
                                                            slug,
                                                            payment.reference,
                                                        ])}
                                                        className="mt-3 space-y-2"
                                                    >
                                                        {({
                                                            errors,
                                                            processing,
                                                        }) => (
                                                            <>
                                                                <Label
                                                                    htmlFor={`amount-${payment.id}`}
                                                                >
                                                                    Amount
                                                                </Label>
                                                                <Input
                                                                    id={`amount-${payment.id}`}
                                                                    name="amount"
                                                                    type="number"
                                                                    step="0.01"
                                                                    min="0.01"
                                                                    max={
                                                                        payment.amount
                                                                    }
                                                                    defaultValue={
                                                                        payment.amount
                                                                    }
                                                                />
                                                                <InputError
                                                                    message={
                                                                        errors.amount
                                                                    }
                                                                />
                                                                <Input
                                                                    name="reason"
                                                                    placeholder="Reason"
                                                                    maxLength={
                                                                        500
                                                                    }
                                                                />
                                                                <InputError
                                                                    message={
                                                                        errors.reason
                                                                    }
                                                                />
                                                                {payment.refundToWallet ? (
                                                                    <>
                                                                        <Label
                                                                            htmlFor={`destination-${payment.id}`}
                                                                        >
                                                                            Refund
                                                                            to
                                                                        </Label>
                                                                        <select
                                                                            id={`destination-${payment.id}`}
                                                                            name="destination"
                                                                            defaultValue={
                                                                                payment.defaultRefundDestination
                                                                            }
                                                                            className="rounded-md border bg-background px-3 py-2 text-sm"
                                                                        >
                                                                            <option value="original">
                                                                                Original
                                                                                payment
                                                                                method
                                                                            </option>
                                                                            <option value="wallet">
                                                                                Guest
                                                                                wallet
                                                                            </option>
                                                                        </select>
                                                                        <InputError
                                                                            message={
                                                                                errors.destination
                                                                            }
                                                                        />
                                                                    </>
                                                                ) : null}
                                                                <InputError
                                                                    message={
                                                                        errors.refund
                                                                    }
                                                                />
                                                                <Button
                                                                    size="sm"
                                                                    type="submit"
                                                                    variant="destructive"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    Issue refund
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                </details>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {result.links.length > 2 ? (
                    <div className="flex flex-wrap gap-2">
                        {result.links.map((link, index) => (
                            <Button
                                asChild
                                key={`${link.label}-${index}`}
                                size="sm"
                                variant={link.active ? 'default' : 'outline'}
                                disabled={!link.url}
                            >
                                {link.url ? (
                                    <Link href={link.url}>{link.label}</Link>
                                ) : (
                                    <span>{link.label}</span>
                                )}
                            </Button>
                        ))}
                    </div>
                ) : null}
            </div>
        </>
    );
}

PaymentsIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Payments',
            href: payments.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
