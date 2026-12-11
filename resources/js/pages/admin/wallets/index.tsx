import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as wallets, show } from '@/routes/admin/wallets';
import type { Paginator, WalletSummary } from '@/types/wallets';

type WalletRow = WalletSummary & {
    holderName: string;
    holderEmail: string | null;
    holderPhone: string | null;
    createdAt: string;
};

type Props = {
    wallets: Paginator<WalletRow>;
    filters: { q: string };
    liabilities: number;
    walletCount: number;
    currency: string;
};

function money(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export default function WalletsIndex({
    wallets: result,
    filters,
    liabilities,
    walletCount,
    currency,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Wallets" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Wallets"
                    description="Search guest wallets, review balances and manage stored value for this hotel."
                />

                <div className="grid gap-3 sm:grid-cols-2">
                    <StatCard
                        label="Total liabilities"
                        value={money(liabilities, currency)}
                    />
                    <StatCard label="Wallets" value={walletCount} />
                </div>

                <Form
                    {...wallets.form()}
                    method="get"
                    className="flex flex-wrap gap-3"
                >
                    <Input
                        name="q"
                        defaultValue={filters.q}
                        placeholder="Search name, email or phone"
                        className="max-w-sm"
                    />
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <a href={`/${slug}/wallets/export`}>
                            Export transactions CSV
                        </a>
                    </Button>
                </Form>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">
                                    Holder
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Balance
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Opened
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Action
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={5}
                                    >
                                        No wallets found.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((wallet) => (
                                    <tr
                                        className="border-t align-top"
                                        key={wallet.id}
                                    >
                                        <td className="px-4 py-3">
                                            <p className="font-medium">
                                                {wallet.holderName}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {wallet.holderEmail ??
                                                    wallet.holderPhone ??
                                                    'Guest'}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    wallet.status === 'active'
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {wallet.statusLabel}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {money(
                                                wallet.balance,
                                                wallet.currency,
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {wallet.createdAt}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={show.url([
                                                        slug,
                                                        wallet.id,
                                                    ])}
                                                >
                                                    Manage
                                                </Link>
                                            </Button>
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

WalletsIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        { title: 'Wallets', href: wallets.url(props.currentTeam?.slug ?? '') },
    ],
});
