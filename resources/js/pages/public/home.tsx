import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BedDouble,
    CalendarDays,
    MapPin,
    Sparkles,
    Star,
    Users,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { MenuItemCard } from '@/components/public/menu-item-card';
import { RatingStars } from '@/components/public/rating-stars';
import { RoomCard } from '@/components/public/room-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { rooms } from '@/routes/public';
import type {
    HotelAmenity,
    HotelImage,
    MenuItemData,
    ReviewData,
    RoomTypeData,
} from '@/types';

type Props = {
    featuredRooms: RoomTypeData[];
    featuredItems: MenuItemData[];
    amenities: HotelAmenity[];
    reviews: ReviewData[];
    gallery: HotelImage[];
};

function SearchWidget() {
    const hotel = usePage().props.hotel!;
    const [dates, setDates] = useState({
        check_in: '',
        check_out: '',
        capacity: '2',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            rooms(hotel.slug).url,
            {
                check_in: dates.check_in || undefined,
                check_out: dates.check_out || undefined,
                capacity: dates.capacity || undefined,
            },
            { preserveScroll: true },
        );
    };

    return (
        <form
            onSubmit={submit}
            className="relative z-10 mx-auto -mt-16 grid max-w-5xl gap-3 rounded-xl border bg-card p-4 shadow-xl sm:grid-cols-2 lg:grid-cols-4"
        >
            <label className="space-y-1">
                <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                    <CalendarDays className="h-3.5 w-3.5" /> Check in
                </span>
                <Input
                    type="date"
                    value={dates.check_in}
                    min={new Date().toISOString().slice(0, 10)}
                    onChange={(event) =>
                        setDates({ ...dates, check_in: event.target.value })
                    }
                />
            </label>
            <label className="space-y-1">
                <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                    <CalendarDays className="h-3.5 w-3.5" /> Check out
                </span>
                <Input
                    type="date"
                    value={dates.check_out}
                    min={
                        dates.check_in || new Date().toISOString().slice(0, 10)
                    }
                    onChange={(event) =>
                        setDates({ ...dates, check_out: event.target.value })
                    }
                />
            </label>
            <label className="space-y-1">
                <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                    <Users className="h-3.5 w-3.5" /> Guests
                </span>
                <Input
                    type="number"
                    min="1"
                    max="20"
                    value={dates.capacity}
                    onChange={(event) =>
                        setDates({ ...dates, capacity: event.target.value })
                    }
                />
            </label>
            <div className="flex items-end">
                <Button type="submit" size="lg" className="w-full">
                    Check availability <ArrowRight className="h-4 w-4" />
                </Button>
            </div>
        </form>
    );
}

export default function Home({
    featuredRooms,
    featuredItems,
    amenities,
    reviews,
    gallery,
}: Props) {
    const { hotel } = usePage().props;

    return (
        <PublicLayout>
            <Head title="Home" />

            {/* Hero */}
            <section className="relative">
                <div className="relative h-[420px] overflow-hidden bg-gradient-to-br from-primary/20 via-background to-muted sm:h-[520px]">
                    {hotel?.coverUrl ? (
                        <img
                            src={hotel.coverUrl}
                            alt={`${hotel.name} exterior`}
                            className="absolute inset-0 h-full w-full object-cover"
                        />
                    ) : null}
                    <div className="absolute inset-0 bg-gradient-to-t from-black/70 via-black/30 to-black/20" />
                    <div className="relative mx-auto flex h-full max-w-7xl flex-col justify-end px-4 pb-24 sm:px-6 lg:px-8">
                        {hotel?.starRating ? (
                            <div className="mb-3 flex items-center gap-1 text-amber-300">
                                {Array.from(
                                    { length: hotel.starRating },
                                    (_, index) => (
                                        <Star
                                            key={index}
                                            className="h-4 w-4 fill-current"
                                        />
                                    ),
                                )}
                            </div>
                        ) : null}
                        <h1 className="max-w-3xl text-4xl font-bold tracking-tight text-white sm:text-5xl lg:text-6xl">
                            {hotel?.seoTitle ?? 'Welcome'}
                        </h1>
                        <p className="mt-4 max-w-2xl text-lg text-white/85">
                            {hotel?.seoDescription ??
                                'A comfortable stay, great food and warm hospitality.'}
                        </p>
                        {hotel?.city || hotel?.country ? (
                            <p className="mt-3 flex items-center gap-1.5 text-sm text-white/75">
                                <MapPin className="h-4 w-4" />
                                {[hotel.city, hotel.country]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                        ) : null}
                    </div>
                </div>
                <SearchWidget />
            </section>

            {/* Featured rooms */}
            <section className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                <div className="mb-10 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="text-sm font-semibold tracking-widest text-primary uppercase">
                            Stay with us
                        </p>
                        <h2 className="mt-2 text-3xl font-bold tracking-tight">
                            Rooms &amp; suites
                        </h2>
                        <p className="mt-2 max-w-xl text-muted-foreground">
                            Thoughtfully appointed rooms designed for a restful
                            stay.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={rooms(hotel!.slug)}>
                            View all rooms <ArrowRight className="h-4 w-4" />
                        </Link>
                    </Button>
                </div>
                {featuredRooms.length ? (
                    <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {featuredRooms.map((roomType) => (
                            <RoomCard key={roomType.id} roomType={roomType} />
                        ))}
                    </div>
                ) : (
                    <EmptyState
                        title="No rooms published yet"
                        description="Our team is preparing the rooms. Please check back soon."
                    />
                )}
            </section>

            {/* Restaurant teaser + gallery */}
            <section className="border-y bg-muted/30">
                <div className="mx-auto grid max-w-7xl gap-10 px-4 py-20 sm:px-6 lg:grid-cols-2 lg:px-8">
                    <div>
                        <p className="text-sm font-semibold tracking-widest text-primary uppercase">
                            Dining
                        </p>
                        <h2 className="mt-2 text-3xl font-bold tracking-tight">
                            A taste of the good life
                        </h2>
                        <p className="mt-4 max-w-lg text-muted-foreground">
                            From hearty breakfasts to memorable dinners, our
                            kitchen brings local flavours to your table. Open to
                            guests and visitors alike.
                        </p>
                        {featuredItems.length ? (
                            <div className="mt-6 grid gap-3 sm:grid-cols-2">
                                {featuredItems.slice(0, 4).map((item) => (
                                    <MenuItemCard key={item.id} item={item} />
                                ))}
                            </div>
                        ) : null}
                        <Button className="mt-8" asChild>
                            <Link href={`/h/${hotel!.slug}/menu`}>
                                Explore the menu{' '}
                                <ArrowRight className="h-4 w-4" />
                            </Link>
                        </Button>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        {gallery.length ? (
                            gallery.slice(0, 4).map((image) => (
                                <div
                                    key={image.id}
                                    className="aspect-square overflow-hidden rounded-lg bg-muted"
                                >
                                    <img
                                        src={image.url}
                                        alt={
                                            image.caption ??
                                            `${hotel?.name} gallery`
                                        }
                                        loading="lazy"
                                        className="h-full w-full object-cover"
                                    />
                                </div>
                            ))
                        ) : (
                            <div className="col-span-2 flex aspect-video items-center justify-center rounded-lg border border-dashed text-muted-foreground">
                                <BedDouble className="mr-2 h-5 w-5" /> Gallery
                                coming soon
                            </div>
                        )}
                    </div>
                </div>
            </section>

            {/* Amenities */}
            {amenities.length ? (
                <section className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                    <div className="mb-10 text-center">
                        <p className="text-sm font-semibold tracking-widest text-primary uppercase">
                            What we offer
                        </p>
                        <h2 className="mt-2 text-3xl font-bold tracking-tight">
                            Amenities &amp; services
                        </h2>
                    </div>
                    <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                        {amenities.map((amenity) => (
                            <div
                                key={amenity.id}
                                className="flex flex-col items-center gap-2 rounded-lg border bg-card p-5 text-center"
                            >
                                <Sparkles className="h-6 w-6 text-primary" />
                                <span className="text-sm font-medium">
                                    {amenity.name}
                                </span>
                            </div>
                        ))}
                    </div>
                </section>
            ) : null}

            {/* Testimonials */}
            {reviews.length ? (
                <section className="border-t bg-muted/30">
                    <div className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                        <div className="mb-10 text-center">
                            <p className="text-sm font-semibold tracking-widest text-primary uppercase">
                                Guest stories
                            </p>
                            <h2 className="mt-2 text-3xl font-bold tracking-tight">
                                What our guests say
                            </h2>
                        </div>
                        <div className="grid gap-6 md:grid-cols-3">
                            {reviews.slice(0, 3).map((review) => (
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
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {review.subject}
                                        </span>
                                    </figcaption>
                                </figure>
                            ))}
                        </div>
                    </div>
                </section>
            ) : null}

            {/* CTA */}
            <section className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                <div className="rounded-2xl bg-primary px-8 py-12 text-center text-primary-foreground">
                    <h2 className="text-3xl font-bold">Ready to check in?</h2>
                    <p className="mx-auto mt-3 max-w-xl text-primary-foreground/80">
                        Book your stay in minutes and enjoy everything{' '}
                        {hotel?.name} has to offer.
                    </p>
                    <Button
                        variant="secondary"
                        size="lg"
                        className="mt-8"
                        asChild
                    >
                        <Link href={rooms(hotel!.slug)}>Browse rooms</Link>
                    </Button>
                </div>
            </section>
        </PublicLayout>
    );
}
