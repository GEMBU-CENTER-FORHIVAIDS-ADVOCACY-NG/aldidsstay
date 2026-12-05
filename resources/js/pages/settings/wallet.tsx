import { Form, Head } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import SettingsLayout from '@/layouts/settings/layout';
import { update as updateWallet } from '@/routes/settings/wallet';
import type { WalletRules } from '@/types/wallets';

type Props = {
    team: { id: number; name: string; slug: string };
    rules: WalletRules;
    currency: string;
    canManage: boolean;
    csrfToken: string;
};

type BonusRule = {
    min: number | string;
    bonus: number | string | null;
    percent: number | string | null;
};

export default function WalletSettings({
    team,
    rules,
    currency,
    canManage,
}: Props) {
    const [bonusRules, setBonusRules] = useState<BonusRule[]>(rules.bonusRules);

    const updateRule = (
        index: number,
        field: keyof BonusRule,
        value: string,
    ) => {
        setBonusRules((current) =>
            current.map((rule, ruleIndex) =>
                ruleIndex === index
                    ? { ...rule, [field]: value === '' ? null : value }
                    : rule,
            ),
        );
    };

    return (
        <SettingsLayout>
            <Head title="Wallet settings" />

            <Heading
                variant="small"
                title="Wallet settings"
                description={`Control stored-value rules for ${team.name}. Hotel A wallets cannot be spent at Hotel B.`}
            />

            {!canManage ? (
                <p className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
                    You do not have permission to change wallet settings.
                </p>
            ) : (
                <Form {...updateWallet.form(team.slug)} className="space-y-6">
                    {({ errors, processing }) => (
                        <>
                            <div className="space-y-4">
                                <label className="flex items-start gap-3 text-sm">
                                    <input
                                        type="hidden"
                                        name="enabled"
                                        value="0"
                                    />
                                    <input
                                        type="checkbox"
                                        name="enabled"
                                        value="1"
                                        defaultChecked={rules.enabled}
                                        className="mt-1"
                                    />
                                    <span>
                                        <span className="font-medium">
                                            Enable guest wallets
                                        </span>
                                        <span className="block text-muted-foreground">
                                            Allow guests to fund and spend
                                            wallets at this hotel.
                                        </span>
                                    </span>
                                </label>
                                <InputError message={errors.enabled} />

                                <label className="flex items-start gap-3 text-sm">
                                    <input
                                        type="hidden"
                                        name="requires_pin"
                                        value="0"
                                    />
                                    <input
                                        type="checkbox"
                                        name="requires_pin"
                                        value="1"
                                        defaultChecked={rules.requiresPin}
                                        className="mt-1"
                                    />
                                    <span>
                                        <span className="font-medium">
                                            Require wallet PIN for spending
                                        </span>
                                        <span className="block text-muted-foreground">
                                            Guests must set a PIN before paying
                                            with their wallet.
                                        </span>
                                    </span>
                                </label>
                                <InputError message={errors.requires_pin} />

                                <label className="flex items-start gap-3 text-sm">
                                    <input
                                        type="hidden"
                                        name="refund_to_wallet_default"
                                        value="0"
                                    />
                                    <input
                                        type="checkbox"
                                        name="refund_to_wallet_default"
                                        value="1"
                                        defaultChecked={
                                            rules.refundToWalletDefault
                                        }
                                        className="mt-1"
                                    />
                                    <span>
                                        <span className="font-medium">
                                            Refund to wallet by default
                                        </span>
                                        <span className="block text-muted-foreground">
                                            Offer an instant wallet credit
                                            instead of a gateway refund.
                                        </span>
                                    </span>
                                </label>
                                <InputError
                                    message={errors.refund_to_wallet_default}
                                />
                            </div>

                            <Separator />

                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="min_topup">
                                        Minimum top-up ({currency})
                                    </Label>
                                    <Input
                                        id="min_topup"
                                        name="min_topup"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        defaultValue={rules.minTopup}
                                    />
                                    <InputError message={errors.min_topup} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="max_topup">
                                        Maximum top-up ({currency})
                                    </Label>
                                    <Input
                                        id="max_topup"
                                        name="max_topup"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        defaultValue={rules.maxTopup}
                                    />
                                    <InputError message={errors.max_topup} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="max_balance">
                                        Maximum balance ({currency})
                                    </Label>
                                    <Input
                                        id="max_balance"
                                        name="max_balance"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        defaultValue={rules.maxBalance}
                                    />
                                    <InputError message={errors.max_balance} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="per_transaction_limit">
                                        Per-transaction spend limit ({currency})
                                    </Label>
                                    <Input
                                        id="per_transaction_limit"
                                        name="per_transaction_limit"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        defaultValue={rules.perTransactionLimit}
                                    />
                                    <InputError
                                        message={errors.per_transaction_limit}
                                    />
                                </div>
                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="daily_spend_limit">
                                        Daily spend limit ({currency})
                                    </Label>
                                    <Input
                                        id="daily_spend_limit"
                                        name="daily_spend_limit"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        defaultValue={rules.dailySpendLimit}
                                    />
                                    <InputError
                                        message={errors.daily_spend_limit}
                                    />
                                </div>
                            </div>

                            <Separator />

                            <div className="space-y-3">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <h3 className="font-medium">
                                            Top-up bonuses
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            The best matching rule is applied
                                            after a completed top-up.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setBonusRules((current) => [
                                                ...current,
                                                {
                                                    min: '',
                                                    bonus: '',
                                                    percent: '',
                                                },
                                            ])
                                        }
                                    >
                                        <Plus className="mr-2 h-4 w-4" /> Add
                                        rule
                                    </Button>
                                </div>

                                {bonusRules.length === 0 ? (
                                    <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                        No bonus rules configured.
                                    </p>
                                ) : (
                                    bonusRules.map((rule, index) => (
                                        <div
                                            key={index}
                                            className="grid gap-3 rounded-lg border p-3 md:grid-cols-[1fr_1fr_1fr_auto] md:items-end"
                                        >
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`bonus-min-${index}`}
                                                >
                                                    From amount
                                                </Label>
                                                <Input
                                                    id={`bonus-min-${index}`}
                                                    name={`bonus_rules.${index}.min`}
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    value={rule.min}
                                                    onChange={(event) =>
                                                        updateRule(
                                                            index,
                                                            'min',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `bonus_rules.${index}.min`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`bonus-amount-${index}`}
                                                >
                                                    Fixed bonus
                                                </Label>
                                                <Input
                                                    id={`bonus-amount-${index}`}
                                                    name={`bonus_rules.${index}.bonus`}
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    value={rule.bonus ?? ''}
                                                    onChange={(event) =>
                                                        updateRule(
                                                            index,
                                                            'bonus',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `bonus_rules.${index}.bonus`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`bonus-percent-${index}`}
                                                >
                                                    Percent bonus
                                                </Label>
                                                <Input
                                                    id={`bonus-percent-${index}`}
                                                    name={`bonus_rules.${index}.percent`}
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.01"
                                                    value={rule.percent ?? ''}
                                                    onChange={(event) =>
                                                        updateRule(
                                                            index,
                                                            'percent',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `bonus_rules.${index}.percent`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Remove rule ${index + 1}`}
                                                onClick={() =>
                                                    setBonusRules((current) =>
                                                        current.filter(
                                                            (
                                                                _rule,
                                                                ruleIndex,
                                                            ) =>
                                                                ruleIndex !==
                                                                index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    ))
                                )}
                            </div>

                            <Button type="submit" disabled={processing}>
                                {processing
                                    ? 'Saving…'
                                    : 'Save wallet settings'}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </SettingsLayout>
    );
}
