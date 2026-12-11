import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index as customers, store, update } from '@/routes/admin/customers';

type Customer = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    notes: string | null;
    isActive: boolean;
};

export default function CustomerForm({
    customer,
}: {
    customer: Customer | null;
}) {
    const slug = useCurrentTeamSlug();
    const action = customer
        ? update.form([slug, customer.id])
        : store.form(slug);

    return (
        <>
            <Head title={customer ? 'Edit customer' : 'New customer'} />
            <div className="w-full space-y-4 p-4">
                <div className="space-y-2">
                    <Button variant="ghost" size="sm" asChild className="-ml-3">
                        <Link href={customers.url(slug)}>
                            <ArrowLeft className="mr-2 h-4 w-4" /> Customers
                        </Link>
                    </Button>
                    <Heading
                        title={customer ? 'Edit customer' : 'New customer'}
                        description="Registered restaurant customers get a wallet automatically."
                    />
                </div>
                <Form {...action} className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <div className="rounded-lg border bg-card p-4 md:p-5">
                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name *</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            defaultValue={customer?.name ?? ''}
                                            required
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="phone">Phone</Label>
                                        <Input
                                            id="phone"
                                            name="phone"
                                            type="tel"
                                            defaultValue={customer?.phone ?? ''}
                                        />
                                        <InputError message={errors.phone} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">Email</Label>
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            defaultValue={customer?.email ?? ''}
                                        />
                                        <InputError message={errors.email} />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="address">Address</Label>
                                        <Input
                                            id="address"
                                            name="address"
                                            defaultValue={
                                                customer?.address ?? ''
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="notes">Notes</Label>
                                        <Textarea
                                            id="notes"
                                            name="notes"
                                            rows={3}
                                            defaultValue={customer?.notes ?? ''}
                                        />
                                    </div>
                                    {customer ? (
                                        <label className="flex items-center gap-2 text-sm md:col-span-2 xl:col-span-3">
                                            <input
                                                type="hidden"
                                                name="is_active"
                                                value="0"
                                            />
                                            <input
                                                type="checkbox"
                                                name="is_active"
                                                value="1"
                                                defaultChecked={
                                                    customer.isActive
                                                }
                                            />{' '}
                                            Active customer
                                        </label>
                                    ) : null}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    {customer
                                        ? 'Save changes'
                                        : 'Save customer'}
                                </Button>
                                <Button type="button" variant="outline" asChild>
                                    <Link href={customers.url(slug)}>
                                        Cancel
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
