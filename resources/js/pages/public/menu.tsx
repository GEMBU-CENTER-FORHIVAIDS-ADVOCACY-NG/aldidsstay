import { Head, router, usePage } from '@inertiajs/react';
import { Search, UtensilsCrossed } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { MenuItemCard } from '@/components/public/menu-item-card';
import { PageHeader } from '@/components/public/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { menu as menuRoute } from '@/routes/public';
import type { MenuCategoryData } from '@/types';

type Props = {
    categories: MenuCategoryData[];
    search: string;
};

export default function Menu({ categories, search }: Props) {
    const hotel = usePage().props.hotel!;
    const [term, setTerm] = useState(search);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            menuRoute(hotel.slug).url,
            term.trim() ? { search: term } : {},
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    const totalItems = categories.reduce(
        (count, category) => count + category.items.length,
        0,
    );

    return (
        <PublicLayout title="Menu">
            <Head title="Menu" />

            <div className="mx-auto max-w-5xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Restaurant"
                    title="Our menu"
                    description="Something for every appetite. Ask our team about today's specials."
                />

                <form
                    onSubmit={submit}
                    className="mx-auto mt-10 flex max-w-xl gap-2"
                >
                    <div className="relative flex-1">
                        <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={term}
                            placeholder="Search dishes..."
                            onChange={(event) => setTerm(event.target.value)}
                            className="pl-9"
                        />
                    </div>
                    <Button type="submit">Search</Button>
                </form>

                {categories.length ? (
                    <>
                        <nav className="mt-10 flex flex-wrap justify-center gap-2">
                            {categories.map((category) => (
                                <a
                                    key={category.id}
                                    href={`#category-${category.id}`}
                                    className="rounded-full border bg-card px-4 py-1.5 text-sm hover:bg-accent"
                                >
                                    {category.name}
                                </a>
                            ))}
                        </nav>

                        <p className="mt-8 text-center text-sm text-muted-foreground">
                            {totalItems} {totalItems === 1 ? 'dish' : 'dishes'}
                            {search ? ` matching “${search}”` : ''}
                        </p>

                        <div className="mt-8 space-y-14">
                            {categories.map((category) => (
                                <section
                                    key={category.id}
                                    id={`category-${category.id}`}
                                    className="scroll-mt-24"
                                >
                                    <h2 className="border-b pb-3 text-2xl font-semibold">
                                        {category.name}
                                    </h2>
                                    <div className="mt-6 grid gap-4 md:grid-cols-2">
                                        {category.items.map((item) => (
                                            <MenuItemCard
                                                key={item.id}
                                                item={item}
                                            />
                                        ))}
                                    </div>
                                </section>
                            ))}
                        </div>
                    </>
                ) : (
                    <div className="mt-12">
                        <EmptyState
                            title={
                                search ? 'No dishes found' : 'Menu coming soon'
                            }
                            description={
                                search
                                    ? 'Try a different search term or browse all categories.'
                                    : 'Our kitchen is putting the finishing touches on the menu.'
                            }
                            action={
                                search ? (
                                    <Button
                                        onClick={() =>
                                            router.get(
                                                menuRoute(hotel.slug).url,
                                            )
                                        }
                                    >
                                        Show all
                                    </Button>
                                ) : undefined
                            }
                        />
                    </div>
                )}

                <p className="mt-16 flex items-center justify-center gap-2 text-center text-sm text-muted-foreground">
                    <UtensilsCrossed className="h-4 w-4" />
                    Prices are in {hotel.currency}. Please ask our team about
                    allergens.
                </p>
            </div>
        </PublicLayout>
    );
}
