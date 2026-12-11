import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    adjust,
    freeze,
    index as wallets,
    topup,
    unfreeze,
} from '@/routes/admin/wallets';
import type {
    WalletAdjustmentData,
    WalletSummary,
    WalletWithdrawalData,
    WalletTopupData,
    WalletTransactionData,
} from '@/types/wallets';

type Holder = {
    name: string;
    email: string | null;
    phone: string | null;
};

type Props = {
    wallet: WalletSummary;
    holder: Holder;
    transactions: WalletTransactionData[];
    topups: WalletTopupData[];
    adjustments: WalletAdjustmentData[];
    withdrawals: WalletWithdrawalData[];
    rules: { enabled: boolean };
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export default function WalletShow({
    wallet,
    holder,
    transactions,
    topups,
    adjustments,
    withdrawals,
    rules,
}: Props) {
    const slug = useCurrentTeamSlug();
    const isFrozen = wallet.status === 'frozen';

    return (
        <>
            <Head title={`Wallet · ${holder.name}`} />

            <div className="space-y-6 p-4">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={wallets.url(slug)}>
                        <ArrowLeft className="mr-2 h-4 w-4" /> All wallets
                    </Link>
                </Button>

                <Heading
                    title={holder.name}
                    description="Ledger, top-ups and staff actions for this guest wallet."
                />

                <div className="grid gap-4 lg:grid-cols-3">
                    <div className="theme-stat p-5 lg:col-span-2">
                        <p className="theme-stat-label">Available balance</p>
                        <p className="theme-stat-value text-3xl font-bold">
                            {money(wallet.balance, wallet.currency)}
                        </p>
                        <div className="mt-3 flex flex-wrap items-center gap-3 text-sm">
                            <Badge
                                variant={
                                    wallet.status === 'active'
                                        ? 'default'
                                        : 'secondary'
                                }
                            >
                                {wallet.statusLabel}
                            </Badge>
                            <span className="text-muted-foreground">
                                {holder.email ??
                                    holder.phone ??
                                    'No contact details'}
                            </span>
                        </div>
                    </div>

                    <div className="theme-card p-5">
                        <p className="font-medium">Wallet rules</p>
                        <p className="mt-2 text-sm text-muted-foreground">
                            Online top-ups{' '}
                            {rules.enabled ? 'enabled' : 'disabled'}.
                        </p>
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <div className="theme-card p-5">
                        <h2 className="font-semibold">Fund wallet</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Record a cash, bank transfer or POS deposit at the
                            front desk.
                        </p>
                        <Form
                            {...topup.form([slug, wallet.id])}
                            className="mt-4 space-y-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="topup-amount">
                                            Amount
                                        </Label>
                                        <Input
                                            id="topup-amount"
                                            name="amount"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            required
                                        />
                                        <InputError message={errors.amount} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="topup-method">
                                            Method
                                        </Label>
                                        <select
                                            id="topup-method"
                                            name="method"
                                            defaultValue="cash"
                                            className="rounded-md border bg-background px-3 py-2 text-sm"
                                        >
                                            <option value="cash">Cash</option>
                                            <option value="bank_transfer">
                                                Bank transfer
                                            </option>
                                            <option value="pos">POS</option>
                                        </select>
                                        <InputError message={errors.method} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="topup-reason">
                                            Note (optional)
                                        </Label>
                                        <Input
                                            id="topup-reason"
                                            name="reason"
                                            maxLength={255}
                                            placeholder="e.g. Deposit at reception"
                                        />
                                        <InputError message={errors.reason} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        Fund wallet
                                    </Button>
                                </>
                            )}
                        </Form>
                    </div>

                    <div className="theme-card p-5">
                        <h2 className="font-semibold">Manual adjustment</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Credit or debit the wallet with a required reason.
                        </p>
                        <Form
                            {...adjust.form([slug, wallet.id])}
                            className="mt-4 space-y-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="adjust-direction">
                                            Direction
                                        </Label>
                                        <select
                                            id="adjust-direction"
                                            name="direction"
                                            defaultValue="credit"
                                            className="rounded-md border bg-background px-3 py-2 text-sm"
                                        >
                                            <option value="credit">
                                                Credit
                                            </option>
                                            <option value="debit">Debit</option>
                                        </select>
                                        <InputError
                                            message={errors.direction}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="adjust-amount">
                                            Amount
                                        </Label>
                                        <Input
                                            id="adjust-amount"
                                            name="amount"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            required
                                        />
                                        <InputError message={errors.amount} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="adjust-reason">
                                            Reason
                                        </Label>
                                        <Input
                                            id="adjust-reason"
                                            name="reason"
                                            maxLength={500}
                                            required
                                        />
                                        <InputError message={errors.reason} />
                                        <InputError
                                            message={errors.adjustment}
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Apply adjustment
                                    </Button>
                                </>
                            )}
                        </Form>
                    </div>
                </div>

                <div className="theme-card p-5">
                    <h2 className="font-semibold">Account status</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {isFrozen
                            ? `Spending is paused until the wallet is unfrozen.${wallet.freezeReason ? ` Reason: ${wallet.freezeReason}` : ''}`
                            : 'Freeze this wallet to block all spending immediately.'}
                    </p>
                    {isFrozen ? (
                        <Form
                            {...unfreeze.form([slug, wallet.id])}
                            className="mt-4"
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={processing}
                                >
                                    Unfreeze wallet
                                </Button>
                            )}
                        </Form>
                    ) : (
                        <Form
                            {...freeze.form([slug, wallet.id])}
                            className="mt-4 max-w-md space-y-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="freeze-reason">
                                            Reason
                                        </Label>
                                        <Input
                                            id="freeze-reason"
                                            name="reason"
                                            maxLength={500}
                                            placeholder="e.g. Suspected fraudulent top-up"
                                            required
                                        />
                                        <InputError message={errors.reason} />
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        Freeze wallet
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </div>

                <Separator />

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Ledger</h2>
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
                                {transactions.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={4}
                                        >
                                            No transactions yet.
                                        </td>
                                    </tr>
                                ) : (
                                    transactions.map((transaction) => (
                                        <tr
                                            className="border-t align-top"
                                            key={transaction.id}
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
                                                    {transaction.createdBy
                                                        ? ` · ${transaction.createdBy}`
                                                        : ''}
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
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="space-y-3">
                        <h2 className="text-lg font-semibold">Top-ups</h2>
                        <div className="theme-card divide-y">
                            {topups.length === 0 ? (
                                <p className="p-4 text-sm text-muted-foreground">
                                    No top-ups recorded.
                                </p>
                            ) : (
                                topups.map((topup) => (
                                    <div
                                        key={topup.id}
                                        className="flex items-center justify-between gap-3 p-4 text-sm"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {money(
                                                    topup.amount,
                                                    wallet.currency,
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {topup.createdAt}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Badge
                                                variant={
                                                    topup.status ===
                                                    'successful'
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {topup.statusLabel}
                                            </Badge>
                                            <a
                                                href={`/${slug}/wallets/${wallet.id}/topups/${topup.id}/receipt`}
                                                className="text-xs underline"
                                            >
                                                Receipt
                                            </a>
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                    </section>

                    <section className="space-y-3">
                        <h2 className="text-lg font-semibold">Adjustments</h2>
                        <div className="theme-card divide-y">
                            {adjustments.length === 0 ? (
                                <p className="p-4 text-sm text-muted-foreground">
                                    No adjustments recorded.
                                </p>
                            ) : (
                                adjustments.map((adjustment) => (
                                    <div
                                        key={adjustment.id}
                                        className="p-4 text-sm"
                                    >
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="font-medium">
                                                {adjustment.type === 'credit'
                                                    ? '+'
                                                    : '−'}
                                                {money(
                                                    adjustment.amount,
                                                    wallet.currency,
                                                )}
                                            </p>
                                            <Badge variant="secondary">
                                                {adjustment.status}
                                            </Badge>
                                        </div>
                                        <p className="mt-1 text-muted-foreground">
                                            {adjustment.reason}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Requested by{' '}
                                            {adjustment.requestedBy ?? 'staff'}
                                            {adjustment.approvedBy
                                                ? ` · Approved by ${adjustment.approvedBy}`
                                                : ''}
                                        </p>
                                        {adjustment.status === 'pending' &&
                                        adjustment.canApprove ? (
                                            <div className="mt-2 flex gap-2">
                                                <Form
                                                    method="post"
                                                    action={`/${slug}/wallets/${wallet.id}/adjustments/${adjustment.id}/approve`}
                                                >
                                                    {({ processing }) => (
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Approve
                                                        </Button>
                                                    )}
                                                </Form>
                                                <Form
                                                    method="post"
                                                    action={`/${slug}/wallets/${wallet.id}/adjustments/${adjustment.id}/reject`}
                                                >
                                                    {({ processing }) => (
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            variant="destructive"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Reject
                                                        </Button>
                                                    )}
                                                </Form>
                                            </div>
                                        ) : null}
                                    </div>
                                ))
                            )}
                        </div>
                    </section>
                </div>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Withdrawals</h2>
                    <div className="theme-card divide-y">
                        {withdrawals.length === 0 ? (
                            <p className="p-4 text-sm text-muted-foreground">
                                No withdrawal requests.
                            </p>
                        ) : (
                            withdrawals.map((withdrawal) => (
                                <div
                                    key={withdrawal.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {money(
                                                withdrawal.amount,
                                                wallet.currency,
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {withdrawal.bankName ?? ''} ·{' '}
                                            {withdrawal.accountNumber ?? ''} ·{' '}
                                            {withdrawal.accountName ?? ''} ·{' '}
                                            {withdrawal.createdAt ?? ''}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge variant="secondary">
                                            {withdrawal.statusLabel}
                                        </Badge>
                                        {withdrawal.status === 'pending' && (
                                            <>
                                                <Form
                                                    method="post"
                                                    action={`/${slug}/wallets/${wallet.id}/withdrawals/${withdrawal.id}/approve`}
                                                >
                                                    {({ processing }) => (
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Approve &amp; debit
                                                        </Button>
                                                    )}
                                                </Form>
                                                <Form
                                                    method="post"
                                                    action={`/${slug}/wallets/${wallet.id}/withdrawals/${withdrawal.id}/reject`}
                                                >
                                                    {({ processing }) => (
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            variant="destructive"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Reject
                                                        </Button>
                                                    )}
                                                </Form>
                                            </>
                                        )}
                                        {withdrawal.status === 'approved' && (
                                            <Form
                                                method="post"
                                                action={`/${slug}/wallets/${wallet.id}/withdrawals/${withdrawal.id}/pay`}
                                            >
                                                {({ processing }) => (
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={processing}
                                                    >
                                                        Mark paid
                                                    </Button>
                                                )}
                                            </Form>
                                        )}
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}

WalletShow.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        { title: 'Wallets', href: wallets.url(props.currentTeam?.slug ?? '') },
        { title: 'Wallet detail' },
    ],
});
