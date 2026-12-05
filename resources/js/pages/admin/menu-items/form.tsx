import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { create, edit, index, store, update } from '@/routes/admin/menu-items';
import type { MenuItemData, Option } from '@/types/admin';

type Props = {
    item: MenuItemData | null;
    categories: Option[];
};

export default function MenuItemForm({ item, categories }: Props) {
    const slug = useCurrentTeamSlug();
    const isEditing = item !== null;

    return (
        <>
            <Head title={isEditing ? `Edit ${item.name}` : 'New menu item'} />

            <div className="mx-auto max-w-3xl space-y-6 p-4">
                <Heading
                    title={isEditing ? 'Edit menu item' : 'New menu item'}
                    description="Server-side prices are shown to guests on the public menu."
                />

                <Form
                    {...(isEditing
                        ? update.form([slug, item.id])
                        : store.form(slug))}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={item?.name ?? ''}
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="category_id">
                                        Category
                                    </Label>
                                    <select
                                        id="category_id"
                                        name="category_id"
                                        defaultValue={
                                            item?.categoryId ??
                                            categories[0]?.value ??
                                            ''
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none"
                                        required
                                    >
                                        {categories.map((category) => (
                                            <option
                                                key={category.value}
                                                value={category.value}
                                            >
                                                {category.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.category_id} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="price">Price</Label>
                                    <Input
                                        id="price"
                                        name="price"
                                        type="number"
                                        min={0}
                                        step="0.01"
                                        defaultValue={item?.price ?? ''}
                                        required
                                    />
                                    <InputError message={errors.price} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="preparation_time">
                                        Preparation time (minutes)
                                    </Label>
                                    <Input
                                        id="preparation_time"
                                        name="preparation_time"
                                        type="number"
                                        min={0}
                                        defaultValue={
                                            item?.preparationTime ?? ''
                                        }
                                    />
                                    <InputError
                                        message={errors.preparation_time}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="description">Description</Label>
                                <Textarea
                                    id="description"
                                    name="description"
                                    defaultValue={item?.description ?? ''}
                                />
                                <InputError message={errors.description} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="image_path">Image path</Label>
                                <Input
                                    id="image_path"
                                    name="image_path"
                                    placeholder="hotels/1/menu/item.jpg"
                                    defaultValue={item?.imagePath ?? ''}
                                />
                                <p className="text-xs text-muted-foreground">
                                    Use a path already stored under this
                                    hotel&apos;s storage folder.
                                </p>
                                <InputError message={errors.image_path} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="dietary_tags">
                                    Dietary tags
                                </Label>
                                <Input
                                    id="dietary_tags"
                                    name="dietary_tags"
                                    placeholder="vegetarian, spicy"
                                    defaultValue={
                                        item?.dietaryTags.join(', ') ?? ''
                                    }
                                />
                                <InputError message={errors.dietary_tags} />
                            </div>

                            <div className="flex flex-wrap items-center gap-6">
                                <div className="flex items-center gap-2">
                                    <input
                                        type="hidden"
                                        name="is_available"
                                        value="0"
                                    />
                                    <input
                                        id="is_available"
                                        name="is_available"
                                        type="checkbox"
                                        value="1"
                                        defaultChecked={
                                            item?.isAvailable ?? true
                                        }
                                        className="size-4 rounded border border-input shadow-xs"
                                    />
                                    <Label htmlFor="is_available">
                                        Available
                                    </Label>
                                </div>

                                <div className="flex items-center gap-2">
                                    <input
                                        type="hidden"
                                        name="is_featured"
                                        value="0"
                                    />
                                    <input
                                        id="is_featured"
                                        name="is_featured"
                                        type="checkbox"
                                        value="1"
                                        defaultChecked={
                                            item?.isFeatured ?? false
                                        }
                                        className="size-4 rounded border border-input shadow-xs"
                                    />
                                    <Label htmlFor="is_featured">
                                        Featured
                                    </Label>
                                </div>
                            </div>

                            <div className="flex items-center gap-4">
                                <Button type="submit" disabled={processing}>
                                    {isEditing ? 'Save changes' : 'Create item'}
                                </Button>
                                <Button asChild variant="ghost">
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

MenuItemForm.layout = (props: {
    currentTeam?: { slug: string } | null;
    item?: MenuItemData | null;
}) => ({
    breadcrumbs: [
        { title: 'Menu items', href: index.url(props.currentTeam?.slug ?? '') },
        {
            title: props.item ? `Edit ${props.item.name}` : 'New item',
            href: props.item
                ? edit.url([props.currentTeam?.slug ?? '', props.item.id])
                : create.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
