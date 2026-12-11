import { Head, useForm, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/public/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '@/layouts/public/layout';

type Props = {
    tables: Array<{
        id: number;
        name: string;
        capacity: number;
        location: string | null;
    }>;
    prefill: { name: string; phone: string; email: string };
};

export default function Reservation({ tables, prefill }: Props) {
    const hotel = usePage().props.hotel!;

    const form = useForm({
        restaurant_table_id: '',
        contact_name: prefill.name,
        contact_phone: prefill.phone,
        contact_email: prefill.email,
        reservation_date: '',
        reservation_time: '19:00',
        party_size: '2',
        special_requests: '',
    });

    const errors = form.errors as Record<string, string>;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(`/h/${hotel.slug}/reserve`);
    };

    return (
        <PublicLayout title="Reserve a table">
            <Head title="Reserve a table" />
            <div className="mx-auto max-w-2xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Restaurant"
                    title="Reserve a table"
                    description={`Book a table at ${hotel.name}. We hold reserved tables for 15 minutes past the booking time.`}
                />

                <form
                    onSubmit={submit}
                    className="mt-10 space-y-5 rounded-xl border bg-card p-6"
                >
                    <div>
                        <Label htmlFor="restaurant_table_id">Table</Label>
                        <select
                            id="restaurant_table_id"
                            value={form.data.restaurant_table_id}
                            onChange={(event) =>
                                form.setData(
                                    'restaurant_table_id',
                                    event.target.value,
                                )
                            }
                            className="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm"
                        >
                            <option value="">Choose a table</option>
                            {tables.map((table) => (
                                <option key={table.id} value={table.id}>
                                    {table.name} · seats {table.capacity}
                                    {table.location
                                        ? ` · ${table.location}`
                                        : ''}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.restaurant_table_id} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div>
                            <Label htmlFor="reservation_date">Date</Label>
                            <Input
                                id="reservation_date"
                                type="date"
                                value={form.data.reservation_date}
                                onChange={(event) =>
                                    form.setData(
                                        'reservation_date',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={errors.reservation_date} />
                        </div>
                        <div>
                            <Label htmlFor="reservation_time">Time</Label>
                            <Input
                                id="reservation_time"
                                type="time"
                                value={form.data.reservation_time}
                                onChange={(event) =>
                                    form.setData(
                                        'reservation_time',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={errors.reservation_time} />
                        </div>
                        <div>
                            <Label htmlFor="party_size">Party size</Label>
                            <Input
                                id="party_size"
                                type="number"
                                min="1"
                                max="50"
                                value={form.data.party_size}
                                onChange={(event) =>
                                    form.setData(
                                        'party_size',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={errors.party_size} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="contact_name">Name</Label>
                            <Input
                                id="contact_name"
                                value={form.data.contact_name}
                                onChange={(event) =>
                                    form.setData(
                                        'contact_name',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            <InputError message={errors.contact_name} />
                        </div>
                        <div>
                            <Label htmlFor="contact_phone">Phone</Label>
                            <Input
                                id="contact_phone"
                                value={form.data.contact_phone}
                                onChange={(event) =>
                                    form.setData(
                                        'contact_phone',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            <InputError message={errors.contact_phone} />
                        </div>
                    </div>

                    <div>
                        <Label htmlFor="contact_email">
                            Email for confirmation
                        </Label>
                        <Input
                            id="contact_email"
                            type="email"
                            value={form.data.contact_email}
                            onChange={(event) =>
                                form.setData(
                                    'contact_email',
                                    event.target.value,
                                )
                            }
                        />
                        <InputError message={errors.contact_email} />
                    </div>

                    <div>
                        <Label htmlFor="special_requests">
                            Special requests
                        </Label>
                        <Input
                            id="special_requests"
                            value={form.data.special_requests}
                            onChange={(event) =>
                                form.setData(
                                    'special_requests',
                                    event.target.value,
                                )
                            }
                            placeholder="Birthday, window seat, allergies…"
                        />
                        <InputError message={errors.special_requests} />
                    </div>

                    <Button
                        type="submit"
                        size="lg"
                        className="w-full"
                        disabled={form.processing}
                    >
                        Request reservation
                    </Button>
                </form>
            </div>
        </PublicLayout>
    );
}
