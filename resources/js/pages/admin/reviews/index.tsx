import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import { destroy, index as reviews, update } from '@/routes/admin/reviews';
import { review as publicReview } from '@/routes/public';

type Review = {
    id: number; rating: number; comment: string; author: string; subject: string;
    isApproved: boolean; createdAt: string | null;
};

type Props = { reviews: { data: Review[]; total: number }; filters: { status: string } };

export default function ReviewsIndex({ reviews: paginated, filters }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Reviews" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading title="Reviews" description="Approve guest feedback before it appears on the public site." />
                    <div className="flex gap-2">
                        <Button asChild variant={filters.status === '' ? 'default' : 'outline'}><Link href={reviews.url(slug)}>All</Link></Button>
                        <Button asChild variant={filters.status === 'pending' ? 'default' : 'outline'}><Link href={reviews.url(slug, { query: { status: 'pending' } })}>Pending</Link></Button>
                        <Button asChild variant={filters.status === 'approved' ? 'default' : 'outline'}><Link href={reviews.url(slug, { query: { status: 'approved' } })}>Approved</Link></Button>
                        <Button asChild variant="ghost"><Link href={publicReview.url(slug)}>Public form</Link></Button>
                    </div>
                </div>

                <div className="space-y-3">
                    {paginated.data.length === 0 ? <p className="rounded-lg border p-6 text-center text-muted-foreground">No reviews for this filter.</p> : paginated.data.map((review) => (
                        <div key={review.id} className="rounded-lg border p-4">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="font-medium">{review.author} <span className="text-muted-foreground">· {review.subject}</span></p>
                                    <p className="text-sm text-amber-600">{'★'.repeat(review.rating)}{'☆'.repeat(5 - review.rating)}</p>
                                    <p className="mt-2 text-sm">{review.comment}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">{review.createdAt}</p>
                                </div>
                                <Badge variant={review.isApproved ? 'default' : 'secondary'}>{review.isApproved ? 'Approved' : 'Pending'}</Badge>
                            </div>
                            <div className="mt-3 flex gap-2">
                                <Form {...update.form([slug, review.id])}>
                                    {({ processing }) => (
                                        <>
                                            <input type="hidden" name="is_approved" value={review.isApproved ? '0' : '1'} />
                                            <Button type="submit" size="sm" variant="outline" disabled={processing}>
                                                {review.isApproved ? 'Reject' : 'Approve'}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                                <Form {...destroy.form([slug, review.id])}>
                                    {({ processing }) => <Button type="submit" size="sm" variant="destructive" disabled={processing}>Delete</Button>}
                                </Form>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </>
    );
}

ReviewsIndex.layout = { breadcrumbs: [{ title: 'Reviews' }] };
