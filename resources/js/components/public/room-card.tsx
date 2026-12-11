import { Link } from '@inertiajs/react';
import { BedDouble, Ruler, Users } from 'lucide-react';
import { room } from '@/routes/public';
import { usePage } from '@inertiajs/react';
import type { RoomTypeData } from '@/types';

export function formatMoney(amount: number, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 0,
    }).format(amount);
}

export function RoomCard({ roomType }: { roomType: RoomTypeData }) {
    const hotel = usePage().props.hotel;
    const image = roomType.images[0]?.url;

    return (
        <article className="group overflow-hidden rounded-xl border bg-card shadow-sm transition hover:shadow-md">
            <Link
                href={room.url([hotel!.slug, roomType.slug || roomType.id])}
                className="block"
            >
                <div className="relative aspect-[4/3] overflow-hidden bg-muted">
                    {image ? (
                        <img
                            src={image}
                            alt={roomType.name}
                            loading="lazy"
                            className="h-full w-full object-cover transition duration-300 group-hover:scale-105"
                        />
                    ) : (
                        <div className="flex h-full items-center justify-center text-muted-foreground">
                            <BedDouble className="h-12 w-12 opacity-30" />
                        </div>
                    )}
                    {roomType.availableRooms === 0 ? (
                        <span className="absolute top-3 right-3 rounded-full bg-destructive px-2.5 py-1 text-xs font-medium text-destructive-foreground">
                            Fully booked
                        </span>
                    ) : null}
                </div>
                <div className="space-y-3 p-5">
                    <h3 className="text-lg font-semibold">{roomType.name}</h3>
                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                        <span className="inline-flex items-center gap-1">
                            <Users className="h-4 w-4" /> Up to{' '}
                            {roomType.capacity}
                        </span>
                        {roomType.bedType ? (
                            <span className="inline-flex items-center gap-1">
                                <BedDouble className="h-4 w-4" />{' '}
                                {roomType.bedType}
                            </span>
                        ) : null}
                        {roomType.size ? (
                            <span className="inline-flex items-center gap-1">
                                <Ruler className="h-4 w-4" /> {roomType.size} m²
                            </span>
                        ) : null}
                    </div>
                    <div className="flex items-end justify-between pt-2">
                        <div>
                            <span className="text-xs text-muted-foreground">
                                From
                            </span>
                            <p className="text-xl font-bold text-primary">
                                {formatMoney(
                                    roomType.basePrice,
                                    hotel?.currency ?? 'NGN',
                                )}
                            </p>
                            <span className="text-xs text-muted-foreground">
                                / night
                            </span>
                        </div>
                        <span className="text-sm font-medium underline-offset-4 group-hover:underline">
                            View room
                        </span>
                    </div>
                </div>
            </Link>
        </article>
    );
}
