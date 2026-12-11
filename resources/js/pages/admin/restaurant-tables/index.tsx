import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';
import {
    destroy,
    index as tablesIndex,
    store,
    update,
} from '@/routes/admin/restaurant-tables';

type Table = {
    id: number;
    name: string;
    capacity: number;
    location: string | null;
    isActive: boolean;
};

export default function RestaurantTablesIndex({
    tables: result,
}: {
    tables: Paginator<Table>;
}) {
    const slug = useCurrentTeamSlug();
    return (
        <>
            <Head title="Restaurant tables" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Restaurant tables"
                    description="Manage dining tables used for reservations and POS orders."
                />
                <div className="theme-card p-4">
                    <h2 className="mb-3 font-medium">Add table</h2>
                    <Form
                        {...store.form(slug)}
                        className="grid gap-3 md:grid-cols-5"
                    >
                        {({ processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input id="name" name="name" required />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="capacity">Capacity</Label>
                                    <Input
                                        id="capacity"
                                        name="capacity"
                                        type="number"
                                        min="1"
                                        defaultValue="2"
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="location">Location</Label>
                                    <Input id="location" name="location" />
                                </div>
                                <label className="flex items-center gap-2 pt-7 text-sm">
                                    <input
                                        type="checkbox"
                                        name="is_active"
                                        value="1"
                                        defaultChecked
                                    />{' '}
                                    Active
                                </label>
                                <div className="flex items-end">
                                    <Button
                                        disabled={processing}
                                        type="submit"
                                        className="w-full"
                                    >
                                        Add
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </div>
                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Name</th>
                                <th className="px-4 py-3">Capacity</th>
                                <th className="px-4 py-3">Location</th>
                                <th className="px-4 py-3">Active</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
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
                                        No tables yet.
                                    </td>
                                </tr>
                            ) : (
                                result.data.map((table) => (
                                    <tr
                                        key={table.id}
                                        className="border-t align-top"
                                    >
                                        <td className="px-4 py-3" colSpan={4}>
                                            <Form
                                                {...update.form([
                                                    slug,
                                                    table.id,
                                                ])}
                                                className="grid gap-2 md:grid-cols-4"
                                            >
                                                {({ processing }) => (
                                                    <>
                                                        <Input
                                                            name="name"
                                                            defaultValue={
                                                                table.name
                                                            }
                                                            required
                                                        />
                                                        <Input
                                                            name="capacity"
                                                            type="number"
                                                            min="1"
                                                            defaultValue={
                                                                table.capacity
                                                            }
                                                            required
                                                        />
                                                        <Input
                                                            name="location"
                                                            defaultValue={
                                                                table.location ??
                                                                ''
                                                            }
                                                        />
                                                        <label className="flex items-center gap-2 text-sm">
                                                            <input
                                                                type="checkbox"
                                                                name="is_active"
                                                                value="1"
                                                                defaultChecked={
                                                                    table.isActive
                                                                }
                                                            />{' '}
                                                            Active{' '}
                                                            <Button
                                                                size="sm"
                                                                type="submit"
                                                                variant="outline"
                                                                disabled={
                                                                    processing
                                                                }
                                                                className="ml-auto"
                                                            >
                                                                Save
                                                            </Button>
                                                        </label>
                                                    </>
                                                )}
                                            </Form>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Form
                                                {...destroy.form([
                                                    slug,
                                                    table.id,
                                                ])}
                                            >
                                                {({ processing }) => (
                                                    <Button
                                                        size="sm"
                                                        variant="destructive"
                                                        disabled={processing}
                                                    >
                                                        Delete
                                                    </Button>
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
                    links={result.links}
                    from={result.from}
                    to={result.to}
                    total={result.total}
                    label="tables"
                />
            </div>
        </>
    );
}

RestaurantTablesIndex.layout = (props: {
    currentTeam?: { slug: string } | null;
}) => ({
    breadcrumbs: [
        {
            title: 'Restaurant tables',
            href: tablesIndex.url(props.currentTeam?.slug ?? ''),
        },
    ],
});
