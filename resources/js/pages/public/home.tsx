import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    BedDouble,
    Bell,
    Briefcase,
    CalendarDays,
    Car,
    ChefHat,
    Clock3,
    Coffee,
    Dumbbell,
    MapPin,
    Phone,
    Shirt,
    Sparkles,
    SquareParking,
    Star,
    Users,
    UtensilsCrossed,
    Waves,
    Wifi,
} from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { Media } from '@/components/public/media';
import { RatingStars } from '@/components/public/rating-stars';
import { formatMoney } from '@/components/public/room-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    contact,
    menu as menuRoute,
    restaurant as restaurantRoute,
    rooms,
} from '@/routes/public';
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
    restaurantImage: string | null;
};

const amenityIcons: {
    match: RegExp;
    icon: typeof Wifi;
}[] = [
    { match: /wi-?fi|internet/, icon: Wifi },
    { match: /pool|swim|waves/, icon: Waves },
    { match: /gym|fitness|dumbbell/, icon: Dumbbell },
    { match: /spa|wellness|sparkles/, icon: Sparkles },
    { match: /parking/, icon: SquareParking },
    { match: /park|car|valet|transfer/, icon: Car },
    { match: /coffee|caf[eé]|tea/, icon: Coffee },
    { match: /restaurant|dining|food|utensils/, icon: UtensilsCrossed },
    { match: /chef|kitchen/, icon: ChefHat },
    { match: /concierge|bell/, icon: Bell },
    { match: /business|briefcase/, icon: Briefcase },
    { match: /laundry|press|shirt/, icon: Shirt },
    { match: /front desk|clock|24/, icon: Clock3 },
];

function amenityIcon(amenity: HotelAmenity) {
    const haystack = `${amenity.icon ?? ''} ${amenity.name}`.toLowerCase();

    return (
        amenityIcons.find((entry) => entry.match.test(haystack))?.icon ??
        Sparkles
    );
}

function BookingBar({ hotelSlug }: { hotelSlug: string }) {
    const [form, setForm] = useState({
        check_in: '',
        check_out: '',
        capacity: '2',
    });

    const today = new Date().toISOString().slice(0, 10);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            rooms(hotelSlug).url,
            {
                check_in: form.check_in || undefined,
                check_out: form.check_out || undefined,
                capacity: form.capacity || undefined,
            },
            { preserveScroll: true },
        );
    };

    return (
        <form
            onSubmit={submit}
            className="grid gap-1 rounded-xl border border-black/5 bg-background/95 p-2 shadow-[0_24px_60px_-24px_rgb(20_16_8/0.45)] backdrop-blur sm:grid-cols-2 lg:grid-cols-[1fr_1fr_0.8fr_auto] dark:border-white/10"
        >
            <label className="group flex items-center gap-3 rounded-lg px-4 py-3 transition hover:bg-muted/60">
                <CalendarDays className="h-4 w-4 shrink-0 text-primary" />
                <span className="min-w-0 flex-1">
                    <span className="block text-[0.65rem] font-semibold tracking-[0.14em] text-muted-foreground uppercase">
                        Check in
                    </span>
                    <Input
                        type="date"
                        value={form.check_in}
                        min={today}
                        onChange={(event) =>
                            setForm({ ...form, check_in: event.target.value })
                        }
                        aria-label="Check in"
                        className="mt-0.5 h-auto border-0 bg-transparent p-0 text-sm font-medium shadow-none focus-visible:ring-0 dark:bg-transparent [&::-webkit-datetime-edit]:text-foreground"
                    />
                </span>
            </label>

            <label className="group flex items-center gap-3 rounded-lg px-4 py-3 transition hover:bg-muted/60">
                <CalendarDays className="h-4 w-4 shrink-0 text-primary" />
                <span className="min-w-0 flex-1">
                    <span className="block text-[0.65rem] font-semibold tracking-[0.14em] text-muted-foreground uppercase">
                        Check out
                    </span>
                    <Input
                        type="date"
                        value={form.check_out}
                        min={form.check_in || today}
                        onChange={(event) =>
                            setForm({ ...form, check_out: event.target.value })
                        }
                        aria-label="Check out"
                        className="mt-0.5 h-auto border-0 bg-transparent p-0 text-sm font-medium shadow-none focus-visible:ring-0 dark:bg-transparent [&::-webkit-datetime-edit]:text-foreground"
                    />
                </span>
            </label>

            <label className="group flex items-center gap-3 rounded-lg px-4 py-3 transition hover:bg-muted/60">
                <Users className="h-4 w-4 shrink-0 text-primary" />
                <span className="min-w-0 flex-1">
                    <span className="block text-[0.65rem] font-semibold tracking-[0.14em] text-muted-foreground uppercase">
                        Guests
                    </span>
                    <Input
                        type="number"
                        min="1"
                        max="20"
                        value={form.capacity}
                        onChange={(event) =>
                            setForm({ ...form, capacity: event.target.value })
                        }
                        aria-label="Guests"
                        className="mt-0.5 h-auto border-0 bg-transparent p-0 text-sm font-medium shadow-none focus-visible:ring-0 dark:bg-transparent"
                    />
                </span>
            </label>

            <div className="p-1 sm:col-span-2 lg:col-span-1">
                <Button
                    type="submit"
                    size="lg"
                    className="h-full min-h-12 w-full px-6"
                >
                    Check availability
                    <ArrowRight className="h-4 w-4" />
                </Button>
            </div>
        </form>
    );
}

function SectionLabel({ children }: { children: string }) {
    return (
        <p className="flex items-center gap-3 text-[0.7rem] font-semibold tracking-[0.22em] text-primary uppercase">
            <span aria-hidden className="h-px w-8 bg-primary/50" />
            {children}
        </p>
    );
}

function RestaurantSection({
    restaurantImage,
    items,
    hotelSlug,
    phone,
    currency,
}: {
    restaurantImage: string | null;
    items: MenuItemData[];
    hotelSlug: string;
    phone: string | null;
    currency: string;
}) {
    // Lead with a dish that has photography so the signature card and the
    // companion image never fall back to an empty state.
    const leadIndex = Math.max(
        0,
        items.findIndex((item) => Boolean(item.imageUrl)),
    );
    const lead = items[leadIndex];
    const rest = items.filter((_, index) => index !== leadIndex);

    return (
        <section
            id="restaurant"
            className="relative overflow-hidden bg-[#1c1914] text-[#f4efe6]"
        >
            <div
                aria-hidden
                className="pointer-events-none absolute -top-40 -right-40 h-96 w-96 rounded-full bg-primary/20 blur-3xl"
            />
            <div className="relative mx-auto grid max-w-7xl gap-12 px-4 py-24 sm:px-6 lg:grid-cols-2 lg:items-center lg:gap-16 lg:px-8">
                <div className="order-2 lg:order-1">
                    <p className="flex items-center gap-3 text-[0.7rem] font-semibold tracking-[0.22em] text-[#d8b85c] uppercase">
                        <span
                            aria-hidden
                            className="h-px w-8 bg-[#d8b85c]/50"
                        />
                        The restaurant
                    </p>
                    <h2 className="mt-4 font-display text-4xl leading-[1.05] font-medium tracking-tight sm:text-5xl">
                        A table worth
                        <br />
                        <span className="text-[#e2c778] italic">
                            staying in for.
                        </span>
                    </h2>
                    <p className="mt-6 max-w-lg text-[#c9c1b3]">
                        Seasonal plates, slow mornings and long dinners. Our
                        kitchen pairs local produce with a wine list chosen for
                        good company — open to guests and visitors alike.
                    </p>

                    <div className="mt-8 flex flex-wrap gap-x-8 gap-y-3 text-sm text-[#c9c1b3]">
                        <span className="inline-flex items-center gap-2">
                            <Clock3 className="h-4 w-4 text-[#d8b85c]" />
                            Breakfast 6:30 – 10:30
                        </span>
                        <span className="inline-flex items-center gap-2">
                            <UtensilsCrossed className="h-4 w-4 text-[#d8b85c]" />
                            Lunch &amp; dinner daily
                        </span>
                    </div>

                    {lead ? (
                        <div className="mt-10 border-t border-white/10 pt-8">
                            <p className="text-[0.65rem] font-semibold tracking-[0.2em] text-[#8f877a] uppercase">
                                Chef&apos;s signature
                            </p>
                            <div className="mt-4 flex items-start gap-4">
                                <Media
                                    src={lead.imageUrl}
                                    alt={lead.name}
                                    className="h-20 w-20 shrink-0 rounded-full"
                                />
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <h3 className="text-lg font-medium">
                                            {lead.name}
                                        </h3>
                                        <span className="font-display text-lg text-[#e2c778]">
                                            {formatMoney(lead.price, currency)}
                                        </span>
                                    </div>
                                    {lead.description ? (
                                        <p className="mt-1 line-clamp-2 text-sm text-[#a9a192]">
                                            {lead.description}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            {rest.length ? (
                                <ul className="mt-6 divide-y divide-white/10 border-t border-white/10">
                                    {rest.slice(0, 3).map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex items-baseline justify-between gap-4 py-3"
                                        >
                                            <span className="text-sm text-[#e8e2d6]">
                                                {item.name}
                                            </span>
                                            <span className="shrink-0 text-sm text-[#c9a43a]">
                                                {formatMoney(
                                                    item.price,
                                                    currency,
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </div>
                    ) : null}

                    <div className="mt-8 flex flex-wrap gap-3">
                        <Button
                            size="lg"
                            className="border-[#b8942f] bg-[linear-gradient(180deg,#e2c778_0%,#c9a43a_100%)] text-[#1c1914] hover:bg-[linear-gradient(180deg,#c9a43a_0%,#a8872a_100%)]"
                            asChild
                        >
                            <Link href={menuRoute(hotelSlug)}>
                                View the menu
                                <ArrowRight className="h-4 w-4" />
                            </Link>
                        </Button>
                        <Button
                            size="lg"
                            variant="outline"
                            className="border-white/25 bg-transparent text-[#f4efe6] hover:border-white/40 hover:bg-white/5 hover:text-[#f4efe6]"
                            asChild
                        >
                            <Link href={restaurantRoute(hotelSlug)}>
                                About the restaurant
                            </Link>
                        </Button>
                    </div>

                    {phone ? (
                        <p className="mt-6 flex items-center gap-2 text-xs text-[#8f877a]">
                            <Phone className="h-3.5 w-3.5" />
                            Reserve a table —{' '}
                            <a
                                href={`tel:${phone.replace(/\s/g, '')}`}
                                className="text-[#e2c778] hover:underline"
                            >
                                {phone}
                            </a>
                        </p>
                    ) : null}
                </div>

                <div className="order-1 grid grid-cols-4 grid-rows-4 gap-3 lg:order-2">
                    <Media
                        src={restaurantImage}
                        alt="Restaurant interior"
                        className="col-span-4 row-span-3 min-h-[24rem] rounded-3xl"
                    >
                        <div
                            aria-hidden
                            className="absolute inset-0 bg-gradient-to-t from-black/35 via-transparent to-transparent"
                        />
                        <div className="absolute right-4 bottom-4 left-4 flex items-center justify-between rounded-xl border border-white/15 bg-black/35 px-4 py-3 backdrop-blur">
                            <span className="text-sm font-medium">
                                Open daily
                            </span>
                            <span className="text-xs text-[#e2c778]">
                                Dine in · In room · Terrace
                            </span>
                        </div>
                    </Media>

                    <Media
                        src={lead?.imageUrl}
                        alt={lead?.name ?? 'Signature dish'}
                        className="col-span-2 row-span-1 min-h-28 rounded-2xl"
                    />

                    <div className="col-span-2 row-span-1 flex items-center justify-between gap-4 rounded-2xl border border-white/10 bg-white/[0.04] p-4">
                        <div>
                            <ChefHat className="h-5 w-5 text-[#d8b85c]" />
                            <p className="mt-2 font-display text-lg leading-tight">
                                Cooked slow, served warm.
                            </p>
                        </div>
                        <Sparkles className="h-6 w-6 shrink-0 text-[#d8b85c]/60" />
                    </div>
                </div>
            </div>
        </section>
    );
}

function RoomPreview({
    roomType,
    slug,
}: {
    roomType: RoomTypeData;
    slug: string;
}) {
    const { hotel } = usePage().props;

    return (
        <Link
            href={`/h/${slug}/rooms/${roomType.slug}`}
            className="group block"
        >
            <Media
                src={roomType.images[0]?.url}
                alt={roomType.name}
                className="aspect-[4/5] rounded-t-[999px] rounded-b-2xl"
                imgClassName="transition duration-700 group-hover:scale-105"
            >
                <span className="absolute top-6 left-1/2 -translate-x-1/2 rounded-full bg-background/90 px-3 py-1 text-[0.65rem] font-semibold tracking-[0.14em] text-foreground uppercase backdrop-blur">
                    {formatMoney(roomType.basePrice, hotel?.currency ?? 'NGN')}
                    /night
                </span>
            </Media>
            <div className="flex items-start justify-between gap-4 pt-5">
                <div>
                    <h3 className="font-display text-2xl font-medium">
                        {roomType.name}
                    </h3>
                    <p className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                        <span className="inline-flex items-center gap-1">
                            <Users className="h-3.5 w-3.5" /> Up to{' '}
                            {roomType.capacity}
                        </span>
                        {roomType.bedType ? (
                            <span className="inline-flex items-center gap-1">
                                <BedDouble className="h-3.5 w-3.5" />{' '}
                                {roomType.bedType}
                            </span>
                        ) : null}
                    </p>
                </div>
                <span className="mt-1 flex h-9 w-9 shrink-0 items-center justify-center rounded-full border transition group-hover:border-primary group-hover:bg-primary group-hover:text-primary-foreground">
                    <ArrowUpRight className="h-4 w-4" />
                </span>
            </div>
        </Link>
    );
}

export default function Home({
    featuredRooms,
    featuredItems,
    amenities,
    reviews,
    gallery,
    restaurantImage,
}: Props) {
    const { hotel } = usePage().props;
    const slug = hotel?.slug ?? '';
    const heroImage = hotel?.coverUrl ?? gallery[0]?.url ?? null;

    const location = useMemo(
        () =>
            [hotel?.city, hotel?.state, hotel?.country]
                .filter(Boolean)
                .join(', '),
        [hotel?.city, hotel?.state, hotel?.country],
    );

    return (
        <PublicLayout>
            {/* Hero */}
            <section className="relative isolate flex min-h-svh flex-col justify-end overflow-hidden">
                {heroImage ? (
                    <Media
                        src={heroImage}
                        alt={`${hotel?.name ?? 'Hotel'} exterior`}
                        priority
                        className="absolute inset-0 -z-10"
                    />
                ) : (
                    <div
                        aria-hidden
                        className="absolute inset-0 -z-10 bg-[radial-gradient(120%_120%_at_20%_0%,#f0e6cf_0%,#e4dccb_38%,#d7cbb3_100%)] dark:bg-[radial-gradient(120%_120%_at_20%_0%,#2a2418_0%,#1c1914_45%,#13110e_100%)]"
                    >
                        <div className="absolute inset-0 [background-image:linear-gradient(rgb(0_0_0/0.5)_1px,transparent_1px),linear-gradient(90deg,rgb(0_0_0/0.5)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_center,black,transparent_75%)] [background-size:56px_56px] opacity-[0.18]" />
                    </div>
                )}
                <div
                    aria-hidden
                    className="absolute inset-0 -z-10 bg-gradient-to-t from-black/85 via-black/50 to-black/30"
                />

                <div className="mx-auto w-full max-w-7xl px-4 pt-28 pb-12 sm:px-6 lg:px-8">
                    <div className="max-w-3xl [text-shadow:0_2px_24px_rgb(0_0_0/0.45)]">
                        <p className="flex items-center gap-3 text-[0.7rem] font-semibold tracking-[0.26em] text-[#e2c778] uppercase">
                            {hotel?.starRating ? (
                                <span className="flex items-center gap-0.5">
                                    {Array.from(
                                        { length: hotel.starRating },
                                        (_, index) => (
                                            <Star
                                                key={index}
                                                className="h-3 w-3 fill-current"
                                            />
                                        ),
                                    )}
                                </span>
                            ) : (
                                <span
                                    aria-hidden
                                    className="h-px w-8 bg-[#e2c778]/60"
                                />
                            )}
                            Hotel &amp; Restaurant
                        </p>

                        <h1 className="mt-4 font-display text-5xl leading-[0.98] font-medium tracking-tight text-white sm:text-6xl lg:text-7xl">
                            {hotel?.seoTitle ?? hotel?.name ?? 'Welcome'}
                        </h1>

                        <p className="mt-5 max-w-xl text-lg text-white/85">
                            {hotel?.seoDescription ??
                                hotel?.description ??
                                'A comfortable stay, great food and warm hospitality under one roof.'}
                        </p>

                        {location ? (
                            <p className="mt-4 flex items-center gap-2 text-sm text-white/70">
                                <MapPin className="h-4 w-4" />
                                {location}
                            </p>
                        ) : null}

                        <div className="mt-8 flex flex-wrap gap-4">
                            <Button size="lg" asChild>
                                <Link href={rooms(slug)}>
                                    Book a stay
                                    <ArrowRight className="h-4 w-4" />
                                </Link>
                            </Button>
                            <Button
                                size="lg"
                                variant="outline"
                                className="border-white/30 bg-white/5 text-white backdrop-blur hover:border-white/50 hover:bg-white/10 hover:text-white"
                                asChild
                            >
                                <Link href={restaurantRoute(slug)}>
                                    <UtensilsCrossed className="h-4 w-4" />
                                    Discover the restaurant
                                </Link>
                            </Button>
                        </div>
                    </div>

                    <div className="mt-12 lg:mt-16">
                        <BookingBar hotelSlug={slug} />
                    </div>

                    <div className="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-white/65">
                        <span className="inline-flex items-center gap-1.5">
                            <Clock3 className="h-3.5 w-3.5" />
                            Check-in {hotel?.checkInTime ?? '14:00'} · check-out{' '}
                            {hotel?.checkOutTime ?? '12:00'}
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                            <Sparkles className="h-3.5 w-3.5" />
                            Free cancellation on flexible rates
                        </span>
                    </div>
                </div>
            </section>

            {/* Story */}
            <section className="mx-auto max-w-7xl px-4 py-24 sm:px-6 lg:px-8">
                <div className="grid gap-14 lg:grid-cols-[1.05fr_1fr] lg:items-center lg:gap-20">
                    {gallery.length ? (
                        <div className="grid grid-cols-12 grid-rows-12 gap-3">
                            <Media
                                src={gallery[0].url}
                                alt={gallery[0].caption ?? `${hotel?.name}`}
                                className="col-span-8 row-span-8 min-h-[22rem] rounded-t-[999px] rounded-b-2xl"
                            />
                            {gallery[1] ? (
                                <Media
                                    src={gallery[1].url}
                                    alt={gallery[1].caption ?? 'Gallery'}
                                    className="col-span-4 row-span-5 rounded-2xl"
                                />
                            ) : null}
                            {gallery[2] ? (
                                <Media
                                    src={gallery[2].url}
                                    alt={gallery[2].caption ?? 'Gallery'}
                                    className="col-span-4 row-span-7 rounded-2xl"
                                />
                            ) : null}
                            <div className="col-span-8 row-span-4 flex items-center justify-between rounded-2xl border bg-secondary/60 px-6">
                                <p className="font-display text-xl leading-snug">
                                    {hotel?.starRating ?? 4}-star comfort,
                                    <br />
                                    made personal.
                                </p>
                                <Star className="h-8 w-8 fill-primary text-primary" />
                            </div>
                        </div>
                    ) : null}

                    <div>
                        <SectionLabel>Welcome</SectionLabel>
                        <h2 className="mt-4 font-display text-4xl leading-[1.05] font-medium tracking-tight sm:text-5xl">
                            A slower kind of
                            <br />
                            <span className="text-primary italic">
                                city escape.
                            </span>
                        </h2>
                        <p className="mt-6 text-muted-foreground">
                            {hotel?.description ??
                                `${hotel?.name ?? 'Our hotel'} pairs quietly luxurious rooms with a kitchen that takes its time. Stay for a night, a weekend or a season — and let us look after the details.`}
                        </p>

                        <div className="mt-10 grid gap-6 sm:grid-cols-3">
                            {[
                                {
                                    value: String(featuredRooms.length || 3),
                                    label: 'Room types',
                                    icon: BedDouble,
                                },
                                {
                                    value: `${hotel?.starRating ?? 4}.0`,
                                    label: 'Guest rating',
                                    icon: Star,
                                },
                                {
                                    value: '24/7',
                                    label: 'Front desk',
                                    icon: Clock3,
                                },
                            ].map((stat) => (
                                <div
                                    key={stat.label}
                                    className="border-l-2 border-primary/30 pl-4"
                                >
                                    <stat.icon className="mb-2 h-4 w-4 text-primary" />
                                    <p className="font-display text-3xl font-medium">
                                        {stat.value}
                                    </p>
                                    <p className="text-xs tracking-wide text-muted-foreground uppercase">
                                        {stat.label}
                                    </p>
                                </div>
                            ))}
                        </div>

                        <Button variant="outline" className="mt-10" asChild>
                            <Link href={`/h/${slug}/about`}>
                                Our story
                                <ArrowRight className="h-4 w-4" />
                            </Link>
                        </Button>
                    </div>
                </div>
            </section>

            {/* Restaurant */}
            <RestaurantSection
                restaurantImage={restaurantImage}
                items={featuredItems}
                hotelSlug={slug}
                phone={hotel?.phone ?? null}
                currency={hotel?.currency ?? 'NGN'}
            />

            {/* Rooms */}
            <section className="mx-auto max-w-7xl px-4 py-24 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-6">
                    <div>
                        <SectionLabel>Stay with us</SectionLabel>
                        <h2 className="mt-4 font-display text-4xl leading-[1.05] font-medium tracking-tight sm:text-5xl">
                            Rooms worth waking up in.
                        </h2>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={rooms(slug)}>
                            All rooms &amp; suites
                            <ArrowRight className="h-4 w-4" />
                        </Link>
                    </Button>
                </div>

                <div className="mt-14">
                    {featuredRooms.length ? (
                        <div className="grid gap-x-8 gap-y-14 sm:grid-cols-2 lg:grid-cols-3">
                            {featuredRooms.slice(0, 3).map((roomType) => (
                                <RoomPreview
                                    key={roomType.id}
                                    roomType={roomType}
                                    slug={slug}
                                />
                            ))}
                        </div>
                    ) : (
                        <EmptyState
                            title="Rooms coming soon"
                            description="Our team is preparing the rooms. Please check back shortly."
                        />
                    )}
                </div>
            </section>

            {/* Amenities */}
            {amenities.length ? (
                <section className="border-y bg-muted/40">
                    <div className="mx-auto max-w-7xl px-4 py-24 sm:px-6 lg:px-8">
                        <div className="grid gap-12 lg:grid-cols-[0.8fr_1.2fr] lg:gap-20">
                            <div>
                                <SectionLabel>The details</SectionLabel>
                                <h2 className="mt-4 font-display text-4xl leading-[1.05] font-medium tracking-tight sm:text-5xl">
                                    Everything,
                                    <br />
                                    thought through.
                                </h2>
                                <p className="mt-5 max-w-sm text-muted-foreground">
                                    The essentials handled quietly, so your stay
                                    can be about everything else.
                                </p>
                            </div>

                            <div className="grid grid-cols-2 gap-px overflow-hidden rounded-2xl border bg-border sm:grid-cols-3">
                                {amenities.map((amenity) => {
                                    const Icon = amenityIcon(amenity);

                                    return (
                                        <div
                                            key={amenity.id}
                                            className="flex flex-col gap-3 bg-background p-6 transition hover:bg-secondary/50"
                                        >
                                            <Icon className="h-5 w-5 text-primary" />
                                            <span className="text-sm font-medium">
                                                {amenity.name}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                </section>
            ) : null}

            {/* Reviews */}
            {reviews.length ? (
                <section className="mx-auto max-w-7xl px-4 py-24 sm:px-6 lg:px-8">
                    <div className="text-center">
                        <p className="text-[0.7rem] font-semibold tracking-[0.22em] text-primary uppercase">
                            Guest stories
                        </p>
                        <h2 className="mt-3 font-display text-4xl leading-[1.05] font-medium tracking-tight sm:text-5xl">
                            Kind words from our guests.
                        </h2>
                    </div>

                    <div className="mt-14 grid gap-6 md:grid-cols-3">
                        {reviews.slice(0, 3).map((review) => (
                            <figure
                                key={review.id}
                                className="flex flex-col rounded-2xl border bg-card p-8 shadow-sm"
                            >
                                <RatingStars rating={review.rating} />
                                <blockquote className="mt-5 flex-1 font-display text-lg leading-relaxed text-foreground/90">
                                    “{review.comment}”
                                </blockquote>
                                <figcaption className="mt-6 border-t pt-4 text-sm">
                                    <span className="font-semibold">
                                        {review.author}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {review.subject &&
                                        review.subject !== hotel?.name
                                            ? review.subject
                                            : 'Verified guest'}
                                    </span>
                                </figcaption>
                            </figure>
                        ))}
                    </div>
                </section>
            ) : null}

            {/* Closing CTA */}
            <section className="mx-auto max-w-7xl px-4 pb-24 sm:px-6 lg:px-8">
                <div className="relative isolate overflow-hidden rounded-3xl">
                    {(restaurantImage ?? heroImage) ? (
                        <Media
                            src={restaurantImage ?? heroImage}
                            alt={hotel?.name ?? 'Hotel'}
                            className="absolute inset-0 -z-10"
                        />
                    ) : null}
                    <div
                        aria-hidden
                        className="absolute inset-0 bg-gradient-to-r from-black/80 via-black/60 to-black/30"
                    />
                    <div className="relative px-8 py-16 sm:px-14 sm:py-20 lg:px-20">
                        <h2 className="max-w-xl font-display text-4xl leading-[1.05] font-medium text-white sm:text-5xl">
                            Your table — and your room — are waiting.
                        </h2>
                        <p className="mt-4 max-w-md text-white/75">
                            Book a stay in minutes, or simply come for dinner.
                            We&apos;ll take care of the rest.
                        </p>
                        <div className="mt-8 flex flex-wrap gap-3">
                            <Button size="lg" asChild>
                                <Link href={rooms(slug)}>
                                    Book your stay
                                    <ArrowRight className="h-4 w-4" />
                                </Link>
                            </Button>
                            <Button
                                size="lg"
                                variant="outline"
                                className="border-white/30 bg-white/5 text-white backdrop-blur hover:border-white/50 hover:bg-white/10 hover:text-white"
                                asChild
                            >
                                <Link href={contact(slug)}>
                                    Reserve a table
                                </Link>
                            </Button>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
