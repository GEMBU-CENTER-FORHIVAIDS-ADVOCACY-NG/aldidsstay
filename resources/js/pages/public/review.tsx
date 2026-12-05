import { Head, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Star } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { PageHeader } from '@/components/public/page-header';
import PublicLayout from '@/layouts/public/layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { store as storeReview } from '@/routes/public/review';

type Review = {
    id: number;
    rating: number;
    comment: string;
    author: string;
    subject: string;
};

type Props = {
    reviews: Review[];
    prefill?: { booking_reference?: string; order_number?: string };
};

type FormData = {
    name: string;
    email: string;
    rating: string;
    comment: string;
    booking_reference: string;
    order_number: string;
};

export default function Review({ reviews, prefill }: Props) {
    const hotel = usePage().props.hotel;
    const slug = hotel?.slug ?? '';
    const flash = usePage().props.flash as { status?: string } | undefined;
    const [rating, setRating] = useState(5);
    const form = useForm<FormData>({
        name: '',
        email: '',
        rating: '5',
        comment: '',
        booking_reference: prefill?.booking_reference ?? '',
        order_number: prefill?.order_number ?? '',
    });
    const average = reviews.length
        ? reviews.reduce((s, r) => s + r.rating, 0) / reviews.length
        : 0;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(storeReview.url(slug), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <PublicLayout title="Leave a review">
            <Head title="Leave a review" />
            <div className="mx-auto max-w-4xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Guest feedback"
                    title={`Review ${hotel?.name ?? 'our hotel'}`}
                    description="Share your stay with future guests. Reviews are published after moderation."
                />

                <div className="mt-10 grid gap-8 lg:grid-cols-[1fr_320px]">
                    <form
                        onSubmit={submit}
                        className="space-y-5 rounded-xl border bg-card p-6 shadow-sm sm:p-8"
                    >
                        {flash?.status === 'review-sent' ? (
                            <div className="flex items-center gap-2 rounded-lg border border-green-500/30 bg-green-500/10 p-4 text-sm text-green-700 dark:text-green-300">
                                <CheckCircle2 className="h-5 w-5" /> Thank you —
                                your review is awaiting approval.
                            </div>
                        ) : null}
                        <p className="text-sm text-muted-foreground">
                            Reviews are verified: provide a checked-out booking
                            reference or completed order number with the same
                            email used for it.
                        </p>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="name">Full name *</Label>
                                <Input
                                    id="name"
                                    required
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                />
                                {form.errors.name ? (
                                    <p className="text-sm text-destructive">
                                        {form.errors.name}
                                    </p>
                                ) : null}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="email">Email *</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    value={form.data.email}
                                    onChange={(event) =>
                                        form.setData(
                                            'email',
                                            event.target.value,
                                        )
                                    }
                                />
                                {form.errors.email ? (
                                    <p className="text-sm text-destructive">
                                        {form.errors.email}
                                    </p>
                                ) : null}
                            </div>
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="booking_reference">
                                    Booking reference
                                </Label>
                                <Input
                                    id="booking_reference"
                                    value={form.data.booking_reference}
                                    onChange={(e) =>
                                        form.setData(
                                            'booking_reference',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="e.g. BK-ABC123"
                                />
                                {form.errors.booking_reference ? (
                                    <p className="text-sm text-destructive">
                                        {form.errors.booking_reference}
                                    </p>
                                ) : null}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="order_number">
                                    Order number
                                </Label>
                                <Input
                                    id="order_number"
                                    value={form.data.order_number}
                                    onChange={(e) =>
                                        form.setData(
                                            'order_number',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="e.g. ORD-12345"
                                />
                                {form.errors.order_number ? (
                                    <p className="text-sm text-destructive">
                                        {form.errors.order_number}
                                    </p>
                                ) : null}
                            </div>
                        </div>
                        <div className="space-y-1.5">
                            <Label>Rating</Label>
                            <div className="flex gap-1">
                                {[1, 2, 3, 4, 5].map((value) => (
                                    <button
                                        key={value}
                                        type="button"
                                        onClick={() => {
                                            setRating(value);
                                            form.setData(
                                                'rating',
                                                String(value),
                                            );
                                        }}
                                        aria-label={`${value} stars`}
                                    >
                                        <Star
                                            className={`h-7 w-7 ${value <= rating ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground'}`}
                                        />
                                    </button>
                                ))}
                            </div>
                            {form.errors.rating ? (
                                <p className="text-sm text-destructive">
                                    {form.errors.rating}
                                </p>
                            ) : null}
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="comment">Your review *</Label>
                            <Textarea
                                id="comment"
                                rows={6}
                                required
                                minLength={10}
                                value={form.data.comment}
                                onChange={(event) =>
                                    form.setData('comment', event.target.value)
                                }
                            />
                            {form.errors.comment ? (
                                <p className="text-sm text-destructive">
                                    {form.errors.comment}
                                </p>
                            ) : null}
                        </div>
                        <Button
                            type="submit"
                            size="lg"
                            disabled={form.processing}
                        >
                            Submit review
                        </Button>
                    </form>

                    <aside className="rounded-xl border bg-card p-6">
                        <h2 className="font-semibold">Guest reviews</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {reviews.length
                                ? `${average.toFixed(1)} / 5 average from ${reviews.length} recent review${reviews.length === 1 ? '' : 's'}.`
                                : 'No published reviews yet.'}
                        </p>
                        <div className="mt-4 space-y-4 text-sm">
                            {reviews.map((review) => (
                                <div
                                    key={review.id}
                                    className="border-t pt-3 first:border-0 first:pt-0"
                                >
                                    <p className="text-amber-600">
                                        {'★'.repeat(review.rating)}
                                    </p>
                                    <p>{review.comment}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {review.author} · {review.subject}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
