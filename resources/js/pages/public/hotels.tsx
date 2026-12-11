import { Head, Link } from '@inertiajs/react';
import { Building2, MapPin, Star } from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';

type Hotel = {
    id: number;
    name: string;
    slug: string;
    city?: string | null;
    state?: string | null;
    description?: string | null;
    starRating?: number | null;
    logoUrl?: string | null;
    coverUrl?: string | null;
    url: string;
};

export default function Hotels({ hotels }: { hotels: Hotel[] }) {
    return (
        <>
            <Head title="Choose a hotel" />
            <div className="min-h-screen bg-background text-foreground">
                <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
                    <div className="max-w-2xl">
                        <p className="text-sm font-medium tracking-wide text-primary uppercase">
                            AldidsStay
                        </p>
                        <h1 className="mt-3 text-4xl font-semibold tracking-tight">
                            Choose a hotel
                        </h1>
                        <p className="mt-3 text-muted-foreground">
                            Select a hotel to view rooms, restaurant, and make a
                            booking.
                        </p>
                    </div>

                    <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {hotels.map((hotel) => (
                            <Link
                                key={hotel.id}
                                href={hotel.url}
                                className="group block"
                            >
                                <Card className="overflow-hidden transition hover:-translate-y-0.5 hover:shadow-md">
                                    <div className="aspect-[16/10] bg-muted">
                                        {hotel.coverUrl || hotel.logoUrl ? (
                                            <img
                                                src={
                                                    hotel.coverUrl ??
                                                    hotel.logoUrl ??
                                                    ''
                                                }
                                                alt={hotel.name}
                                                className="h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]"
                                            />
                                        ) : (
                                            <div className="flex h-full items-center justify-center text-muted-foreground">
                                                <Building2 className="h-10 w-10" />
                                            </div>
                                        )}
                                    </div>
                                    <CardContent className="p-5">
                                        <div className="flex items-start justify-between gap-3">
                                            <div>
                                                <h2 className="text-lg font-semibold">
                                                    {hotel.name}
                                                </h2>
                                                {(hotel.city ||
                                                    hotel.state) && (
                                                    <p className="mt-1 flex items-center gap-1 text-sm text-muted-foreground">
                                                        <MapPin className="h-4 w-4" />
                                                        {[
                                                            hotel.city,
                                                            hotel.state,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(', ')}
                                                    </p>
                                                )}
                                            </div>
                                            {hotel.starRating ? (
                                                <div className="flex items-center gap-1 text-amber-500">
                                                    {Array.from(
                                                        {
                                                            length: hotel.starRating,
                                                        },
                                                        (_, i) => (
                                                            <Star
                                                                key={i}
                                                                className="h-3.5 w-3.5 fill-current"
                                                            />
                                                        ),
                                                    )}
                                                </div>
                                            ) : null}
                                        </div>
                                        {hotel.description && (
                                            <p className="mt-3 line-clamp-2 text-sm text-muted-foreground">
                                                {hotel.description}
                                            </p>
                                        )}
                                        <p className="mt-4 text-sm font-medium text-primary">
                                            View hotel
                                        </p>
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                </div>
            </div>
        </>
    );
}
