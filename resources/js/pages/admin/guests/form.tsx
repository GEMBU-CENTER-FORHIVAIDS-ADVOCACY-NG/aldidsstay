import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as guests, store, update } from '@/routes/admin/guests';

type Guest = {
    id: number;
    fullName: string;
    email: string | null;
    phone: string | null;
    idType: string | null;
    idNumber: string | null;
    address: string | null;
    nationality: string | null;
    notes: string | null;
    isActive: boolean;
};

type Props = {
    guest: Guest | null;
    idTypes: Array<{ value: string; label: string }>;
};

export default function GuestForm({ guest, idTypes }: Props) {
    const slug = useCurrentTeamSlug();
    const action = guest ? update.form([slug, guest.id]) : store.form(slug);

    return (
        <>
            <Head title={guest ? 'Edit guest' : 'New guest'} />
            <div className="w-full space-y-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            asChild
                            className="-ml-3"
                        >
                            <Link href={guests.url(slug)}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Guests
                            </Link>
                        </Button>
                        <Heading
                            title={guest ? 'Edit guest' : 'New guest'}
                            description="Reuse a profile when the phone or email already exists at this hotel."
                        />
                    </div>
                </div>
                <Form
                    {...action}
                    encType="multipart/form-data"
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="rounded-lg border bg-card p-4 md:p-5">
                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <div className="grid gap-2 xl:col-span-1">
                                        <Label htmlFor="full_name">
                                            Full name *
                                        </Label>
                                        <Input
                                            id="full_name"
                                            name="full_name"
                                            defaultValue={guest?.fullName ?? ''}
                                            required
                                        />
                                        <InputError
                                            message={errors.full_name}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">Email</Label>
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            defaultValue={guest?.email ?? ''}
                                        />
                                        <InputError message={errors.email} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="phone">Phone</Label>
                                        <Input
                                            id="phone"
                                            name="phone"
                                            type="tel"
                                            defaultValue={guest?.phone ?? ''}
                                        />
                                        <InputError message={errors.phone} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="id_type">ID type</Label>
                                        <select
                                            id="id_type"
                                            name="id_type"
                                            defaultValue={guest?.idType ?? ''}
                                            className="h-9 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                        >
                                            <option value="">Select…</option>
                                            {idTypes.map((type) => (
                                                <option
                                                    key={type.value}
                                                    value={type.value}
                                                >
                                                    {type.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="id_number">
                                            ID number
                                        </Label>
                                        <Input
                                            id="id_number"
                                            name="id_number"
                                            defaultValue={guest?.idNumber ?? ''}
                                        />
                                        <InputError
                                            message={errors.id_number}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="nationality">
                                            Nationality
                                        </Label>
                                        <Input
                                            id="nationality"
                                            name="nationality"
                                            defaultValue={
                                                guest?.nationality ?? ''
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="id_photo">
                                            ID photo
                                        </Label>
                                        <Input
                                            id="id_photo"
                                            name="id_photo"
                                            type="file"
                                            accept="image/*"
                                        />
                                        <InputError message={errors.id_photo} />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="address">Address</Label>
                                        <Input
                                            id="address"
                                            name="address"
                                            defaultValue={guest?.address ?? ''}
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="notes">Notes</Label>
                                        <Textarea
                                            id="notes"
                                            name="notes"
                                            rows={3}
                                            defaultValue={guest?.notes ?? ''}
                                        />
                                    </div>
                                    {guest ? (
                                        <label className="flex items-center gap-2 text-sm md:col-span-2 xl:col-span-3">
                                            <input
                                                type="checkbox"
                                                name="is_active"
                                                value="1"
                                                defaultChecked={guest.isActive}
                                            />{' '}
                                            Active guest
                                        </label>
                                    ) : null}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    {guest ? 'Save changes' : 'Save guest'}
                                </Button>
                                <Button type="button" variant="outline" asChild>
                                    <Link href={guests.url(slug)}>Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

GuestForm.layout = {
    breadcrumbs: [{ title: 'Guests' }, { title: 'Guest form' }],
};
