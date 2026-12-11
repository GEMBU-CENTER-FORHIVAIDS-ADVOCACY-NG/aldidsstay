import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { create, destroy, edit } from '@/routes/admin/offers';
import type { Paginator } from '@/types/wallets';

type Offer = {
    id: number;
    title: string;
    code: string | null;
    discountType: 'percent' | 'fixed';
    discountPercent: number | null;
    discountAmount: number | null;
    usedCount: number;
    maxUses: number | null;
    isActive: boolean;
};

export default function OffersIndex({
    offers: result,
}: {
    offers: Paginator<Offer>;
}) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Promo codes" />
            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Promo codes"
                        description="Discount codes and offers applied at booking."
                    />
                    <Button asChild>
                        <Link href={create.url(slug)}>
                            <Plus className="mr-1 size-4" />
                            New promo
                        </Link>
                    </Button>
                </div>
                <div className="theme-card">
                    <table className="w-full text-sm">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="p-3">Title</th>
                                <th className="p-3">Code</th>
                                <th className="p-3">Discount</th>
                                <th className="p-3">Usage</th>
                                <th className="p-3">Status</th>
                                <th className="p-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="p-4 text-muted-foreground"
                                        colSpan={6}
                                    >
                                        No promo codes yet.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((offer) => (
                                    <tr key={offer.id} className="border-t">
                                        <td className="p-3 font-medium">
                                            {offer.title}
                                        </td>
                                        <td className="p-3 font-mono">
                                            {offer.code ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            {offer.discountType === 'percent'
                                                ? `${offer.discountPercent}%`
                                                : `₦${Number(offer.discountAmount ?? 0).toLocaleString()}`}
                                        </td>
                                        <td className="p-3">
                                            {offer.usedCount}
                                            {offer.maxUses
                                                ? ` / ${offer.maxUses}`
                                                : ''}
                                        </td>
                                        <td className="p-3">
                                            <Badge
                                                variant={
                                                    offer.isActive
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {offer.isActive
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </Badge>
                                        </td>
                                        <td className="p-3 text-right">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={edit.url([
                                                            slug,
                                                            offer.id,
                                                        ])}
                                                    >
                                                        <Pencil className="size-4" />
                                                    </Link>
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        confirm(
                                                            'Delete this promo code?',
                                                        ) &&
                                                        router.delete(
                                                            destroy.url([
                                                                slug,
                                                                offer.id,
                                                            ]),
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <PaginationControls
                    links={result.links}
                    from={result.from}
                    to={result.to}
                    total={result.total}
                    label="promo codes"
                />
            </div>
        </>
    );
}

OffersIndex.layout = { breadcrumbs: [{ title: 'Promo codes' }] };
