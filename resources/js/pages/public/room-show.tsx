import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, BedDouble, Check, Ruler, Users } from 'lucide-react';
import { useState } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { RatingStars } from '@/components/public/rating-stars';
import { formatMoney } from '@/components/public/room-card';
import { Button } from '@/components/ui/button';
import { rooms as roomsRoute } from '@/routes/public';
import { create as bookingCreateRoute } from '@/routes/public/booking';
import type { ReviewData, RoomDetail } from '@/types';

type Props = {
    roomType: RoomDetail;
    reviews: ReviewData[];
};

export default function RoomShow({ roomType, reviews }: Props) {
    const hotel = usePage().props.hotel!;
    const [active, setActive] = useState(0);
    const images = roomType.images.length
        ? roomType.images
        : [{ id: 0, url: '' }];

    return (
        <PublicLayout
            title={roomType.name}
            description={roomType.description ?? undefined}
        >
            <Head title={roomType.name} />

            <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <Link
                    href={roomsRoute(hotel.slug)}
                    className="mb-6 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="h-4 w-4" /> All rooms
                </Link>

                <div className="grid gap-10 lg:grid-cols-[1fr_380px]">
                    <div>
                        <div className="overflow-hidden rounded-xl bg-muted">
                            {images[active]?.url ? (
                                <img
                                    src={images[active].url}
                                    alt={roomType.name}
                                    className="aspect-[16/10] w-full object-cover"
                                />
                            ) : (
                                <div className="flex aspect-[16/10] items-center justify-center">
                                    <BedDouble className="h-16 w-16 text-muted-foreground/30" />
                                </div>
                            )}
                        </div>
                        {images.length > 1 ? (
                            <div className="mt-3 flex gap-2 overflow-x-auto">
                                {images.map((image, index) => (
                                    <button
                                        key={image.id}
                                        type="button"
                                        onClick={() => setActive(index)}
                                        className={`h-20 w-28 shrink-0 overflow-hidden rounded-md border-2 ${
                                            active === index
                                                ? 'border-primary'
                                                : 'border-transparent opacity-70'
                                        }`}
                                        aria-label={`View image ${index + 1}`}
                                    >
                                        {image.url ? (
                                            <img
                                                src={image.url}
                                                alt=""
                                                className="h-full w-full object-cover"
                                            />
                                        ) : null}
                                    </button>
                                ))}
                            </div>
                        ) : null}

                        <div className="mt-10">
                            <h1 className="text-3xl font-bold tracking-tight">
                                {roomType.name}
                            </h1>
                            <div className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5">
                                    <Users className="h-4 w-4" /> Up to{' '}
                                    {roomType.capacity} guests
                                </span>
                                {roomType.bedType ? (
                                    <span className="inline-flex items-center gap-1.5">
                                        <BedDouble className="h-4 w-4" />{' '}
                                        {roomType.bedType}
                                    </span>
                                ) : null}
                                {roomType.size ? (
                                    <span className="inline-flex items-center gap-1.5">
                                        <Ruler className="h-4 w-4" />{' '}
                                        {roomType.size} m²
                                    </span>
                                ) : null}
                            </div>
                            {roomType.description ? (
                                <p className="mt-6 leading-relaxed text-muted-foreground">
                                    {roomType.description}
                                </p>
                            ) : null}
                        </div>

                        <div className="mt-10">
                            <h2 className="text-xl font-semibold">
                                Room amenities
                            </h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                {roomType.amenities.length ? (
                                    roomType.amenities.map((amenity) => (
                                        <div
                                            key={amenity.id}
                                            className="flex items-center gap-2 text-sm"
                                        >
                                            <Check className="h-4 w-4 text-primary" />
                                            {amenity.name}
                                        </div>
                                    ))
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        Contact us for details about this room.
                                    </p>
                                )}
                            </div>
                        </div>

                        {reviews.length ? (
                            <div className="mt-10">
                                <h2 className="text-xl font-semibold">
                                    Guest reviews
                                </h2>
                                <div className="mt-4 space-y-4">
                                    {reviews.slice(0, 3).map((review) => (
                                        <figure
                                            key={review.id}
                                            className="rounded-lg border bg-card p-5"
                                        >
                                            <div className="flex items-center justify-between gap-3">
                                                <span className="text-sm font-medium">
                                                    {review.author}
                                                </span>
                                                <RatingStars
                                                    rating={review.rating}
                                                    size={14}
                                                />
                                            </div>
                                            <blockquote className="mt-3 text-sm text-muted-foreground">
                                                “{review.comment}”
                                            </blockquote>
                                        </figure>
                                    ))}
                                </div>
                            </div>
                        ) : null}
                    </div>

                    <aside className="h-fit rounded-xl border bg-card p-6 shadow-sm lg:sticky lg:top-24">
                        <p className="text-sm text-muted-foreground">From</p>
                        <p className="mt-1 text-3xl font-bold text-primary">
                            {formatMoney(roomType.basePrice, hotel.currency)}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            per night
                        </p>
                        <div className="mt-6 space-y-3 border-t pt-6 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    Check-in
                                </span>
                                <span className="font-medium">
                                    {hotel.checkInTime}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    Check-out
                                </span>
                                <span className="font-medium">
                                    {hotel.checkOutTime}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    Available rooms
                                </span>
                                <span className="font-medium">
                                    {roomType.availableRooms}
                                </span>
                            </div>
                        </div>
                        <Button
                            className="mt-6 w-full"
                            size="lg"
                            disabled={roomType.availableRooms === 0}
                            asChild={roomType.availableRooms > 0}
                        >
                            {roomType.availableRooms > 0 ? (
                                <Link
                                    href={
                                        bookingCreateRoute(hotel.slug, {
                                            query: { room: roomType.slug },
                                        }).url
                                    }
                                >
                                    Book this room
                                </Link>
                            ) : (
                                <span>Fully booked</span>
                            )}
                        </Button>
                        <p className="mt-3 text-center text-xs text-muted-foreground">
                            You will confirm dates and guest details on the next
                            step.
                        </p>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
