import { Head, Link } from '@inertiajs/react';
import { Building2, Clock3, Compass, HeartHandshake } from 'lucide-react';
import PublicLayout from '@/layouts/public/layout';
import { PageHeader } from '@/components/public/page-header';
import { RatingStars } from '@/components/public/rating-stars';
import { Button } from '@/components/ui/button';
import { rooms } from '@/routes/public';
import { usePage } from '@inertiajs/react';
import type { HotelAmenity, ReviewData } from '@/types';

type Props = {
    amenities: HotelAmenity[];
    reviews: ReviewData[];
    coverUrl: string | null;
};

export default function About({ amenities, reviews, coverUrl }: Props) {
    const { hotel } = usePage().props;

    return (
        <PublicLayout
            title="About us"
            description={hotel?.description ?? undefined}
        >
            <Head title="About us" />

            <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Our story"
                    title={`About ${hotel?.name ?? 'us'}`}
                    description={hotel?.description ?? undefined}
                />

                <div className="mt-12 grid items-center gap-10 lg:grid-cols-2">
                    <div className="overflow-hidden rounded-xl bg-muted">
                        {coverUrl ? (
                            <img
                                src={coverUrl}
                                alt={`${hotel?.name} property`}
                                className="aspect-[4/3] h-full w-full object-cover"
                            />
                        ) : (
                            <div className="flex aspect-[4/3] items-center justify-center">
                                <Building2 className="h-16 w-16 text-muted-foreground/30" />
                            </div>
                        )}
                    </div>
                    <div className="space-y-6">
                        <div>
                            <h2 className="text-2xl font-semibold">
                                A place to feel at home
                            </h2>
                            <p className="mt-3 leading-relaxed text-muted-foreground">
                                Located in{' '}
                                {[hotel?.city, hotel?.state, hotel?.country]
                                    .filter(Boolean)
                                    .join(', ') || 'a beautiful setting'}
                                , {hotel?.name} brings together comfortable
                                rooms, warm service and a kitchen that
                                celebrates local flavour. Whether you are here
                                for business or a well-earned break, we make
                                every stay feel personal.
                            </p>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {[
                                {
                                    icon: HeartHandshake,
                                    title: 'Genuine hospitality',
                                    text: 'A team that remembers your name and anticipates your needs.',
                                },
                                {
                                    icon: Compass,
                                    title: 'Great location',
                                    text: 'Close to the places you came to see, with easy access to the city.',
                                },
                                {
                                    icon: Clock3,
                                    title: 'Flexible stays',
                                    text: `Check-in from ${hotel?.checkInTime ?? '14:00'} and check-out by ${hotel?.checkOutTime ?? '12:00'}.`,
                                },
                                {
                                    icon: Building2,
                                    title: `${hotel?.starRating ?? 4}-star comfort`,
                                    text: 'Thoughtful details in every room and public space.',
                                },
                            ].map((item) => (
                                <div
                                    key={item.title}
                                    className="rounded-lg border bg-card p-5"
                                >
                                    <item.icon className="h-5 w-5 text-primary" />
                                    <p className="mt-3 font-medium">
                                        {item.title}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {item.text}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <Button asChild>
                            <Link href={rooms(hotel!.slug)}>
                                Explore our rooms
                            </Link>
                        </Button>
                    </div>
                </div>

                {amenities.length ? (
                    <div className="mt-20">
                        <h2 className="text-center text-2xl font-semibold">
                            Our amenities
                        </h2>
                        <div className="mt-8 flex flex-wrap justify-center gap-3">
                            {amenities.map((amenity) => (
                                <span
                                    key={amenity.id}
                                    className="rounded-full border bg-card px-4 py-2 text-sm"
                                >
                                    {amenity.name}
                                </span>
                            ))}
                        </div>
                    </div>
                ) : null}

                {reviews.length ? (
                    <div className="mt-20">
                        <h2 className="text-center text-2xl font-semibold">
                            Guest reviews
                        </h2>
                        <div className="mt-8 grid gap-6 md:grid-cols-3">
                            {reviews.map((review) => (
                                <figure
                                    key={review.id}
                                    className="rounded-xl border bg-card p-6"
                                >
                                    <RatingStars rating={review.rating} />
                                    <blockquote className="mt-4 text-sm text-muted-foreground">
                                        “{review.comment}”
                                    </blockquote>
                                    <figcaption className="mt-4 text-sm font-medium">
                                        {review.author}
                                    </figcaption>
                                </figure>
                            ))}
                        </div>
                    </div>
                ) : null}
            </div>
        </PublicLayout>
    );
}
