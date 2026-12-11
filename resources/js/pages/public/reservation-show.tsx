import { Head, Link, router } from '@inertiajs/react';
import { PageHeader } from '@/components/public/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public/layout';

type Props = {
    reservation: {
        id: number;
        table: string | null;
        date: string | null;
        time: string | null;
        partySize: number;
        status: string;
        statusLabel: string;
        specialRequests: string | null;
        contactName: string;
    };
    hotelSlug: string;
};

export default function ReservationShow({ reservation, hotelSlug }: Props) {
    const canCancel =
        reservation.status === 'pending' || reservation.status === 'confirmed';

    return (
        <PublicLayout title="Your reservation">
            <Head title="Your reservation" />
            <div className="mx-auto max-w-2xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Restaurant"
                    title="Your table reservation"
                    description={`Thank you, ${reservation.contactName}. We look forward to welcoming you.`}
                />

                <section className="mt-10 rounded-xl border bg-card p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">
                            {reservation.table ?? 'Restaurant table'}
                        </h2>
                        <Badge>{reservation.statusLabel}</Badge>
                    </div>
                    <dl className="mt-4 space-y-2 text-sm">
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Date</dt>
                            <dd>{reservation.date}</dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Time</dt>
                            <dd>{reservation.time}</dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">
                                Party size
                            </dt>
                            <dd>{reservation.partySize}</dd>
                        </div>
                        {reservation.specialRequests ? (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Requests
                                </dt>
                                <dd className="text-right">
                                    {reservation.specialRequests}
                                </dd>
                            </div>
                        ) : null}
                    </dl>

                    {canCancel ? (
                        <Button
                            variant="destructive"
                            className="mt-6"
                            onClick={() =>
                                router.post(
                                    `/h/${hotelSlug}/my-reservations/${reservation.id}/cancel`,
                                )
                            }
                        >
                            Cancel reservation
                        </Button>
                    ) : null}
                </section>

                <div className="mt-8 flex gap-3">
                    <Button variant="outline" asChild>
                        <Link href={`/h/${hotelSlug}/menu`}>View the menu</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={`/h/${hotelSlug}/my-reservations`}>
                            My reservations
                        </Link>
                    </Button>
                </div>
            </div>
        </PublicLayout>
    );
}
