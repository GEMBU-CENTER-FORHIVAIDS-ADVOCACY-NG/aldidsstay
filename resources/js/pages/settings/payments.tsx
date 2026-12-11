import { Form, Head } from '@inertiajs/react';
import { Check, Copy, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import {
    test as testGateway,
    update as updatePayments,
} from '@/routes/settings/payments';
import type { PaymentGatewaySettings, PaymentMode } from '@/types';

type Props = {
    team: { id: number; name: string; slug: string };
    gateways: Record<string, PaymentGatewaySettings>;
    currency: string;
    minAmount: number;
    depositPercent: number;
    canManage: boolean;
    csrfToken: string;
};

type TestResult = { ok: boolean; message: string };

function GatewayCard({
    gateway,
    teamSlug,
    csrfToken,
    rules,
}: {
    gateway: PaymentGatewaySettings;
    teamSlug: string;
    csrfToken: string;
    rules: Pick<Props, 'currency' | 'minAmount' | 'depositPercent'>;
}) {
    const [mode, setMode] = useState<PaymentMode>(gateway.activeMode);
    const [testing, setTesting] = useState(false);
    const [copied, setCopied] = useState(false);
    const [testResult, setTestResult] = useState<TestResult | null>(null);
    const current = gateway.modes[mode];
    const field = (name: string) => `gateways.${gateway.provider}.${name}`;

    const copyWebhook = async () => {
        await navigator.clipboard.writeText(gateway.webhookUrl);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
    };

    const checkConnection = async () => {
        setTesting(true);
        setTestResult(null);

        try {
            const response = await fetch(
                testGateway.url([teamSlug, gateway.provider]),
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ mode }),
                },
            );
            const data = (await response.json()) as TestResult;
            setTestResult(data);
        } catch {
            setTestResult({
                ok: false,
                message: 'Could not reach the server.',
            });
        } finally {
            setTesting(false);
        }
    };

    return (
        <div className="space-y-5 rounded-xl border p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="text-lg font-semibold">{gateway.label}</h3>
                    <p className="text-sm text-muted-foreground">
                        {current.configured
                            ? 'Credentials configured'
                            : 'Not configured yet'}
                    </p>
                </div>
                <div className="flex rounded-md border p-1">
                    {(['test', 'live'] as PaymentMode[]).map((option) => (
                        <Button
                            key={option}
                            type="button"
                            size="sm"
                            variant={mode === option ? 'secondary' : 'ghost'}
                            onClick={() => {
                                setMode(option);
                                setTestResult(null);
                            }}
                            className="capitalize"
                        >
                            {option}
                        </Button>
                    ))}
                </div>
            </div>

            <Form {...updatePayments.form(teamSlug)} className="space-y-5">
                {({ errors, processing }) => (
                    <>
                        <input
                            type="hidden"
                            name={field('mode')}
                            value={mode}
                        />
                        <input
                            type="hidden"
                            name="currency"
                            value={rules.currency}
                        />
                        <input
                            type="hidden"
                            name="min_amount"
                            value={rules.minAmount}
                        />
                        <input
                            type="hidden"
                            name="deposit_percent"
                            value={rules.depositPercent}
                        />

                        <div className="flex flex-wrap gap-6">
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="hidden"
                                    name={field('is_enabled')}
                                    value="0"
                                />
                                <input
                                    type="checkbox"
                                    name={field('is_enabled')}
                                    value="1"
                                    defaultChecked={current.isEnabled}
                                />
                                Enable at checkout
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="hidden"
                                    name={field('is_default')}
                                    value="0"
                                />
                                <input
                                    type="checkbox"
                                    name={field('is_default')}
                                    value="1"
                                    defaultChecked={current.isDefault}
                                />
                                Use as default gateway
                            </label>
                            <InputError message={errors[field('is_enabled')]} />
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor={`${gateway.provider}-public`}>
                                    Public key
                                </Label>
                                <Input
                                    id={`${gateway.provider}-public`}
                                    name={field('public_key')}
                                    defaultValue={current.publicKey ?? ''}
                                    placeholder="Public key"
                                    autoComplete="off"
                                />
                                <InputError
                                    message={errors[field('public_key')]}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor={`${gateway.provider}-secret`}>
                                    Secret key
                                </Label>
                                <Input
                                    id={`${gateway.provider}-secret`}
                                    type="password"
                                    name={field('secret_key')}
                                    placeholder={
                                        current.secretMasked ?? 'Not configured'
                                    }
                                    autoComplete="new-password"
                                />
                                <p className="text-xs text-muted-foreground">
                                    Leave blank to keep the saved key. Test mode
                                    needs only the secret key; Live mode also
                                    requires the public key and webhook secret.
                                </p>
                                <InputError
                                    message={errors[field('secret_key')]}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor={`${gateway.provider}-webhook`}>
                                    Webhook secret / hash
                                </Label>
                                <Input
                                    id={`${gateway.provider}-webhook`}
                                    type="password"
                                    name={field('webhook_secret')}
                                    placeholder={
                                        current.webhookSecretMasked ??
                                        'Not configured'
                                    }
                                    autoComplete="new-password"
                                />
                                <InputError
                                    message={errors[field('webhook_secret')]}
                                />
                            </div>
                            {gateway.provider === 'flutterwave' ? (
                                <div className="grid gap-2">
                                    <Label htmlFor="flutterwave-encryption">
                                        Encryption key (optional)
                                    </Label>
                                    <Input
                                        id="flutterwave-encryption"
                                        type="password"
                                        name={field('encryption_key')}
                                        placeholder="Optional for inline card encryption"
                                        autoComplete="new-password"
                                    />
                                </div>
                            ) : null}
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Saving…' : 'Save gateway'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={checkConnection}
                                disabled={testing || !current.configured}
                            >
                                {testing ? (
                                    <LoaderCircle className="animate-spin" />
                                ) : null}
                                Test connection
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={copyWebhook}
                            >
                                {copied ? <Check /> : <Copy />}
                                Copy webhook URL
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <div className="rounded-lg bg-muted p-3 text-xs">
                <p className="font-medium">Webhook URL</p>
                <code className="break-all">{gateway.webhookUrl}</code>
                <p className="mt-2 text-muted-foreground">
                    Paste this URL into your {gateway.label} dashboard and send
                    live events to the matching mode.
                </p>
            </div>
            {testResult ? (
                <p
                    className={
                        testResult.ok
                            ? 'text-sm text-green-600'
                            : 'text-sm text-red-600'
                    }
                >
                    {testResult.message}
                </p>
            ) : null}
        </div>
    );
}

export default function PaymentSettings({
    team,
    gateways,
    currency,
    minAmount,
    depositPercent,
    csrfToken,
}: Props) {
    return (
        <>
            <Head title="Payment settings" />

            <Heading
                variant="small"
                title="Payment settings"
                description={`Connect each hotel to its own Paystack or Flutterwave account. Keys are encrypted and never displayed again.`}
            />

            <div className="space-y-6">
                <Form {...updatePayments.form(team.slug)} className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 md:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label htmlFor="currency">Currency</Label>
                                    <Input
                                        id="currency"
                                        name="currency"
                                        defaultValue={currency}
                                        maxLength={3}
                                    />
                                    <InputError message={errors.currency} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="min_amount">
                                        Minimum online payment
                                    </Label>
                                    <Input
                                        id="min_amount"
                                        name="min_amount"
                                        type="number"
                                        min="100"
                                        step="0.01"
                                        defaultValue={minAmount}
                                    />
                                    <InputError message={errors.min_amount} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="deposit_percent">
                                        Booking deposit (%)
                                    </Label>
                                    <Input
                                        id="deposit_percent"
                                        name="deposit_percent"
                                        type="number"
                                        min="1"
                                        max="100"
                                        step="0.01"
                                        defaultValue={depositPercent}
                                    />
                                    <InputError
                                        message={errors.deposit_percent}
                                    />
                                </div>
                            </div>
                            <Button type="submit" disabled={processing}>
                                Save payment rules
                            </Button>
                        </>
                    )}
                </Form>

                <Separator />

                {Object.values(gateways).map((gateway) => (
                    <GatewayCard
                        key={gateway.provider}
                        gateway={gateway}
                        teamSlug={team.slug}
                        csrfToken={csrfToken}
                        rules={{ currency, minAmount, depositPercent }}
                    />
                ))}
            </div>
        </>
    );
}
