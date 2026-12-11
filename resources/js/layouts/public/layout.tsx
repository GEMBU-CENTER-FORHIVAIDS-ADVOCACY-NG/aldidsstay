import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { logout } from '@/routes';
import { Menu as MenuIcon, Star, Wallet as WalletIcon, X } from 'lucide-react';
import { CartButton, CartDrawer, CartProvider } from '@/components/public/cart';
import { SUPPORTED_LOCALES, t } from '@/i18n';
import { useEffect, useState, type PropsWithChildren } from 'react';
import * as publicRoutes from '@/routes/public';
import { index as myBookings } from '@/routes/public/bookings';
import { cn } from '@/lib/utils';

type Props = PropsWithChildren<{
    title?: string;
    description?: string;
}>;

export default function PublicLayout({ children, title, description }: Props) {
    const page = usePage();
    const { hotel, auth, flash, wallet } = page.props;
    const [open, setOpen] = useState(false);
    const [scrolled, setScrolled] = useState(
        () => typeof window !== 'undefined' && window.scrollY > 24,
    );

    const transparent = page.component === 'public/home' && !open && !scrolled;

    useEffect(() => {
        let frame = 0;

        const onScroll = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() =>
                setScrolled(window.scrollY > 24),
            );
        };

        window.addEventListener('scroll', onScroll, { passive: true });

        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener('scroll', onScroll);
        };
    }, []);

    if (!hotel) {
        return <>{children}</>;
    }

    const slug = hotel.slug;
    const locale = page.props.locale ?? 'en';
    const links = [
        { label: t(locale, 'home'), href: publicRoutes.home(slug).url },
        { label: t(locale, 'rooms'), href: publicRoutes.rooms(slug).url },
        {
            label: t(locale, 'restaurant'),
            href: publicRoutes.restaurant(slug).url,
        },
        { label: t(locale, 'menu'), href: publicRoutes.menu(slug).url },
        { label: t(locale, 'gallery'), href: publicRoutes.gallery(slug).url },
        { label: t(locale, 'about'), href: publicRoutes.about(slug).url },
        { label: t(locale, 'contact'), href: publicRoutes.contact(slug).url },
    ];

    const fullTitle = title ? `${title} | ${hotel.name}` : hotel.seoTitle;

    const canonical =
        typeof window !== 'undefined' ? window.location.href : undefined;
    const ogImage = hotel.coverUrl ?? hotel.logoUrl ?? undefined;

    return (
        <CartProvider slug={slug}>
            <>
                <Head title={fullTitle}>
                    <meta
                        name="description"
                        content={description ?? hotel.seoDescription ?? ''}
                    />
                    <meta property="og:title" content={fullTitle} />
                    <meta
                        property="og:description"
                        content={description ?? hotel.seoDescription ?? ''}
                    />
                    <meta property="og:type" content="website" />
                    {ogImage ? (
                        <meta property="og:image" content={ogImage} />
                    ) : null}
                    {canonical ? (
                        <link rel="canonical" href={canonical} />
                    ) : null}
                </Head>

                <div className="flex min-h-screen flex-col bg-background text-foreground">
                    <header
                        className={cn(
                            'fixed inset-x-0 top-0 z-40 transition-colors duration-300',
                            transparent
                                ? 'bg-gradient-to-b from-black/60 via-black/25 to-transparent'
                                : 'border-b bg-background/95 backdrop-blur',
                        )}
                    >
                        <div
                            className={cn(
                                'mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8',
                                transparent &&
                                    '[text-shadow:0_1px_12px_rgb(0_0_0/0.55)]',
                            )}
                        >
                            <Link
                                href={publicRoutes.home(slug)}
                                className="flex items-center gap-3"
                            >
                                {hotel.logoUrl ? (
                                    <img
                                        src={hotel.logoUrl}
                                        alt=""
                                        className="h-9 w-9 rounded-md object-cover"
                                    />
                                ) : null}
                                <div className="leading-tight">
                                    <span
                                        className={cn(
                                            'block font-bold tracking-tight transition-colors',
                                            transparent && 'text-white',
                                        )}
                                    >
                                        {hotel.name}
                                    </span>
                                    {hotel.starRating ? (
                                        <span className="flex items-center gap-0.5 text-xs text-amber-500">
                                            {Array.from(
                                                { length: hotel.starRating },
                                                (_, i) => (
                                                    <Star
                                                        key={i}
                                                        className="h-2.5 w-2.5 fill-current"
                                                    />
                                                ),
                                            )}
                                        </span>
                                    ) : null}
                                </div>
                            </Link>

                            <nav className="hidden items-center gap-6 lg:flex">
                                {links.map((link) => (
                                    <Link
                                        key={link.label}
                                        href={link.href}
                                        className={cn(
                                            'text-sm transition',
                                            transparent
                                                ? 'text-white/90 hover:text-white'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {link.label}
                                    </Link>
                                ))}
                            </nav>

                            <div className="flex items-center gap-2">
                                {auth.user ? (
                                    <>
                                        <Link
                                            href={`/h/${slug}/dashboard`}
                                            className={cn(
                                                'hidden rounded-md border px-3 py-2 text-sm font-medium transition sm:inline-block',
                                                transparent
                                                    ? 'border-white/25 text-white hover:border-white/50'
                                                    : 'hover:bg-accent',
                                            )}
                                        >
                                            {t(locale, 'dashboard')}
                                        </Link>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.post(logout.url())
                                            }
                                            className={cn(
                                                'hidden rounded-md border px-3 py-2 text-sm font-medium transition sm:inline-block',
                                                transparent
                                                    ? 'border-white/25 text-white hover:border-white/50 hover:bg-white/10'
                                                    : 'hover:bg-accent',
                                            )}
                                        >
                                            {t(locale, 'logout')}
                                        </button>
                                    </>
                                ) : null}
                                <select
                                    value={locale}
                                    onChange={(event) =>
                                        router.post('/locale', {
                                            locale: event.target.value,
                                        })
                                    }
                                    className={cn(
                                        'hidden rounded-md border bg-transparent px-2 py-2 text-sm transition sm:inline-block',
                                        transparent
                                            ? 'border-white/25 text-white [&>option]:text-black'
                                            : '',
                                    )}
                                    aria-label={t(locale, 'language')}
                                >
                                    {SUPPORTED_LOCALES.map((code) => (
                                        <option key={code} value={code}>
                                            {code.toUpperCase()}
                                        </option>
                                    ))}
                                </select>
                                <CartButton />
                                {wallet ? (
                                    <Link
                                        href={wallet.url}
                                        className={cn(
                                            'hidden items-center gap-1.5 rounded-md border px-3 py-2 text-sm font-medium transition md:inline-flex',
                                            transparent
                                                ? 'border-white/25 text-white hover:border-white/50'
                                                : 'hover:bg-accent',
                                        )}
                                    >
                                        <WalletIcon className="h-4 w-4" />
                                        {new Intl.NumberFormat('en-NG', {
                                            style: 'currency',
                                            currency: wallet.currency,
                                            maximumFractionDigits: 0,
                                        }).format(wallet.balance)}
                                    </Link>
                                ) : null}
                                <Link
                                    href={publicRoutes.rooms(slug)}
                                    className={cn(
                                        'hidden rounded-md px-4 py-2 text-sm font-medium transition sm:inline-block',
                                        transparent
                                            ? 'bg-primary text-primary-foreground shadow-lg shadow-black/20 hover:bg-primary/90'
                                            : 'bg-primary text-primary-foreground',
                                    )}
                                >
                                    {t(locale, 'bookStay')}
                                </Link>
                                <button
                                    type="button"
                                    aria-label="Toggle menu"
                                    className={cn(
                                        'rounded-md border p-2 transition lg:hidden',
                                        transparent
                                            ? 'border-white/30 text-white'
                                            : '',
                                    )}
                                    onClick={() => setOpen((value) => !value)}
                                >
                                    {open ? (
                                        <X className="h-5 w-5" />
                                    ) : (
                                        <MenuIcon className="h-5 w-5" />
                                    )}
                                </button>
                            </div>
                        </div>

                        {open ? (
                            <nav className="border-t px-4 py-3 lg:hidden">
                                <div className="mx-auto flex max-w-7xl flex-col gap-1">
                                    {links.map((link) => (
                                        <Link
                                            key={link.label}
                                            href={link.href}
                                            onClick={() => setOpen(false)}
                                            className="rounded-md px-3 py-2 text-sm hover:bg-muted"
                                        >
                                            {link.label}
                                        </Link>
                                    ))}
                                    {auth.user ? (
                                        <>
                                            <Link
                                                href={myBookings.url(slug)}
                                                onClick={() => setOpen(false)}
                                                className="rounded-md px-3 py-2 text-sm hover:bg-muted"
                                            >
                                                {t(locale, 'myBookings')}
                                            </Link>
                                            <Link
                                                href={`/h/${slug}/my-orders`}
                                                onClick={() => setOpen(false)}
                                                className="rounded-md px-3 py-2 text-sm hover:bg-muted"
                                            >
                                                {t(locale, 'myOrders')}
                                            </Link>
                                            <Link
                                                href={`/h/${slug}/my-reservations`}
                                                onClick={() => setOpen(false)}
                                                className="rounded-md px-3 py-2 text-sm hover:bg-muted"
                                            >
                                                {t(locale, 'myReservations')}
                                            </Link>
                                            <Link
                                                href={`/h/${slug}/dashboard`}
                                                onClick={() => setOpen(false)}
                                                className="rounded-md px-3 py-2 text-sm hover:bg-muted"
                                            >
                                                {t(locale, 'dashboard')}
                                            </Link>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setOpen(false);
                                                    router.post(logout.url());
                                                }}
                                                className="rounded-md px-3 py-2 text-left text-sm hover:bg-muted"
                                            >
                                                {t(locale, 'logout')}
                                            </button>
                                        </>
                                    ) : null}
                                </div>
                            </nav>
                        ) : null}
                    </header>

                    <main
                        className={cn(
                            'flex-1',
                            page.component !== 'public/home' && 'pt-16',
                        )}
                    >
                        {children}
                    </main>

                    <footer className="border-t bg-muted/30">
                        <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-2 lg:grid-cols-4 lg:px-8">
                            <div>
                                <p className="font-bold">{hotel.name}</p>
                                {hotel.description ? (
                                    <p className="mt-2 max-w-sm text-sm text-muted-foreground">
                                        {hotel.description}
                                    </p>
                                ) : null}
                            </div>
                            <div className="text-sm text-muted-foreground">
                                <p className="font-medium text-foreground">
                                    Visit us
                                </p>
                                {[
                                    hotel.address,
                                    [hotel.city, hotel.state]
                                        .filter(Boolean)
                                        .join(', '),
                                    hotel.country,
                                ]
                                    .filter(Boolean)
                                    .map((part) => (
                                        <p key={part}>{part}</p>
                                    ))}
                            </div>
                            <div className="text-sm text-muted-foreground">
                                <p className="font-medium text-foreground">
                                    Contact
                                </p>
                                {hotel.phone ? <p>{hotel.phone}</p> : null}
                                {hotel.email ? <p>{hotel.email}</p> : null}
                                <p className="mt-2">
                                    Check-in {hotel.checkInTime} · Check-out{' '}
                                    {hotel.checkOutTime}
                                </p>
                            </div>
                            <div>
                                <p className="text-sm font-medium text-foreground">
                                    Newsletter
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Get offers and updates from {hotel.name}.
                                </p>
                                <Form
                                    method="post"
                                    action={`/h/${slug}/newsletter`}
                                    className="mt-3 flex gap-2"
                                >
                                    {({ processing }) => (
                                        <>
                                            <input
                                                type="email"
                                                name="email"
                                                required
                                                placeholder="you@example.com"
                                                className="w-full min-w-0 rounded-md border bg-background px-3 py-2 text-sm"
                                            />
                                            <button
                                                type="submit"
                                                disabled={processing}
                                                className="shrink-0 rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground disabled:opacity-50"
                                            >
                                                Join
                                            </button>
                                        </>
                                    )}
                                </Form>
                                {(flash as { status?: string } | undefined)
                                    ?.status === 'newsletter-subscribed' && (
                                    <p className="mt-2 text-xs text-emerald-600">
                                        Subscribed. Thank you.
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="border-t">
                            <div className="mx-auto flex max-w-7xl flex-col items-center gap-3 px-4 py-6 text-center text-xs text-muted-foreground sm:flex-row sm:justify-between sm:px-6 lg:px-8">
                                <span>
                                    © {new Date().getFullYear()} {hotel.name}.
                                    All rights reserved.
                                </span>
                                <nav
                                    className="flex flex-wrap items-center justify-center gap-4"
                                    aria-label="Legal"
                                >
                                    <Link
                                        href={publicRoutes.terms(slug)}
                                        className="hover:text-foreground hover:underline"
                                    >
                                        Terms
                                    </Link>
                                    <Link
                                        href={publicRoutes.privacy(slug)}
                                        className="hover:text-foreground hover:underline"
                                    >
                                        Privacy
                                    </Link>
                                    <Link
                                        href={publicRoutes.faq(slug)}
                                        className="hover:text-foreground hover:underline"
                                    >
                                        FAQ
                                    </Link>
                                    <Link
                                        href={publicRoutes.contact(slug)}
                                        className="hover:text-foreground hover:underline"
                                    >
                                        Contact
                                    </Link>
                                    <Link
                                        href="/login"
                                        className="hover:text-foreground hover:underline"
                                    >
                                        Staff login
                                    </Link>
                                </nav>
                            </div>
                        </div>
                    </footer>
                </div>
                {/* Rendered outside the blurred header so position:fixed
                    is relative to the viewport, not the header. */}
                <CartDrawer slug={slug} />
            </>
        </CartProvider>
    );
}
