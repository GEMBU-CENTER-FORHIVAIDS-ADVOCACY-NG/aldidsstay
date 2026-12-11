import { Head } from '@inertiajs/react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';

type Props = {
    topup: {
        id: number;
        amount: number;
        bonus: number;
        statusLabel: string | null;
        method: string | null;
        shiftId: number | null;
        createdAt: string | null;
        reference: string | null;
    };
    wallet: { holderName: string; balance: number; currency: string };
    hotel: { name: string; currency: string };
};

export default function TopupReceipt({ topup, wallet, hotel }: Props) {
    useEffect(() => {
        const timer = window.setTimeout(() => window.print(), 350);
        return () => window.clearTimeout(timer);
    }, []);

    const money = (amount: number) =>
        `${hotel.currency} ${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    return (
        <>
            <Head title="Wallet top-up receipt" />
            <div className="mx-auto max-w-md space-y-4 p-6 text-sm">
                <div className="text-center">
                    <h1 className="text-lg font-bold">{hotel.name}</h1>
                    <p className="text-muted-foreground">
                        Wallet top-up receipt
                    </p>
                </div>

                <dl className="space-y-2">
                    <div className="flex justify-between">
                        <dt className="text-muted-foreground">Guest</dt>
                        <dd className="font-medium">{wallet.holderName}</dd>
                    </div>
                    <div className="flex justify-between">
                        <dt className="text-muted-foreground">Amount</dt>
                        <dd className="font-semibold">{money(topup.amount)}</dd>
                    </div>
                    {topup.bonus > 0 ? (
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Bonus</dt>
                            <dd>{money(topup.bonus)}</dd>
                        </div>
                    ) : null}
                    <div className="flex justify-between">
                        <dt className="text-muted-foreground">Method</dt>
                        <dd className="capitalize">
                            {topup.method ?? 'Front desk'}
                        </dd>
                    </div>
                    {topup.shiftId ? (
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">POS shift</dt>
                            <dd>#{topup.shiftId}</dd>
                        </div>
                    ) : null}
                    <div className="flex justify-between">
                        <dt className="text-muted-foreground">Reference</dt>
                        <dd className="font-mono text-xs">
                            {topup.reference ?? '—'}
                        </dd>
                    </div>
                    <div className="flex justify-between">
                        <dt className="text-muted-foreground">Status</dt>
                        <dd>{topup.statusLabel ?? 'Successful'}</dd>
                    </div>
                    <div className="flex justify-between">
                        <dt className="text-muted-foreground">Date</dt>
                        <dd>{topup.createdAt ?? '—'}</dd>
                    </div>
                    <div className="flex justify-between border-t pt-2 font-medium">
                        <dt>New balance</dt>
                        <dd>{money(wallet.balance)}</dd>
                    </div>
                </dl>

                <p className="text-center text-xs text-muted-foreground">
                    Thank you — {hotel.name}
                </p>

                <Button
                    className="w-full print:hidden"
                    onClick={() => window.print()}
                >
                    Print receipt
                </Button>
            </div>
        </>
    );
}
