import { Head, router, usePage } from '@inertiajs/react';
import { Search, SlidersHorizontal } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { PageHeader } from '@/components/public/page-header';
import { RoomCard } from '@/components/public/room-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { rooms as roomsRoute } from '@/routes/public';
import type { RoomTypeData } from '@/types';

type AmenityOption = { id: number; name: string; slug: string };

type Filters = {
    capacity: string;
    max_price: string;
    amenity: string;
    check_in: string;
    check_out: string;
};

type Props = {
    roomTypes: RoomTypeData[];
    amenitiesList: AmenityOption[];
    filters: Filters;
};

export default function Rooms({ roomTypes, amenitiesList, filters }: Props) {
    const hotel = usePage().props.hotel!;
    const [form, setForm] = useState<Filters>({
        capacity: filters.capacity ? String(filters.capacity) : '',
        max_price: filters.max_price ? String(filters.max_price) : '',
        amenity: filters.amenity ?? '',
        check_in: filters.check_in ?? '',
        check_out: filters.check_out ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            roomsRoute(hotel.slug).url,
            Object.fromEntries(
                Object.entries(form).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true },
        );
    };

    const reset = () => {
        setForm({
            capacity: '',
            max_price: '',
            amenity: '',
            check_in: '',
            check_out: '',
        });
        router.get(roomsRoute(hotel.slug).url, {}, { preserveState: true });
    };

    return (
        <PublicLayout
            title="Rooms & suites"
            description="Browse available rooms and suites, filter by dates and amenities, and book your stay."
        >
            <Head title="Rooms & suites" />

            <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Your stay"
                    title="Rooms & suites"
                    description="Find the perfect room for your stay. Filter by dates, price and the amenities that matter to you."
                />

                <form
                    onSubmit={submit}
                    className="mt-12 rounded-xl border bg-card p-5 shadow-sm"
                >
                    <div className="mb-4 flex items-center gap-2 text-sm font-medium">
                        <SlidersHorizontal className="h-4 w-4" /> Filter rooms
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                        <div className="space-y-1.5">
                            <Label htmlFor="check_in">Check in</Label>
                            <Input
                                id="check_in"
                                type="date"
                                value={form.check_in}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        check_in: event.target.value,
                                    })
                                }
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="check_out">Check out</Label>
                            <Input
                                id="check_out"
                                type="date"
                                min={form.check_in || undefined}
                                value={form.check_out}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        check_out: event.target.value,
                                    })
                                }
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="capacity">Guests</Label>
                            <Select
                                value={form.capacity || undefined}
                                onValueChange={(value) =>
                                    setForm({ ...form, capacity: value })
                                }
                            >
                                <SelectTrigger id="capacity" className="w-full">
                                    <SelectValue placeholder="Any" />
                                </SelectTrigger>
                                <SelectContent>
                                    {[1, 2, 3, 4, 5, 6].map((count) => (
                                        <SelectItem
                                            key={count}
                                            value={String(count)}
                                        >
                                            {count}+{' '}
                                            {count === 1 ? 'guest' : 'guests'}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="amenity">Amenity</Label>
                            <Select
                                value={form.amenity || undefined}
                                onValueChange={(value) =>
                                    setForm({ ...form, amenity: value })
                                }
                            >
                                <SelectTrigger id="amenity" className="w-full">
                                    <SelectValue placeholder="Any" />
                                </SelectTrigger>
                                <SelectContent>
                                    {amenitiesList.map((amenity) => (
                                        <SelectItem
                                            key={amenity.id}
                                            value={amenity.slug}
                                        >
                                            {amenity.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="max_price">Max price / night</Label>
                            <Input
                                id="max_price"
                                type="number"
                                min="0"
                                step="1000"
                                placeholder="Any"
                                value={form.max_price}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        max_price: event.target.value,
                                    })
                                }
                            />
                        </div>
                    </div>
                    <div className="mt-5 flex gap-3">
                        <Button type="submit">
                            <Search className="h-4 w-4" /> Search
                        </Button>
                        <Button type="button" variant="ghost" onClick={reset}>
                            Reset
                        </Button>
                    </div>
                </form>

                <div className="mt-10 flex items-center justify-between">
                    <p className="text-sm text-muted-foreground">
                        {roomTypes.length}{' '}
                        {roomTypes.length === 1 ? 'room type' : 'room types'}{' '}
                        available
                    </p>
                </div>

                {roomTypes.length ? (
                    <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {roomTypes.map((roomType) => (
                            <RoomCard key={roomType.id} roomType={roomType} />
                        ))}
                    </div>
                ) : (
                    <div className="mt-6">
                        <EmptyState
                            title="No rooms match your filters"
                            description="Try widening your dates, increasing the price limit or removing an amenity."
                            action={
                                <Button onClick={reset}>Clear filters</Button>
                            }
                        />
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
