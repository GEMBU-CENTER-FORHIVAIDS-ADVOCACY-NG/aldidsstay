import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChefHat, Clock3, UtensilsCrossed } from 'lucide-react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { MenuItemCard } from '@/components/public/menu-item-card';
import { PageHeader } from '@/components/public/page-header';
import { Button } from '@/components/ui/button';
import { menu as menuRoute } from '@/routes/public';
import type { MenuItemData } from '@/types';

type RestaurantTable = {
    id: number;
    name: string;
    capacity: number;
    location: string | null;
};

type Props = {
    featuredItems: MenuItemData[];
    tables: RestaurantTable[];
};

export default function Restaurant({ featuredItems, tables }: Props) {
    const { hotel } = usePage().props;

    return (
        <PublicLayout title="Restaurant">
            <Head title="Restaurant" />

            <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Dine with us"
                    title={`${hotel?.name} Restaurant`}
                    description="Freshly prepared dishes, warm service and a relaxed setting — open to hotel guests and visitors."
                />

                <div className="mt-12 grid gap-6 sm:grid-cols-3">
                    {[
                        {
                            icon: ChefHat,
                            title: 'Made to order',
                            text: 'Every dish is prepared fresh by our kitchen team.',
                        },
                        {
                            icon: UtensilsCrossed,
                            title: 'Dine in or take away',
                            text: 'Enjoy your meal with us or take it with you.',
                        },
                        {
                            icon: Clock3,
                            title: 'All day dining',
                            text: `Check-in ${hotel?.checkInTime ?? '14:00'} · check-out ${hotel?.checkOutTime ?? '12:00'}. Ask reception for kitchen hours.`,
                        },
                    ].map((item) => (
                        <div
                            key={item.title}
                            className="rounded-xl border bg-card p-6"
                        >
                            <item.icon className="h-6 w-6 text-primary" />
                            <h2 className="mt-4 font-semibold">{item.title}</h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {item.text}
                            </p>
                        </div>
                    ))}
                </div>

                <section className="mt-20">
                    <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h2 className="text-2xl font-bold">
                                Guest favourites
                            </h2>
                            <p className="mt-2 text-muted-foreground">
                                A taste of what is waiting for you.
                            </p>
                        </div>
                        <Button variant="outline" asChild>
                            <Link href={menuRoute(hotel!.slug)}>
                                Full menu <ArrowRight className="h-4 w-4" />
                            </Link>
                        </Button>
                    </div>
                    {featuredItems.length ? (
                        <div className="grid gap-4 md:grid-cols-2">
                            {featuredItems.map((item) => (
                                <MenuItemCard key={item.id} item={item} />
                            ))}
                        </div>
                    ) : (
                        <EmptyState
                            title="Menu coming soon"
                            description="Our kitchen is putting the finishing touches on the menu."
                        />
                    )}
                </section>

                {tables.length ? (
                    <section className="mt-20">
                        <h2 className="text-2xl font-bold">Our tables</h2>
                        <div className="mt-6 flex flex-wrap gap-3">
                            {tables.map((table) => (
                                <div
                                    key={table.id}
                                    className="rounded-lg border bg-card px-4 py-3 text-sm"
                                >
                                    <span className="font-medium">
                                        {table.name}
                                    </span>
                                    <span className="ml-2 text-muted-foreground">
                                        {table.capacity} seats
                                        {table.location
                                            ? ` · ${table.location}`
                                            : ''}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </section>
                ) : null}

                <div className="mt-20 rounded-2xl bg-primary px-8 py-12 text-center text-primary-foreground">
                    <h2 className="text-2xl font-bold">Hungry already?</h2>
                    <p className="mt-2 text-primary-foreground/80">
                        Browse the full menu, order ahead for takeaway or room
                        service, or reserve a table for your visit.
                    </p>
                    <div className="mt-6 flex flex-wrap justify-center gap-3">
                        <Button variant="secondary" size="lg" asChild>
                            <Link href={menuRoute(hotel!.slug)}>
                                View the menu
                            </Link>
                        </Button>
                        <Button
                            size="lg"
                            variant="outline"
                            className="border-primary-foreground/40 bg-transparent text-primary-foreground hover:bg-primary-foreground/10 hover:text-primary-foreground"
                            asChild
                        >
                            <Link href={`/h/${hotel!.slug}/reserve`}>
                                Reserve a table
                            </Link>
                        </Button>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
