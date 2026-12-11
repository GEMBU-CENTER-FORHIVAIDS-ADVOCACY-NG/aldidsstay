import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    create,
    destroy,
    edit,
    index as items,
} from '@/routes/admin/menu-items';
import type { MenuItemData } from '@/types/admin';
import type { Paginator } from '@/types/wallets';

type Props = {
    items: Paginator<MenuItemData>;
};

export default function MenuItemsIndex({ items: result }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Menu items" />

            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Menu items"
                        description="Prices and availability for the public restaurant menu."
                    />
                    <Button asChild>
                        <Link href={create.url(slug)}>New item</Link>
                    </Button>
                </div>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Item</th>
                                <th className="px-4 py-3 font-medium">
                                    Category
                                </th>
                                <th className="px-4 py-3 font-medium">Price</th>
                                <th className="px-4 py-3 font-medium">Stock</th>
                                <th className="px-4 py-3 font-medium">
                                    Availability
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={6}
                                    >
                                        No menu items yet.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((item) => (
                                    <tr className="border-t" key={item.id}>
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {item.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {item.slug}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {item.category ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {new Intl.NumberFormat().format(
                                                item.price,
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            {item.trackStock ? (
                                                <div className="space-y-1">
                                                    <div className="text-sm">
                                                        {item.stockQuantity ??
                                                            0}
                                                    </div>
                                                    {item.isLowStock && (
                                                        <Badge variant="destructive">
                                                            Low
                                                        </Badge>
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Not tracked
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    item.isAvailable
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {item.isAvailable
                                                    ? 'Available'
                                                    : 'Unavailable'}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={edit.url([
                                                            slug,
                                                            item.id,
                                                        ])}
                                                    >
                                                        Edit
                                                    </Link>
                                                </Button>
                                                <Form
                                                    {...destroy.form([
                                                        slug,
                                                        item.id,
                                                    ])}
                                                >
                                                    <Button
                                                        size="sm"
                                                        type="submit"
                                                        variant="destructive"
                                                    >
                                                        Delete
                                                    </Button>
                                                </Form>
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
                    label="menu items"
                />
            </div>
        </>
    );
}

MenuItemsIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        { title: 'Menu items', href: items.url(props.currentTeam?.slug ?? '') },
    ],
});
