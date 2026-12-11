import { usePage } from '@inertiajs/react';
import { Clock, Plus } from 'lucide-react';
import { useState } from 'react';
import { useCart } from '@/components/public/cart';
import { formatMoney } from '@/components/public/room-card';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { MenuItemData } from '@/types';

export function MenuItemCard({
    item,
    showAdd = true,
}: {
    item: MenuItemData;
    showAdd?: boolean;
}) {
    const hotel = usePage().props.hotel;
    const cart = useCart();
    const [open, setOpen] = useState(false);

    return (
        <article className="flex gap-4 rounded-xl border bg-card p-4 shadow-sm">
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="h-24 w-24 shrink-0 cursor-pointer overflow-hidden rounded-lg bg-muted"
                aria-label={`View ${item.name}`}
            >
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
            </button>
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
                {showAdd && item.isAvailable ? (
                    <div className="mt-3">
                        <Button
                            size="sm"
                            onClick={() => cart.addItem(item)}
                            aria-label={`Add ${item.name} to basket`}
                        >
                            <Plus className="mr-1 h-3.5 w-3.5" /> Add to basket
                        </Button>
                    </div>
                ) : null}
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{item.name}</DialogTitle>
                        <DialogDescription>
                            {formatMoney(item.price, hotel?.currency ?? 'NGN')}
                            {item.preparationTime
                                ? ` · Ready in about ${item.preparationTime} minutes`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    {item.imageUrl ? (
                        <img
                            src={item.imageUrl}
                            alt={item.name}
                            className="max-h-64 w-full rounded-lg object-cover"
                        />
                    ) : null}
                    {item.description ? (
                        <p className="text-sm text-muted-foreground">
                            {item.description}
                        </p>
                    ) : null}
                    <div className="flex flex-wrap gap-2">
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
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Please tell our team about any allergies when you order.
                    </p>
                    <DialogFooter>
                        {item.isAvailable && showAdd ? (
                            <Button
                                onClick={() => {
                                    cart.addItem(item);
                                    setOpen(false);
                                    cart.setOpen(true);
                                }}
                            >
                                <Plus className="mr-1 h-4 w-4" /> Add to basket
                            </Button>
                        ) : null}
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </article>
    );
}
