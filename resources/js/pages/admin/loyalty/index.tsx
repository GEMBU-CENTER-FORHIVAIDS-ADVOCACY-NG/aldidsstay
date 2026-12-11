import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';

type Account = {
    id: number;
    holderName: string;
    holderEmail: string | null;
    pointsBalance: number;
    lifetimePoints: number;
    createdAt: string | null;
};

type Props = {
    accounts: Paginator<Account>;
    filters: { q: string };
    totals: { pointsOutstanding: number; lifetimePoints: number };
};

export default function LoyaltyIndex({ accounts, filters, totals }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Loyalty" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Loyalty points"
                    description="Guests earn points on paid bookings and orders and can redeem them into their hotel wallet."
                />

                <div className="grid gap-3 sm:grid-cols-2">
                    <StatCard
                        label="Points outstanding"
                        value={totals.pointsOutstanding}
                    />
                    <StatCard
                        label="Lifetime points earned"
                        value={totals.lifetimePoints}
                    />
                </div>

                <Form method="get" className="flex flex-wrap gap-2">
                    <Input
                        name="q"
                        defaultValue={filters.q}
                        placeholder="Search name, email or phone"
                        className="max-w-sm"
                    />
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                </Form>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Holder</th>
                                <th className="px-4 py-3 text-right">
                                    Balance
                                </th>
                                <th className="px-4 py-3 text-right">
                                    Lifetime
                                </th>
                                <th className="px-4 py-3">Adjust points</th>
                            </tr>
                        </thead>
                        <tbody>
                            {accounts.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        No loyalty accounts found.
                                    </td>
                                </tr>
                            ) : (
                                accounts.data.map((account) => (
                                    <tr
                                        key={account.id}
                                        className="border-t align-top"
                                    >
                                        <td className="px-4 py-3">
                                            <span className="font-medium">
                                                {account.holderName}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {account.holderEmail ?? ''}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {account.pointsBalance}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {account.lifetimePoints}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Form
                                                method="post"
                                                action={`/${slug}/loyalty/${account.id}/adjust`}
                                                className="flex flex-wrap items-center gap-1"
                                            >
                                                {({ processing, errors }) => (
                                                    <>
                                                        <Input
                                                            name="points"
                                                            type="number"
                                                            step="1"
                                                            required
                                                            placeholder="+/- points"
                                                            className="h-8 w-28"
                                                            aria-label={`Points adjustment for ${account.holderName}`}
                                                        />
                                                        <Input
                                                            name="reason"
                                                            required
                                                            placeholder="Reason"
                                                            className="h-8 w-36"
                                                            aria-label="Adjustment reason"
                                                        />
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Adjust
                                                        </Button>
                                                        {errors.loyalty && (
                                                            <span className="w-full text-xs text-destructive">
                                                                {errors.loyalty}
                                                            </span>
                                                        )}
                                                    </>
                                                )}
                                            </Form>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <PaginationControls
                    links={accounts.links}
                    from={accounts.from}
                    to={accounts.to}
                    total={accounts.total}
                    label="accounts"
                />
            </div>
        </>
    );
}

LoyaltyIndex.layout = { breadcrumbs: [{ title: 'Loyalty' }] };
