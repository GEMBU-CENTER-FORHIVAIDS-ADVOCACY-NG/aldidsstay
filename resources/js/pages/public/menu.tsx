import { Head, router, usePage } from '@inertiajs/react';
import { Search, UtensilsCrossed } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { MenuItemCard } from '@/components/public/menu-item-card';
import { PageHeader } from '@/components/public/page-header';
import PaginationControls from '@/components/pagination-controls';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { menu as menuRoute } from '@/routes/public';
import type { MenuCategoryData } from '@/types';

type Props = {
    categories: MenuCategoryData[];
    search: string;
    filters: {
        category: string | null;
        dietary: string | null;
        max_price: number | null;
    };
    categoriesList: Array<{ id: number; name: string; slug: string }>;
    dietaryOptions: string[];
    pagination: {
        links: Array<{ url: string | null; label: string; active: boolean }>;
        from: number | null;
        to: number | null;
        total: number;
    };
};

export default function Menu({
    categories,
    search,
    filters,
    categoriesList,
    dietaryOptions,
    pagination,
}: Props) {
    const hotel = usePage().props.hotel!;
    const [term, setTerm] = useState(search);
    const [category, setCategory] = useState(filters.category ?? '');
    const [dietary, setDietary] = useState(filters.dietary ?? '');
    const [maxPrice, setMaxPrice] = useState(
        filters.max_price === null ? '' : String(filters.max_price),
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const params: Record<string, string> = {};
        if (term.trim()) params.search = term.trim();
        if (category) params.category = category;
        if (dietary) params.dietary = dietary;
        if (maxPrice.trim()) params.max_price = maxPrice.trim();
        router.get(menuRoute(hotel.slug).url, params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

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
                    className="mx-auto mt-10 flex max-w-3xl flex-wrap justify-center gap-2"
                >
                    <div className="relative min-w-52 flex-1">
                        <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={term}
                            placeholder="Search dishes..."
                            onChange={(event) => setTerm(event.target.value)}
                            className="pl-9"
                        />
                    </div>
                    <select
                        value={category}
                        onChange={(event) => setCategory(event.target.value)}
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                        aria-label="Category"
                    >
                        <option value="">All categories</option>
                        {categoriesList.map((option) => (
                            <option key={option.id} value={option.slug}>
                                {option.name}
                            </option>
                        ))}
                    </select>
                    <select
                        value={dietary}
                        onChange={(event) => setDietary(event.target.value)}
                        className="rounded-md border bg-background px-3 py-2 text-sm capitalize"
                        aria-label="Dietary"
                    >
                        <option value="">Any diet</option>
                        {dietaryOptions.map((option) => (
                            <option key={option} value={option}>
                                {option.replace('-', ' ')}
                            </option>
                        ))}
                    </select>
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={maxPrice}
                        onChange={(event) => setMaxPrice(event.target.value)}
                        placeholder="Max price"
                        className="w-32"
                        aria-label="Maximum price"
                    />
                    <Button type="submit">Filter</Button>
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
                            {pagination.total}{' '}
                            {pagination.total === 1 ? 'dish' : 'dishes'}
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
                        <div className="mt-8">
                            <PaginationControls
                                links={pagination.links}
                                from={pagination.from}
                                to={pagination.to}
                                total={pagination.total}
                                label="dishes"
                            />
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
