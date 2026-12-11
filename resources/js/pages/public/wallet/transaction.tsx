import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public/layout';

type Props = {
    hotelSlug: string;
    wallet: { balance: number; currency: string; statusLabel: string };
    transaction: {
        reference: string;
        type: string | null;
        category: string | null;
        categoryLabel: string | null;
        amount: number;
        balanceAfter: number;
        balanceBefore: number;
        description: string | null;
        createdAt: string | null;
        source: string | null;
        sourceLabel: string | null;
        sourceReference: string | null;
        paymentReference: string | null;
    };
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export default function WalletTransactionPage({
    hotelSlug,
    wallet,
    transaction,
}: Props) {
    return (
        <PublicLayout title="Transaction">
            <Head title="Wallet transaction" />
            <div className="mx-auto max-w-2xl space-y-6 px-4 py-12 sm:px-6 lg:px-8">
                <Link
                    href={`/h/${hotelSlug}/wallet`}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to wallet
                </Link>

                <Heading
                    title={transaction.categoryLabel ?? 'Transaction'}
                    description={transaction.reference}
                />

                <section className="rounded-xl border bg-card p-6 text-sm">
                    <dl className="space-y-3">
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Amount</dt>
                            <dd className="font-semibold">
                                {transaction.type === 'credit' ? '+' : '−'}
                                {money(transaction.amount, wallet.currency)}
                            </dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">
                                Balance before
                            </dt>
                            <dd>
                                {money(
                                    transaction.balanceBefore,
                                    wallet.currency,
                                )}
                            </dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">
                                Balance after
                            </dt>
                            <dd>
                                {money(
                                    transaction.balanceAfter,
                                    wallet.currency,
                                )}
                            </dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Date</dt>
                            <dd>{transaction.createdAt ?? '—'}</dd>
                        </div>
                        {transaction.description ? (
                            <div className="flex justify-between gap-4">
                                <dt className="shrink-0 text-muted-foreground">
                                    Description
                                </dt>
                                <dd className="text-right">
                                    {transaction.description}
                                </dd>
                            </div>
                        ) : null}
                        {transaction.sourceLabel ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Linked record
                                </dt>
                                <dd>{transaction.sourceLabel}</dd>
                            </div>
                        ) : null}
                        {transaction.paymentReference ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Payment reference
                                </dt>
                                <dd className="font-mono text-xs">
                                    {transaction.paymentReference}
                                </dd>
                            </div>
                        ) : null}
                    </dl>
                </section>

                <Button variant="outline" asChild>
                    <Link href={`/h/${hotelSlug}/wallet`}>Back to wallet</Link>
                </Button>
            </div>
        </PublicLayout>
    );
}
