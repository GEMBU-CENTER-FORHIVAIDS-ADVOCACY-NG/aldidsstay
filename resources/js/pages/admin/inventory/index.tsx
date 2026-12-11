import { Form, Head, Link, router } from '@inertiajs/react';
import { Package, Search } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PaginationControls from '@/components/pagination-controls';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';

type Item = {
    id: number;
    name: string;
    sku: string | null;
    unit: string;
    currentStock: number;
    reorderLevel: number;
    unitCost: number | null;
    isActive: boolean;
    isLowStock: boolean;
    notes: string | null;
};
type Props = {
    items: Paginator<Item>;
    filters: { q: string; status: string };
    summary: { total: number; low: number; inactive: number };
};

export default function InventoryIndex({ items, filters, summary }: Props) {
    const slug = useCurrentTeamSlug();
    const [q, setQ] = useState(filters.q ?? '');
    const [editing, setEditing] = useState<Item | null>(null);
    const base = (p = '') => `/${slug}/inventory${p}`;

    const submitSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            base(),
            { q: q || undefined, status: filters.status || undefined },
            { preserveScroll: true, preserveState: true },
        );
    };
    const setStatus = (status: string) =>
        router.get(
            base(),
            { q: filters.q || undefined, status: status || undefined },
            { preserveScroll: true, preserveState: true },
        );

    return (
        <>
            <Head title="Inventory" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Inventory"
                        description="Track restaurant stock levels, low-stock alerts, and manual stock movements."
                    />
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label="Items" value={summary.total} />
                    <StatCard label="Low stock" value={summary.low} />
                    <StatCard label="Inactive" value={summary.inactive} />
                </div>

                <div className="grid gap-6 xl:grid-cols-[380px_minmax(0,1fr)]">
                    <div className="rounded-lg border bg-card p-4 md:p-5">
                        <h2 className="flex items-center gap-2 font-medium">
                            <Package className="size-4" />
                            {editing ? 'Edit item' : 'New inventory item'}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {editing
                                ? 'Update item details. Use stock movement for quantity changes.'
                                : 'Add an ingredient or stock item.'}
                        </p>
                        <Form
                            method={editing ? 'put' : 'post'}
                            action={editing ? base(`/${editing.id}`) : base()}
                            options={{ preserveScroll: true }}
                            onSuccess={() => {
                                if (editing) setEditing(null);
                            }}
                            className="mt-4 space-y-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            defaultValue={editing?.name ?? ''}
                                            required
                                            key={`n-${editing?.id ?? 'new'}`}
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="sku">SKU</Label>
                                            <Input
                                                id="sku"
                                                name="sku"
                                                defaultValue={
                                                    editing?.sku ?? ''
                                                }
                                                key={`s-${editing?.id ?? 'new'}`}
                                            />
                                            <InputError message={errors.sku} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="unit">Unit</Label>
                                            <Input
                                                id="unit"
                                                name="unit"
                                                placeholder="pcs, kg, l"
                                                defaultValue={
                                                    editing?.unit ?? 'pcs'
                                                }
                                                required
                                                key={`u-${editing?.id ?? 'new'}`}
                                            />
                                            <InputError message={errors.unit} />
                                        </div>
                                    </div>
                                    {!editing && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="current_stock">
                                                Opening stock
                                            </Label>
                                            <Input
                                                id="current_stock"
                                                name="current_stock"
                                                type="number"
                                                min="0"
                                                step="0.001"
                                                defaultValue="0"
                                            />
                                            <InputError
                                                message={errors.current_stock}
                                            />
                                        </div>
                                    )}
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="reorder_level">
                                                Reorder level
                                            </Label>
                                            <Input
                                                id="reorder_level"
                                                name="reorder_level"
                                                type="number"
                                                min="0"
                                                step="0.001"
                                                defaultValue={
                                                    editing?.reorderLevel ?? 0
                                                }
                                                key={`r-${editing?.id ?? 'new'}`}
                                            />
                                            <InputError
                                                message={errors.reorder_level}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="unit_cost">
                                                Unit cost
                                            </Label>
                                            <Input
                                                id="unit_cost"
                                                name="unit_cost"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                defaultValue={
                                                    editing?.unitCost ?? ''
                                                }
                                                key={`c-${editing?.id ?? 'new'}`}
                                            />
                                            <InputError
                                                message={errors.unit_cost}
                                            />
                                        </div>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="notes">Notes</Label>
                                        <Input
                                            id="notes"
                                            name="notes"
                                            defaultValue={editing?.notes ?? ''}
                                            key={`no-${editing?.id ?? 'new'}`}
                                        />
                                        <InputError message={errors.notes} />
                                    </div>
                                    <div className="flex items-center gap-2">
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
                                                editing?.isActive ?? true
                                            }
                                            key={`a-${editing?.id ?? 'new'}`}
                                            className="size-4 rounded border"
                                        />
                                        <Label htmlFor="is_active">
                                            Active
                                        </Label>
                                    </div>
                                    <div className="flex gap-2">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {editing
                                                ? 'Save changes'
                                                : 'Create item'}
                                        </Button>
                                        {editing && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => setEditing(null)}
                                            >
                                                Cancel
                                            </Button>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    </div>

                    <div className="space-y-4">
                        <div className="rounded-lg border bg-card p-4">
                            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                                <form
                                    onSubmit={submitSearch}
                                    className="flex w-full gap-2 md:max-w-sm"
                                >
                                    <div className="relative flex-1">
                                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input
                                            value={q}
                                            onChange={(e) =>
                                                setQ(e.target.value)
                                            }
                                            placeholder="Search name or SKU"
                                            className="pl-9"
                                        />
                                    </div>
                                    <Button type="submit" variant="outline">
                                        Search
                                    </Button>
                                </form>
                                <div className="flex flex-wrap gap-2">
                                    {[
                                        ['', 'All'],
                                        ['active', 'Active'],
                                        ['low', 'Low stock'],
                                        ['inactive', 'Inactive'],
                                    ].map(([v, l]) => (
                                        <Button
                                            key={v}
                                            size="sm"
                                            variant={
                                                (filters.status || '') === v
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() => setStatus(v)}
                                        >
                                            {l}
                                        </Button>
                                    ))}
                                </div>
                            </div>
                        </div>

                        <div className="theme-table-wrap">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Item
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Stock
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Reorder
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Status
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {items.data.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                No inventory items yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        items.data.map((item) => (
                                            <tr
                                                key={item.id}
                                                className="border-t align-top"
                                            >
                                                <td className="px-4 py-3">
                                                    <div className="font-medium">
                                                        {item.name}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {item.sku ?? 'No SKU'} ·{' '}
                                                        {item.unit}
                                                        {item.unitCost !== null
                                                            ? ` · ${item.unitCost}`
                                                            : ''}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 font-medium">
                                                    {item.currentStock}{' '}
                                                    <span className="font-normal text-muted-foreground">
                                                        {item.unit}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-muted-foreground">
                                                    {item.reorderLevel}{' '}
                                                    {item.unit}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap gap-1">
                                                        {item.isLowStock &&
                                                            item.isActive && (
                                                                <Badge variant="destructive">
                                                                    Low
                                                                </Badge>
                                                            )}
                                                        <Badge
                                                            variant={
                                                                item.isActive
                                                                    ? 'secondary'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {item.isActive
                                                                ? 'Active'
                                                                : 'Inactive'}
                                                        </Badge>
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex justify-end gap-2">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setEditing(item)
                                                            }
                                                        >
                                                            Edit
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            asChild
                                                        >
                                                            <Link
                                                                href={base(
                                                                    `/${item.id}/movements`,
                                                                )}
                                                            >
                                                                History
                                                            </Link>
                                                        </Button>
                                                    </div>
                                                    <details className="mt-2">
                                                        <summary className="cursor-pointer text-xs text-muted-foreground hover:text-foreground">
                                                            Adjust stock
                                                        </summary>
                                                        <Form
                                                            method="post"
                                                            action={base(
                                                                `/${item.id}/adjust`,
                                                            )}
                                                            options={{
                                                                preserveScroll: true,
                                                            }}
                                                            className="mt-2 grid gap-2"
                                                        >
                                                            {({
                                                                processing,
                                                            }) => (
                                                                <>
                                                                    <div className="grid grid-cols-2 gap-2">
                                                                        <select
                                                                            name="type"
                                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                            defaultValue="in"
                                                                        >
                                                                            <option value="in">
                                                                                Stock
                                                                                in
                                                                            </option>
                                                                            <option value="out">
                                                                                Stock
                                                                                out
                                                                            </option>
                                                                            <option value="waste">
                                                                                Waste
                                                                            </option>
                                                                            <option value="adjustment">
                                                                                Set
                                                                                exact
                                                                            </option>
                                                                        </select>
                                                                        <Input
                                                                            name="quantity"
                                                                            type="number"
                                                                            min="0.001"
                                                                            step="0.001"
                                                                            placeholder="Qty"
                                                                            required
                                                                        />
                                                                    </div>
                                                                    <Input
                                                                        name="reason"
                                                                        placeholder="Reason (optional)"
                                                                    />
                                                                    <Button
                                                                        type="submit"
                                                                        size="sm"
                                                                        variant="secondary"
                                                                        disabled={
                                                                            processing
                                                                        }
                                                                    >
                                                                        Apply
                                                                    </Button>
                                                                </>
                                                            )}
                                                        </Form>
                                                    </details>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <PaginationControls
                            links={items.links}
                            from={items.from}
                            to={items.to}
                            total={items.total}
                            label="items"
                        />
                    </div>
                </div>
            </div>
        </>
    );
}

InventoryIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Inventory',
            href: `/${props.currentTeam?.slug ?? ''}/inventory`,
        },
    ],
});
