import { Link, usePage } from '@inertiajs/react';
import { formatMoney } from '@/components/public/room-card';
import { t } from '@/i18n';
import { Minus, Plus, ShoppingBasket, Trash2, X } from 'lucide-react';
import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    useState,
    type PropsWithChildren,
} from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { MenuItemData } from '@/types/public';

export type CartItem = {
    menuItemId: number;
    name: string;
    price: number;
    quantity: number;
    notes: string;
};

type CartContextValue = {
    items: CartItem[];
    count: number;
    subtotal: number;
    open: boolean;
    setOpen: (open: boolean) => void;
    addItem: (item: MenuItemData) => void;
    setQuantity: (menuItemId: number, quantity: number) => void;
    setNotes: (menuItemId: number, notes: string) => void;
    removeItem: (menuItemId: number) => void;
    clear: () => void;
    restoreItems: (items: CartItem[]) => void;
};

const CartContext = createContext<CartContextValue | null>(null);

function storageKey(slug: string): string {
    return `hotel-cart:${slug}`;
}

function loadCart(slug: string): CartItem[] {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const raw = window.localStorage.getItem(storageKey(slug));

        if (!raw) {
            return [];
        }

        const parsed: unknown = JSON.parse(raw);

        return Array.isArray(parsed)
            ? parsed.filter(
                  (item): item is CartItem =>
                      typeof item === 'object' &&
                      item !== null &&
                      typeof (item as CartItem).menuItemId === 'number' &&
                      typeof (item as CartItem).quantity === 'number',
              )
            : [];
    } catch {
        return [];
    }
}

export function CartProvider({
    slug,
    children,
}: PropsWithChildren<{ slug: string }>) {
    const [items, setItems] = useState<CartItem[]>(() => loadCart(slug));
    const [open, setOpen] = useState(false);

    useEffect(() => {
        try {
            window.localStorage.setItem(
                storageKey(slug),
                JSON.stringify(items),
            );
        } catch {
            // Storage may be unavailable (private mode); the cart still works in-memory.
        }
    }, [items, slug]);

    const value = useMemo<CartContextValue>(() => {
        const count = items.reduce((sum, item) => sum + item.quantity, 0);
        return {
            items,
            count,
            subtotal: items.reduce(
                (sum, item) => sum + item.price * item.quantity,
                0,
            ),
            open,
            setOpen,
            addItem: (item) =>
                setItems((current) => {
                    const existing = current.find(
                        (entry) => entry.menuItemId === item.id,
                    );

                    if (existing) {
                        return current.map((entry) =>
                            entry.menuItemId === item.id
                                ? { ...entry, quantity: entry.quantity + 1 }
                                : entry,
                        );
                    }

                    return [
                        ...current,
                        {
                            menuItemId: item.id,
                            name: item.name,
                            price: item.price,
                            quantity: 1,
                            notes: '',
                        },
                    ];
                }),
            setQuantity: (menuItemId, quantity) =>
                setItems((current) =>
                    quantity <= 0
                        ? current.filter(
                              (entry) => entry.menuItemId !== menuItemId,
                          )
                        : current.map((entry) =>
                              entry.menuItemId === menuItemId
                                  ? { ...entry, quantity }
                                  : entry,
                          ),
                ),
            setNotes: (menuItemId, notes) =>
                setItems((current) =>
                    current.map((entry) =>
                        entry.menuItemId === menuItemId
                            ? { ...entry, notes }
                            : entry,
                    ),
                ),
            removeItem: (menuItemId) =>
                setItems((current) =>
                    current.filter((entry) => entry.menuItemId !== menuItemId),
                ),
            clear: () => {
                // Write synchronously: callers clear right before Inertia
                // navigates away, which unmounts this provider before the
                // persistence effect above gets a chance to run.
                try {
                    window.localStorage.setItem(storageKey(slug), '[]');
                } catch {
                    // Storage may be unavailable; state reset below still applies.
                }
                setItems([]);
            },
            restoreItems: (items) => setItems(items),
        };
    }, [items, open, slug]);

    return (
        <CartContext.Provider value={value}>{children}</CartContext.Provider>
    );
}

export function useCart(): CartContextValue {
    const context = useContext(CartContext);

    if (context === null) {
        throw new Error('useCart must be used within a CartProvider');
    }

    return context;
}

export function CartButton() {
    const cart = useCart();
    const locale = usePage().props.locale ?? 'en';

    return (
        <button
            type="button"
            aria-label="Open your order basket"
            onClick={() => cart.setOpen(true)}
            className="relative rounded-md border px-3 py-2 text-sm font-medium transition hover:bg-accent"
        >
            <span className="inline-flex items-center gap-1.5">
                <ShoppingBasket className="h-4 w-4" />
                <span className="hidden sm:inline">{t(locale, 'basket')}</span>
            </span>
            {cart.count > 0 ? (
                <span className="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-xs font-semibold text-primary-foreground">
                    {cart.count}
                </span>
            ) : null}
        </button>
    );
}

export function CartDrawer({ slug }: { slug: string }) {
    const cart = useCart();
    const currency = usePage().props.hotel?.currency ?? 'NGN';

    if (!cart.open) {
        return null;
    }

    return (
        <div
            className="fixed inset-0 z-50 bg-black/50"
            role="dialog"
            aria-modal="true"
            aria-label="Your basket"
            onClick={() => cart.setOpen(false)}
        >
            <div
                className="absolute top-0 right-0 flex h-full w-full max-w-md flex-col bg-background shadow-xl"
                onClick={(event) => event.stopPropagation()}
            >
                <div className="flex items-center justify-between border-b px-5 py-4">
                    <h2 className="font-semibold">Your basket</h2>
                    <button
                        type="button"
                        aria-label="Close basket"
                        onClick={() => cart.setOpen(false)}
                        className="rounded-md p-1.5 hover:bg-muted"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    {cart.items.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Your basket is empty. Add dishes from the menu to
                            get started.
                        </p>
                    ) : (
                        cart.items.map((item) => (
                            <div
                                key={item.menuItemId}
                                className="rounded-xl border bg-card p-3"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="font-medium">
                                            {item.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {formatMoney(item.price, currency)}{' '}
                                            each
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        aria-label={`Remove ${item.name}`}
                                        onClick={() =>
                                            cart.removeItem(item.menuItemId)
                                        }
                                        className="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-destructive"
                                    >
                                        <Trash2 className="h-4 w-4" />
                                    </button>
                                </div>
                                <div className="mt-2 flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-1">
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            className="h-8 w-8"
                                            aria-label="Decrease quantity"
                                            onClick={() =>
                                                cart.setQuantity(
                                                    item.menuItemId,
                                                    item.quantity - 1,
                                                )
                                            }
                                        >
                                            <Minus className="h-3.5 w-3.5" />
                                        </Button>
                                        <span className="w-8 text-center text-sm font-medium">
                                            {item.quantity}
                                        </span>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            className="h-8 w-8"
                                            aria-label="Increase quantity"
                                            onClick={() =>
                                                cart.setQuantity(
                                                    item.menuItemId,
                                                    item.quantity + 1,
                                                )
                                            }
                                        >
                                            <Plus className="h-3.5 w-3.5" />
                                        </Button>
                                    </div>
                                    <span className="font-semibold">
                                        {formatMoney(
                                            item.price * item.quantity,
                                            currency,
                                        )}
                                    </span>
                                </div>
                                <Input
                                    value={item.notes}
                                    onChange={(event) =>
                                        cart.setNotes(
                                            item.menuItemId,
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Notes (e.g. no pepper)"
                                    className="mt-2 h-8 text-xs"
                                    aria-label={`Notes for ${item.name}`}
                                />
                            </div>
                        ))
                    )}
                </div>

                {cart.items.length > 0 ? (
                    <div className="border-t px-5 py-4">
                        <div className="mb-3 flex items-center justify-between font-semibold">
                            <span>Subtotal</span>
                            <span>{formatMoney(cart.subtotal, currency)}</span>
                        </div>
                        <Button asChild className="w-full">
                            <Link
                                href={`/h/${slug}/order`}
                                onClick={() => cart.setOpen(false)}
                            >
                                Checkout
                            </Link>
                        </Button>
                    </div>
                ) : null}
            </div>
        </div>
    );
}

export function CartBadge() {
    const cart = useCart();
    return (
        <span className={cn(cart.count === 0 && 'hidden')}>{cart.count}</span>
    );
}
