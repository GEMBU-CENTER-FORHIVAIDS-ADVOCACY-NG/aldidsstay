import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '@/layouts/public/layout';
import { index as walletIndex } from '@/routes/public/wallet';
import { store as storeTopup } from '@/routes/public/wallet/topups';
import type { Option, WalletRules, WalletSummary } from '@/types/wallets';

type Props = {
    hotelSlug: string;
    wallet: WalletSummary;
    providers: Option[];
    rules: WalletRules;
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

function bonusFor(amount: number, rules: WalletRules): number {
    const value = Number.isFinite(amount) ? amount : 0;

    return rules.bonusRules.reduce((best, rule) => {
        if (value < rule.min) {
            return best;
        }

        return Math.max(
            best,
            rule.percent !== null ? (value * rule.percent) / 100 : rule.bonus,
        );
    }, 0);
}

export default function WalletTopup({
    hotelSlug,
    wallet,
    providers,
    rules,
}: Props) {
    const [amount, setAmount] = useState<string>('');
    const numericAmount = Number(amount);
    const bonus = bonusFor(numericAmount, rules);
    const quickAmounts = Array.from(
        new Set([
            rules.minTopup,
            Math.max(rules.minTopup, 5000),
            Math.max(rules.minTopup, 10000),
            Math.max(rules.minTopup, 50000),
        ]),
    );

    return (
        <PublicLayout title="Fund wallet">
            <Head title="Fund wallet" />

            <div className="mx-auto max-w-2xl px-4 py-12 sm:px-6 lg:px-8">
                <Button variant="ghost" size="sm" asChild className="mb-4">
                    <Link href={walletIndex.url(hotelSlug)}>
                        <ArrowLeft className="mr-2 h-4 w-4" /> Back to wallet
                    </Link>
                </Button>

                <Heading
                    title="Fund your wallet"
                    description={`Add funds to your wallet using an online payment method. Minimum ${money(rules.minTopup, wallet.currency)}.`}
                />

                <div className="mt-8 rounded-xl border bg-card p-6">
                    <p className="text-sm text-muted-foreground">
                        Current balance
                    </p>
                    <p className="mt-1 text-3xl font-bold">
                        {money(wallet.balance, wallet.currency)}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Maximum balance{' '}
                        {money(rules.maxBalance, wallet.currency)}
                    </p>
                </div>

                {providers.length === 0 ? (
                    <div className="mt-6 rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
                        Online funding is not available at this hotel yet.
                        Please contact the front desk.
                    </div>
                ) : (
                    <Form
                        {...storeTopup.form(hotelSlug)}
                        className="mt-6 space-y-5"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <div className="flex flex-wrap gap-2">
                                        {quickAmounts.map((value) => (
                                            <Button
                                                key={value}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    numericAmount === value
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    setAmount(String(value))
                                                }
                                            >
                                                {money(value, wallet.currency)}
                                            </Button>
                                        ))}
                                    </div>
                                    <Label htmlFor="amount">Amount</Label>
                                    <Input
                                        id="amount"
                                        name="amount"
                                        type="number"
                                        min={rules.minTopup}
                                        max={rules.maxTopup}
                                        step="0.01"
                                        value={amount}
                                        onChange={(event) =>
                                            setAmount(event.target.value)
                                        }
                                        placeholder="Enter amount"
                                        required
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {money(rules.minTopup, wallet.currency)}{' '}
                                        –{' '}
                                        {money(rules.maxTopup, wallet.currency)}
                                    </p>
                                    <InputError message={errors.amount} />
                                </div>

                                {bonus > 0 ? (
                                    <p className="rounded-lg bg-green-500/10 p-3 text-sm text-green-700 dark:text-green-300">
                                        You will receive{' '}
                                        {money(bonus, wallet.currency)} bonus.
                                    </p>
                                ) : null}

                                <div className="grid gap-2">
                                    <Label htmlFor="provider">
                                        Payment method
                                    </Label>
                                    <select
                                        id="provider"
                                        name="provider"
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                        defaultValue={providers[0]?.value}
                                        required
                                    >
                                        {providers.map((provider) => (
                                            <option
                                                key={provider.value}
                                                value={provider.value}
                                            >
                                                {provider.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.provider} />
                                    <InputError message={errors.payment} />
                                </div>

                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Redirecting…'
                                        : `Fund ${money(numericAmount || 0, wallet.currency)}`}
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </div>
        </PublicLayout>
    );
}
