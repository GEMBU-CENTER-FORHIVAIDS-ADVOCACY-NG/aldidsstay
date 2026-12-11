import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';

type Rate = {
    id: number;
    roomType: string | null;
    roomTypeId: number;
    startsOn: string | null;
    endsOn: string | null;
    nightlyRate: number;
    label: string | null;
};

type Props = {
    rates: Paginator<Rate>;
    roomTypes: Array<{ id: number; label: string }>;
};

export default function RatesIndex({ rates, roomTypes }: Props) {
    const slug = useCurrentTeamSlug();
    const [editing, setEditing] = useState<Rate | null>(null);

    const deleteRate = (rate: Rate) => {
        if (
            window.confirm(
                `Delete the seasonal rate for ${rate.roomType ?? 'this room type'}?`,
            )
        ) {
            router.delete(`/${slug}/rates/${rate.id}`);
        }
    };

    return (
        <>
            <Head title="Seasonal rates" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Seasonal rates"
                    description="Date-range nightly rate overrides per room type. They replace the base price for stays fully inside the range."
                />

                <div className="theme-card p-4">
                    <h2 className="mb-3 font-medium">
                        {editing ? 'Edit seasonal rate' : 'New seasonal rate'}
                    </h2>
                    <Form
                        key={editing?.id ?? 'new'}
                        method={editing ? 'put' : 'post'}
                        action={
                            editing
                                ? `/${slug}/rates/${editing.id}`
                                : `/${slug}/rates`
                        }
                        className="grid gap-3 md:grid-cols-5"
                        onSuccess={() => setEditing(null)}
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="room_type_id">
                                        Room type
                                    </Label>
                                    <select
                                        id="room_type_id"
                                        name="room_type_id"
                                        required
                                        defaultValue={editing?.roomTypeId ?? ''}
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option value="">Choose…</option>
                                        {roomTypes.map((type) => (
                                            <option
                                                key={type.id}
                                                value={type.id}
                                            >
                                                {type.label}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.room_type_id && (
                                        <p className="text-sm text-destructive">
                                            {errors.room_type_id}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="starts_on">Starts</Label>
                                    <Input
                                        id="starts_on"
                                        name="starts_on"
                                        type="date"
                                        required
                                        defaultValue={editing?.startsOn ?? ''}
                                    />
                                    {errors.starts_on && (
                                        <p className="text-sm text-destructive">
                                            {errors.starts_on}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="ends_on">Ends</Label>
                                    <Input
                                        id="ends_on"
                                        name="ends_on"
                                        type="date"
                                        required
                                        defaultValue={editing?.endsOn ?? ''}
                                    />
                                    {errors.ends_on && (
                                        <p className="text-sm text-destructive">
                                            {errors.ends_on}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="nightly_rate">
                                        Nightly rate
                                    </Label>
                                    <Input
                                        id="nightly_rate"
                                        name="nightly_rate"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        required
                                        defaultValue={
                                            editing?.nightlyRate ?? ''
                                        }
                                    />
                                    {errors.nightly_rate && (
                                        <p className="text-sm text-destructive">
                                            {errors.nightly_rate}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="label">Label</Label>
                                    <Input
                                        id="label"
                                        name="label"
                                        defaultValue={editing?.label ?? ''}
                                        placeholder="Festive season"
                                    />
                                </div>
                                <div className="flex gap-2 md:col-span-5">
                                    <Button type="submit" disabled={processing}>
                                        {editing ? 'Save rate' : 'Add rate'}
                                    </Button>
                                    {editing ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setEditing(null)}
                                        >
                                            Cancel edit
                                        </Button>
                                    ) : null}
                                </div>
                            </>
                        )}
                    </Form>
                </div>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Room type</th>
                                <th className="px-4 py-3">Period</th>
                                <th className="px-4 py-3 text-right">
                                    Nightly rate
                                </th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {rates.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        No seasonal rates yet — room types use
                                        their base price.
                                    </td>
                                </tr>
                            ) : (
                                rates.data.map((rate) => (
                                    <tr key={rate.id} className="border-t">
                                        <td className="px-4 py-3">
                                            <span className="font-medium">
                                                {rate.roomType ?? '—'}
                                            </span>
                                            {rate.label ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    {rate.label}
                                                </span>
                                            ) : null}
                                        </td>
                                        <td className="px-4 py-3">
                                            {rate.startsOn} → {rate.endsOn}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {rate.nightlyRate.toLocaleString(
                                                'en-NG',
                                                { minimumFractionDigits: 2 },
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setEditing(rate)
                                                    }
                                                >
                                                    Edit
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        deleteRate(rate)
                                                    }
                                                >
                                                    Delete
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
                    links={rates.links}
                    from={rates.from}
                    to={rates.to}
                    total={rates.total}
                    label="rates"
                />
            </div>
        </>
    );
}

RatesIndex.layout = { breadcrumbs: [{ title: 'Seasonal rates' }] };
