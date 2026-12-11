import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    create,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/menu-categories';
import type { MenuCategoryData } from '@/types/admin';

type Props = { category: MenuCategoryData | null };

export default function MenuCategoryForm({ category }: Props) {
    const slug = useCurrentTeamSlug();
    const isEditing = category !== null;

    return (
        <>
            <Head
                title={
                    isEditing ? `Edit ${category.name}` : 'New menu category'
                }
            />
            <div className="w-full space-y-4 p-4">
                <div className="space-y-2">
                    <Button variant="ghost" size="sm" asChild className="-ml-3">
                        <Link href={index.url(slug)}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Menu categories
                        </Link>
                    </Button>
                    <Heading
                        title={
                            isEditing
                                ? 'Edit menu category'
                                : 'New menu category'
                        }
                        description="Categories control the order of sections on the public menu."
                    />
                </div>
                <Form
                    {...(isEditing
                        ? update.form([slug, category.id])
                        : store.form(slug))}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="rounded-lg border bg-card p-4 md:p-5">
                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <div className="grid gap-2 xl:col-span-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            defaultValue={category?.name ?? ''}
                                            required
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="sort_order">
                                            Sort order
                                        </Label>
                                        <Input
                                            id="sort_order"
                                            name="sort_order"
                                            type="number"
                                            min={0}
                                            defaultValue={
                                                category?.sortOrder ?? 0
                                            }
                                        />
                                        <InputError
                                            message={errors.sort_order}
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="description">
                                            Description
                                        </Label>
                                        <Textarea
                                            id="description"
                                            name="description"
                                            defaultValue={
                                                category?.description ?? ''
                                            }
                                            rows={3}
                                        />
                                        <InputError
                                            message={errors.description}
                                        />
                                    </div>
                                    <div className="flex items-center gap-2 md:col-span-2 xl:col-span-3">
                                        <input
                                            type="hidden"
                                            name="is_active"
                                            value="0"
                                        />
                                        <input
                                            id="is_active"
                                            name="is_active"
                                            type="checkbox"
                                            value="1"
                                            defaultChecked={
                                                category?.isActive ?? true
                                            }
                                            className="size-4 rounded border border-input shadow-xs"
                                        />
                                        <Label htmlFor="is_active">
                                            Active
                                        </Label>
                                        <InputError
                                            message={errors.is_active}
                                        />
                                    </div>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    {isEditing
                                        ? 'Save changes'
                                        : 'Create category'}
                                </Button>
                                <Button asChild variant="outline">
                                    <Link href={index.url(slug)}>Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

MenuCategoryForm.layout = (props: {
    currentTeam?: { slug: string } | null;
    category?: MenuCategoryData | null;
}) => ({
    breadcrumbs: [
        {
            title: 'Menu categories',
            href: index.url(props.currentTeam?.slug ?? ''),
        },
        {
            title: props.category
                ? `Edit ${props.category.name}`
                : 'New category',
            href: props.category
                ? edit.url([props.currentTeam?.slug ?? '', props.category.id])
                : create.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
