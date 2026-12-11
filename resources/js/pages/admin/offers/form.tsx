import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { index, store, update } from '@/routes/admin/offers';

type Offer = {
    id: number;
    title: string;
    slug: string;
    code: string | null;
    description: string | null;
    discountType: 'percent' | 'fixed';
    discountPercent: number | null;
    discountAmount: number | null;
    minTotal: number | null;
    maxDiscount: number | null;
    maxUses: number | null;
    startsAt: string | null;
    endsAt: string | null;
    isActive: boolean;
} | null;

export default function OfferForm({ offer }: { offer: Offer }) {
    const slug = useCurrentTeamSlug();
    const action = offer ? update.form([slug, offer.id]) : store.form(slug);

    return (
        <>
            <Head title={offer ? 'Edit promo code' : 'New promo code'} />
            <div className="w-full space-y-4 p-4">
                <div className="space-y-2">
                    <Button variant="ghost" size="sm" asChild className="-ml-3">
                        <Link href={index.url(slug)}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Promo codes
                        </Link>
                    </Button>
                    <Heading
                        title={offer ? 'Edit promo code' : 'New promo code'}
                        description="Set discount rules and validity."
                    />
                </div>
                <Form {...action} className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <div className="rounded-lg border bg-card p-4 md:p-5">
                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="title">Title</Label>
                                        <Input
                                            id="title"
                                            name="title"
                                            defaultValue={offer?.title ?? ''}
                                            required
                                        />
                                        {errors.title && (
                                            <p className="text-sm text-destructive">
                                                {errors.title}
                                            </p>
                                        )}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="slug">Slug</Label>
                                        <Input
                                            id="slug"
                                            name="slug"
                                            defaultValue={offer?.slug ?? ''}
                                            required
                                        />
                                        {errors.slug && (
                                            <p className="text-sm text-destructive">
                                                {errors.slug}
                                            </p>
                                        )}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="code">Code</Label>
                                        <Input
                                            id="code"
                                            name="code"
                                            defaultValue={offer?.code ?? ''}
                                            placeholder="SAVE10"
                                        />
                                        {errors.code && (
                                            <p className="text-sm text-destructive">
                                                {errors.code}
                                            </p>
                                        )}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="discount_type">
                                            Discount type
                                        </Label>
                                        <select
                                            id="discount_type"
                                            name="discount_type"
                                            defaultValue={
                                                offer?.discountType ?? 'percent'
                                            }
                                            className="h-9 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                        >
                                            <option value="percent">
                                                Percent
                                            </option>
                                            <option value="fixed">
                                                Fixed amount
                                            </option>
                                        </select>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="discount_percent">
                                            Discount percent
                                        </Label>
                                        <Input
                                            id="discount_percent"
                                            name="discount_percent"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            max="100"
                                            defaultValue={
                                                offer?.discountPercent ?? ''
                                            }
                                        />
                                        {errors.discount_percent && (
                                            <p className="text-sm text-destructive">
                                                {errors.discount_percent}
                                            </p>
                                        )}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="discount_amount">
                                            Discount amount
                                        </Label>
                                        <Input
                                            id="discount_amount"
                                            name="discount_amount"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            defaultValue={
                                                offer?.discountAmount ?? ''
                                            }
                                        />
                                        {errors.discount_amount && (
                                            <p className="text-sm text-destructive">
                                                {errors.discount_amount}
                                            </p>
                                        )}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="min_total">
                                            Minimum total
                                        </Label>
                                        <Input
                                            id="min_total"
                                            name="min_total"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            defaultValue={offer?.minTotal ?? ''}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="max_discount">
                                            Max discount
                                        </Label>
                                        <Input
                                            id="max_discount"
                                            name="max_discount"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            defaultValue={
                                                offer?.maxDiscount ?? ''
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="max_uses">
                                            Max uses
                                        </Label>
                                        <Input
                                            id="max_uses"
                                            name="max_uses"
                                            type="number"
                                            min="1"
                                            defaultValue={offer?.maxUses ?? ''}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="starts_at">
                                            Starts at
                                        </Label>
                                        <Input
                                            id="starts_at"
                                            name="starts_at"
                                            type="datetime-local"
                                            defaultValue={
                                                offer?.startsAt?.slice(0, 16) ??
                                                ''
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="ends_at">Ends at</Label>
                                        <Input
                                            id="ends_at"
                                            name="ends_at"
                                            type="datetime-local"
                                            defaultValue={
                                                offer?.endsAt?.slice(0, 16) ??
                                                ''
                                            }
                                        />
                                        {errors.ends_at && (
                                            <p className="text-sm text-destructive">
                                                {errors.ends_at}
                                            </p>
                                        )}
                                    </div>
                                    <div className="grid gap-2 md:col-span-2 xl:col-span-3">
                                        <Label htmlFor="description">
                                            Description
                                        </Label>
                                        <textarea
                                            id="description"
                                            name="description"
                                            defaultValue={
                                                offer?.description ?? ''
                                            }
                                            className="min-h-24 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                        />
                                    </div>
                                    <label className="flex items-center gap-2 text-sm md:col-span-2 xl:col-span-3">
                                        <Checkbox
                                            name="is_active"
                                            value="1"
                                            defaultChecked={
                                                offer?.isActive ?? true
                                            }
                                        />
                                        Active
                                    </label>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    {offer ? 'Save changes' : 'Create promo'}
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

OfferForm.layout = { breadcrumbs: [{ title: 'Promo codes' }] };
