import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Download, Plus } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public/layout';
import * as walletRoutes from '@/routes/public/wallet';
import type {
    Option,
    Paginator,
    WalletRules,
    WalletSummary,
    WalletTopupData,
    WalletTransactionData,
} from '@/types/wallets';

type Props = {
    hotelSlug: string;
    wallet: WalletSummary;
    transactions: Paginator<WalletTransactionData>;
    topups: WalletTopupData[];
    filters: { type: string; category: string };
    types: Option[];
    categories: Option[];
    rules: WalletRules;
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export default function WalletIndex({
    hotelSlug,
    wallet,
    transactions,
    topups,
    filters,
    types,
    categories,
    rules,
}: Props) {
    const page = usePage();
    const hotel = page.props.hotel!;

    return (
        <PublicLayout title="My wallet">
            <Head title="My wallet" />
            <div className="mx-auto max-w-5xl space-y-8 px-4 py-12 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title="My wallet"
                        description={`Your wallet at ${hotel.name}. Funds here cannot be used at other hotels.`}
                    />
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <a href={walletRoutes.statement.url(hotelSlug)}>
                                <Download className="mr-2 h-4 w-4" />
                                Statement
                            </a>
                        </Button>
                        {rules.enabled ? (
                            <Button asChild>
                                <Link href={walletRoutes.topup.url(hotelSlug)}>
                                    <Plus className="mr-2 h-4 w-4" />
                                    Fund wallet
                                </Link>
                            </Button>
                        ) : null}
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="rounded-xl border bg-card p-5 sm:col-span-2">
                        <p className="text-sm text-muted-foreground">
                            Available balance
                        </p>
                        <p className="mt-2 text-4xl font-bold">
                            {money(wallet.balance, wallet.currency)}
                        </p>
                        <div className="mt-3 flex items-center gap-2">
                            <Badge
                                variant={
                                    wallet.status === 'active'
                                        ? 'default'
                                        : 'secondary'
                                }
                            >
                                {wallet.statusLabel}
                            </Badge>
                            <span className="text-xs text-muted-foreground">
                                Max balance{' '}
                                {money(rules.maxBalance, wallet.currency)}
                            </span>
                        </div>
                    </div>
                    <div className="rounded-xl border bg-card p-5">
                        <p className="font-medium">Wallet PIN</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {wallet.hasPin
                                ? 'A PIN is set on this wallet.'
                                : 'No PIN has been set yet.'}
                        </p>
                        <Form
                            {...walletRoutes.pin.form(hotelSlug)}
                            className="mt-3 space-y-2"
                        >
                            {({ errors: pinErrors, processing }) => (
                                <>
                                    <div className="flex gap-2">
                                        <Input
                                            name="pin"
                                            type="password"
                                            inputMode="numeric"
                                            placeholder="4–6 digits"
                                            minLength={4}
                                            maxLength={6}
                                            required
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Save
                                        </Button>
                                    </div>
                                    <InputError message={pinErrors.pin} />
                                </>
                            )}
                        </Form>
                    </div>
                </div>

                {topups.length > 0 ? (
                    <section className="space-y-3">
                        <h2 className="text-lg font-semibold">
                            Recent top-ups
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {topups.map((topup) => (
                                <div
                                    key={topup.id}
                                    className="theme-card p-4 text-sm"
                                >
                                    <div className="flex justify-between gap-2">
                                        <span className="font-medium">
                                            {money(
                                                topup.amount,
                                                wallet.currency,
                                            )}
                                        </span>
                                        <Badge
                                            variant={
                                                topup.status === 'successful'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {topup.statusLabel}
                                        </Badge>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {topup.provider ?? 'Online'} ·{' '}
                                        {topup.createdAt}
                                    </p>
                                    {topup.bonus > 0 ? (
                                        <p className="mt-1 text-xs text-green-600">
                                            +
                                            {money(
                                                topup.bonus,
                                                wallet.currency,
                                            )}{' '}
                                            bonus
                                        </p>
                                    ) : null}
                                </div>
                            ))}
                        </div>
                    </section>
                ) : null}

                <section className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold">Transactions</h2>
                        <form className="flex flex-wrap gap-2" method="get">
                            <select
                                name="type"
                                defaultValue={filters.type}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="">All movements</option>
                                {types.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </select>
                            <select
                                name="category"
                                defaultValue={filters.category}
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="">All categories</option>
                                {categories.map((category) => (
                                    <option
                                        key={category.value}
                                        value={category.value}
                                    >
                                        {category.label}
                                    </option>
                                ))}
                            </select>
                            <Button type="submit" size="sm" variant="outline">
                                Filter
                            </Button>
                        </form>
                    </div>

                    <div className="theme-table-wrap">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Reference
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Details
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Amount
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Balance
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {transactions.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-4 py-10 text-center text-muted-foreground"
                                        >
                                            No transactions yet. Fund your
                                            wallet to get started.
                                        </td>
                                    </tr>
                                ) : (
                                    transactions.data.map((transaction) => (
                                        <tr
                                            key={transaction.id}
                                            className="border-t align-top"
                                        >
                                            <td className="px-4 py-3">
                                                <p className="font-mono text-xs">
                                                    {transaction.reference}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {transaction.createdAt}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium">
                                                    {transaction.categoryLabel}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {transaction.description ??
                                                        '—'}
                                                </p>
                                            </td>
                                            <td
                                                className={`px-4 py-3 text-right font-medium ${
                                                    transaction.type ===
                                                    'credit'
                                                        ? 'text-green-600'
                                                        : 'text-red-600'
                                                }`}
                                            >
                                                {transaction.type === 'credit'
                                                    ? '+'
                                                    : '−'}
                                                {money(
                                                    transaction.amount,
                                                    wallet.currency,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {money(
                                                    transaction.balanceAfter,
                                                    wallet.currency,
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {transactions.links.length > 2 ? (
                        <div className="flex flex-wrap gap-2">
                            {transactions.links.map((link, index) => (
                                <Button
                                    key={`${link.label}-${index}`}
                                    asChild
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
                </section>
            </div>
        </PublicLayout>
    );
}
