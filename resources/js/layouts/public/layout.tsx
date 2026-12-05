import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Menu as MenuIcon, Star, X } from 'lucide-react';
import { useState, type PropsWithChildren } from 'react';
import { dashboard } from '@/routes';
import * as publicRoutes from '@/routes/public';
import { index as wallet } from '@/routes/public/wallet';

type Props = PropsWithChildren<{
    title?: string;
    description?: string;
}>;

export default function PublicLayout({ children, title, description }: Props) {
    const { hotel, auth } = usePage().props;
    const [open, setOpen] = useState(false);

    if (!hotel) {
        return <>{children}</>;
    }

    const slug = hotel.slug;
    const links = [
        { label: 'Home', href: publicRoutes.home(slug).url },
        { label: 'Rooms', href: publicRoutes.rooms(slug).url },
        { label: 'Restaurant', href: publicRoutes.restaurant(slug).url },
        { label: 'Menu', href: publicRoutes.menu(slug).url },
        { label: 'Gallery', href: publicRoutes.gallery(slug).url },
        { label: 'About', href: publicRoutes.about(slug).url },
        { label: 'Contact', href: publicRoutes.contact(slug).url },
    ];

    const fullTitle = title ? `${title} | ${hotel.name}` : hotel.seoTitle;

    const canonical =
        typeof window !== 'undefined' ? window.location.href : undefined;
    const ogImage = hotel.coverUrl ?? hotel.logoUrl ?? undefined;

    return (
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
                {canonical ? <link rel="canonical" href={canonical} /> : null}
            </Head>

            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="sticky top-0 z-40 border-b bg-background/95 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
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
                                <span className="block font-bold tracking-tight">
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
                                    className="text-sm text-muted-foreground transition hover:text-foreground"
                                >
                                    {link.label}
                                </Link>
                            ))}
                        </nav>

                        <div className="flex items-center gap-2">
                            {auth.user ? (
                                <>
                                    <Link
                                        href={wallet.url(slug)}
                                        className="hidden rounded-md border px-3 py-2 text-sm font-medium sm:inline-block"
                                    >
                                        My wallet
                                    </Link>
                                    <Link
                                        href={dashboard(hotel.slug)}
                                        className="hidden rounded-md border px-3 py-2 text-sm font-medium sm:inline-block"
                                    >
                                        Dashboard
                                    </Link>
                                </>
                            ) : null}
                            <Link
                                href={publicRoutes.rooms(slug)}
                                className="hidden rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground sm:inline-block"
                            >
                                Book a stay
                            </Link>
                            <button
                                type="button"
                                aria-label="Toggle menu"
                                className="rounded-md border p-2 lg:hidden"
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
                                            href={wallet.url(slug)}
                                            onClick={() => setOpen(false)}
                                            className="rounded-md px-3 py-2 text-sm hover:bg-muted"
                                        >
                                            My wallet
                                        </Link>
                                        <Link
                                            href={dashboard(hotel.slug)}
                                            onClick={() => setOpen(false)}
                                            className="rounded-md px-3 py-2 text-sm hover:bg-muted"
                                        >
                                            Dashboard
                                        </Link>
                                    </>
                                ) : null}
                            </div>
                        </nav>
                    ) : null}
                </header>

                <main className="flex-1">{children}</main>

                <footer className="border-t bg-muted/30">
                    <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-3 lg:px-8">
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
                                hotel.city,
                                hotel.state,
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
                    </div>
                    <div className="flex flex-col items-center gap-3 border-t py-6 text-center text-xs text-muted-foreground sm:flex-row sm:justify-between sm:px-8">
                        <span>
                            © {new Date().getFullYear()} {hotel.name}. All
                            rights reserved.
                        </span>
                        <nav
                            className="flex flex-wrap items-center gap-4"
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
                        </nav>
                        <div className="mt-8 rounded-lg border bg-background p-4 sm:max-w-sm">
                            <p className="text-sm font-medium">Newsletter</p>
                            <p className="mt-1 text-xs text-muted-foreground">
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
                                            className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                        />
                                        <button
                                            type="submit"
                                            disabled={processing}
                                            className="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground disabled:opacity-50"
                                        >
                                            Join
                                        </button>
                                    </>
                                )}
                            </Form>
                            {(
                                usePage().props.flash as
                                    | { status?: string }
                                    | undefined
                            )?.status === 'newsletter-subscribed' && (
                                <p className="mt-2 text-xs text-emerald-600">
                                    Subscribed. Thank you.
                                </p>
                            )}
                        </div>
                    </div>
                </footer>
            </div>
        </>
    );
}
