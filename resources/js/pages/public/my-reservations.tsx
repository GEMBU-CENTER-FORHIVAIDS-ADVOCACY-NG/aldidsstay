import { Head, Link, router, usePage } from '@inertiajs/react';
import { EmptyState } from '@/components/public/empty-state';
import { PageHeader } from '@/components/public/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import PaginationControls from '@/components/pagination-controls';
import PublicLayout from '@/layouts/public/layout';

type Props = {
    reservations: {
        data: Array<{
            id: number;
            table: string | null;
            date: string | null;
            time: string | null;
            partySize: number;
            status: string;
            statusLabel: string;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
        from: number | null;
        to: number | null;
        total: number;
    };
    hotelSlug: string;
};

export default function MyReservations({ reservations, hotelSlug }: Props) {
    const hotel = usePage().props.hotel!;

    return (
        <PublicLayout title="My reservations">
            <Head title="My reservations" />
            <div className="mx-auto max-w-4xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow={hotel.name}
                    title="My reservations"
                    description="Your table reservations at this hotel."
                />

                {reservations.data.length === 0 ? (
                    <div className="mt-12">
                        <EmptyState
                            title="No reservations yet"
                            description="Reserve a table and it will appear here."
                        />
                        <div className="mt-6 text-center">
                            <Button asChild>
                                <Link href={`/h/${hotelSlug}/reserve`}>
                                    Reserve a table
                                </Link>
                            </Button>
                        </div>
                    </div>
                ) : (
                    <div className="mt-10 space-y-3">
                        {reservations.data.map((reservation) => (
                            <div
                                key={reservation.id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                            >
                                <div>
                                    <p className="font-semibold">
                                        {reservation.table ??
                                            'Restaurant table'}{' '}
                                        · {reservation.date} at{' '}
                                        {reservation.time}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Party of {reservation.partySize}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Badge variant="secondary">
                                        {reservation.statusLabel}
                                    </Badge>
                                    {['pending', 'confirmed'].includes(
                                        reservation.status,
                                    ) ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    `/h/${hotelSlug}/my-reservations/${reservation.id}/cancel`,
                                                )
                                            }
                                        >
                                            Cancel
                                        </Button>
                                    ) : null}
                                </div>
                            </div>
                        ))}

                        <PaginationControls
                            links={reservations.links}
                            from={reservations.from}
                            to={reservations.to}
                            total={reservations.total}
                            label="reservations"
                        />
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
