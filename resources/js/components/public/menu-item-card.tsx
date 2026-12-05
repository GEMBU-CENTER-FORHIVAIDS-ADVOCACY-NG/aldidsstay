import { Clock } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import { formatMoney } from '@/components/public/room-card';
import type { MenuItemData } from '@/types';

export function MenuItemCard({ item }: { item: MenuItemData }) {
    const hotel = usePage().props.hotel;

    return (
        <article className="flex gap-4 rounded-xl border bg-card p-4 shadow-sm">
            <div className="h-24 w-24 shrink-0 overflow-hidden rounded-lg bg-muted">
                {item.imageUrl ? (
                    <img
                        src={item.imageUrl}
                        alt={item.name}
                        loading="lazy"
                        className="h-full w-full object-cover"
                    />
                ) : (
                    <div className="flex h-full items-center justify-center text-2xl">
                        🍽️
                    </div>
                )}
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex items-start justify-between gap-2">
                    <h3 className="font-semibold">{item.name}</h3>
                    <span className="shrink-0 font-bold text-primary">
                        {formatMoney(item.price, hotel?.currency ?? 'NGN')}
                    </span>
                </div>
                {item.description ? (
                    <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">
                        {item.description}
                    </p>
                ) : null}
                <div className="mt-2 flex flex-wrap items-center gap-2">
                    {!item.isAvailable ? (
                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs">
                            Sold out
                        </span>
                    ) : null}
                    {item.dietaryTags.map((tag) => (
                        <span
                            key={tag}
                            className="rounded-full border px-2 py-0.5 text-xs text-muted-foreground capitalize"
                        >
                            {tag.replace('-', ' ')}
                        </span>
                    ))}
                    {item.preparationTime ? (
                        <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                            <Clock className="h-3 w-3" /> {item.preparationTime}{' '}
                            min
                        </span>
                    ) : null}
                </div>
            </div>
        </article>
    );
}
