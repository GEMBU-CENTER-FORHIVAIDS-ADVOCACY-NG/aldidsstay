import { Form, Head, Link } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ArrowLeft } from 'lucide-react';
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
    inventoryItems?: { value: number; label: string; unit: string }[];
};

export default function MenuItemForm({
    item,
    categories,
    inventoryItems = [],
}: Props) {
    const slug = useCurrentTeamSlug();
    const isEditing = item !== null;
    type IngredientRow = { inventoryItemId: string; quantity: string };
    const initialIngredients: IngredientRow[] =
        item?.ingredients && item.ingredients.length > 0
            ? item.ingredients.map((i) => ({
                  inventoryItemId: String(i.inventoryItemId),
                  quantity: String(i.quantity),
              }))
            : item?.inventoryItemId
              ? [
                    {
                        inventoryItemId: String(item.inventoryItemId),
                        quantity: String(item.inventoryConsumption ?? ''),
                    },
                ]
              : [];
    const [ingredients, setIngredients] =
        useState<IngredientRow[]>(initialIngredients);
    const addIngredient = () =>
        setIngredients((rows) => [
            ...rows,
            { inventoryItemId: '', quantity: '' },
        ]);
    const removeIngredient = (index: number) =>
        setIngredients((rows) => rows.filter((_, i) => i !== index));
    const updateIngredient = (index: number, patch: Partial<IngredientRow>) =>
        setIngredients((rows) =>
            rows.map((row, i) => (i === index ? { ...row, ...patch } : row)),
        );

    return (
        <>
            <Head title={isEditing ? `Edit ${item.name}` : 'New menu item'} />
            <div className="w-full space-y-4 p-4">
                <div className="space-y-2">
                    <Button variant="ghost" size="sm" asChild className="-ml-3">
                        <Link href={index.url(slug)}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Menu items
                        </Link>
                    </Button>
                    <Heading
                        title={isEditing ? 'Edit menu item' : 'New menu item'}
                        description="Server-side prices are shown to guests on the public menu."
                    />
                </div>
                <Form
                    {...(isEditing
                        ? update.form([slug, item.id])
                        : store.form(slug))}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="rounded-lg border bg-card p-4 md:p-5">
                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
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
                                            className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none"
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
                                        <InputError
                                            message={errors.category_id}
                                        />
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
                                    <div className="grid gap-2">
                                        <Label htmlFor="station">
                                            Kitchen station
                                        </Label>
                                        <select
                                            id="station"
                                            name="station"
                                            defaultValue={
                                                item?.station ?? 'kitchen'
                                            }
                                            className="rounded-md border bg-background px-3 py-2 text-sm"
                                        >
                                            <option value="kitchen">
                                                Kitchen
                                            </option>
                                            <option value="bar">Bar</option>
                                            <option value="other">Other</option>
                                        </select>
                                        <InputError message={errors.station} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="barcode">Barcode</Label>
                                        <Input
                                            id="barcode"
                                            name="barcode"
                                            placeholder="Scan or type SKU"
                                            defaultValue={item?.barcode ?? ''}
                                        />
                                        <InputError message={errors.barcode} />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="image_path">
                                            Image path
                                        </Label>
                                        <Input
                                            id="image_path"
                                            name="image_path"
                                            placeholder="hotels/1/menu/item.jpg"
                                            defaultValue={item?.imagePath ?? ''}
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Use a path already stored under this
                                            hotel's storage folder.
                                        </p>
                                        <InputError
                                            message={errors.image_path}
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
                                                item?.description ?? ''
                                            }
                                            rows={3}
                                        />
                                        <InputError
                                            message={errors.description}
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="dietary_tags">
                                            Dietary tags
                                        </Label>
                                        <Input
                                            id="dietary_tags"
                                            name="dietary_tags"
                                            placeholder="vegetarian, spicy"
                                            defaultValue={
                                                item?.dietaryTags.join(', ') ??
                                                ''
                                            }
                                        />
                                        <InputError
                                            message={errors.dietary_tags}
                                        />
                                    </div>
                                    <div className="space-y-4 rounded-md border p-4 md:col-span-2 xl:col-span-3">
                                        <div>
                                            <p className="text-sm font-medium">
                                                Inventory
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Track stock for this menu item.
                                                Stock is reduced automatically
                                                when an order is placed.
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <input
                                                type="hidden"
                                                name="track_stock"
                                                value="0"
                                            />
                                            <input
                                                id="track_stock"
                                                name="track_stock"
                                                type="checkbox"
                                                value="1"
                                                defaultChecked={
                                                    item?.trackStock ?? false
                                                }
                                                className="size-4 rounded border border-input shadow-xs"
                                            />
                                            <Label htmlFor="track_stock">
                                                Track stock for this item
                                            </Label>
                                        </div>
                                        <div className="grid gap-4 md:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="stock_quantity">
                                                    Stock quantity (menu item)
                                                </Label>
                                                <Input
                                                    id="stock_quantity"
                                                    name="stock_quantity"
                                                    type="number"
                                                    min={0}
                                                    step="0.001"
                                                    defaultValue={
                                                        item?.stockQuantity ??
                                                        ''
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        errors.stock_quantity
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="low_stock_threshold">
                                                    Low stock threshold
                                                </Label>
                                                <Input
                                                    id="low_stock_threshold"
                                                    name="low_stock_threshold"
                                                    type="number"
                                                    min={0}
                                                    step="0.001"
                                                    defaultValue={
                                                        item?.lowStockThreshold ??
                                                        ''
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        errors.low_stock_threshold
                                                    }
                                                />
                                            </div>
                                        </div>
                                        <div className="space-y-3">
                                            <div className="flex items-center justify-between gap-2">
                                                <div>
                                                    <p className="text-sm font-medium">
                                                        Ingredient deductions
                                                        (per 1 order unit)
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        Add multiple inventory
                                                        items to deduct when
                                                        this menu item is
                                                        ordered (e.g. rice, oil,
                                                        chicken, tomatoes).
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={addIngredient}
                                                >
                                                    <Plus className="mr-1 size-4" />
                                                    Add ingredient
                                                </Button>
                                            </div>
                                            {ingredients.length === 0 ? (
                                                <p className="text-sm text-muted-foreground">
                                                    No ingredient deductions
                                                    configured.
                                                </p>
                                            ) : (
                                                <div className="overflow-x-auto rounded-md border">
                                                    <table className="w-full text-sm">
                                                        <thead className="bg-muted/50 text-left">
                                                            <tr>
                                                                <th className="px-3 py-2 font-medium">
                                                                    Inventory
                                                                    item
                                                                </th>
                                                                <th className="px-3 py-2 font-medium">
                                                                    Qty per
                                                                    order unit
                                                                </th>
                                                                <th className="w-12 px-3 py-2"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {ingredients.map(
                                                                (
                                                                    row,
                                                                    index,
                                                                ) => (
                                                                    <tr
                                                                        key={
                                                                            index
                                                                        }
                                                                        className="border-t align-top"
                                                                    >
                                                                        <td className="px-3 py-2">
                                                                            <select
                                                                                name={`ingredients[${index}][inventory_item_id]`}
                                                                                value={
                                                                                    row.inventoryItemId
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateIngredient(
                                                                                        index,
                                                                                        {
                                                                                            inventoryItemId:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                                className="h-9 w-full rounded-md border bg-background px-3 text-sm shadow-xs"
                                                                                required
                                                                            >
                                                                                <option value="">
                                                                                    Select
                                                                                    inventory
                                                                                    item
                                                                                </option>
                                                                                {inventoryItems.map(
                                                                                    (
                                                                                        inv,
                                                                                    ) => (
                                                                                        <option
                                                                                            key={
                                                                                                inv.value
                                                                                            }
                                                                                            value={
                                                                                                inv.value
                                                                                            }
                                                                                        >
                                                                                            {
                                                                                                inv.label
                                                                                            }
                                                                                        </option>
                                                                                    ),
                                                                                )}
                                                                            </select>
                                                                            <InputError
                                                                                message={
                                                                                    errors[
                                                                                        `ingredients.${index}.inventory_item_id` as keyof typeof errors
                                                                                    ]
                                                                                }
                                                                            />
                                                                        </td>
                                                                        <td className="px-3 py-2">
                                                                            <Input
                                                                                name={`ingredients[${index}][quantity]`}
                                                                                type="number"
                                                                                min={
                                                                                    0.001
                                                                                }
                                                                                step="0.001"
                                                                                value={
                                                                                    row.quantity
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateIngredient(
                                                                                        index,
                                                                                        {
                                                                                            quantity:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                                placeholder="e.g. 0.25"
                                                                                required
                                                                            />
                                                                            <InputError
                                                                                message={
                                                                                    errors[
                                                                                        `ingredients.${index}.quantity` as keyof typeof errors
                                                                                    ]
                                                                                }
                                                                            />
                                                                        </td>
                                                                        <td className="px-3 py-2 text-right">
                                                                            <Button
                                                                                type="button"
                                                                                variant="ghost"
                                                                                size="icon"
                                                                                onClick={() =>
                                                                                    removeIngredient(
                                                                                        index,
                                                                                    )
                                                                                }
                                                                                aria-label="Remove ingredient"
                                                                            >
                                                                                <Trash2 className="size-4" />
                                                                            </Button>
                                                                        </td>
                                                                    </tr>
                                                                ),
                                                            )}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            )}
                                            <InputError
                                                message={errors.ingredients}
                                            />
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-6 md:col-span-2 xl:col-span-3">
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
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    {isEditing ? 'Save changes' : 'Create item'}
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
