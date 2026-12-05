import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    create,
    destroy,
    edit,
    index as categories,
} from '@/routes/admin/menu-categories';
import type { MenuCategoryData } from '@/types/admin';

type Props = {
    categories: MenuCategoryData[];
};

export default function MenuCategoriesIndex({ categories }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Menu categories" />

            <div className="space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Menu categories"
                        description="Organise the items shown on the public menu."
                    />
                    <Button asChild>
                        <Link href={create.url(slug)}>New category</Link>
                    </Button>
                </div>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Order</th>
                                <th className="px-4 py-3 font-medium">Items</th>
                                <th className="px-4 py-3 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {categories.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={5}
                                    >
                                        No menu categories yet.
                                    </td>
                                </tr>
                            ) : (
                                categories.map((category) => (
                                    <tr className="border-t" key={category.id}>
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {category.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {category.slug}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {category.sortOrder}
                                        </td>
                                        <td className="px-4 py-3">
                                            {category.itemsCount}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    category.isActive
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {category.isActive
                                                    ? 'Active'
                                                    : 'Inactive'}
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
                                                            category.id,
                                                        ])}
                                                    >
                                                        Edit
                                                    </Link>
                                                </Button>
                                                <Form
                                                    {...destroy.form([
                                                        slug,
                                                        category.id,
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
            </div>
        </>
    );
}

MenuCategoriesIndex.layout = (props: {
    currentTeam?: { slug: string } | null;
}) => ({
    breadcrumbs: [
        {
            title: 'Menu categories',
            href: categories.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
