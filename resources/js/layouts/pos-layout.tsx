import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ChefHat,
    ChartNoAxesColumn,
    Receipt,
    Store,
} from 'lucide-react';
import ReactPoll from '@/components/react-poll';
import { Button } from '@/components/ui/button';
import { restaurantDashboard } from '@/routes';
import { index as orders } from '@/routes/admin/orders';
import { index as pos, kitchen } from '@/routes/admin/pos';
import { index as reports } from '@/routes/admin/reports';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';

export default function PosLayout({ children }: { children: React.ReactNode }) {
    const page = usePage();
    const slug = useCurrentTeamSlug();
    const permissions = (page.props.permissions ?? {}) as Record<
        string,
        boolean
    >;
    const can = (permission: string): boolean =>
        permissions[permission] === true;

    return (
        <div className="min-h-screen bg-muted/20">
            <ReactPoll />
            <header className="sticky top-0 z-30 border-b bg-background/95 backdrop-blur print:hidden">
                <div className="mx-auto flex max-w-[1600px] flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div className="flex items-center gap-3">
                        <Button asChild size="icon" variant="ghost">
                            <Link
                                href={
                                    page.props.currentTeam
                                        ? restaurantDashboard(slug)
                                        : '/'
                                }
                            >
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <div>
                            <p className="text-sm font-semibold">
                                {page.props.hotel?.name ?? 'Hotel'} POS
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Staff workspace
                            </p>
                        </div>
                    </div>

                    <nav className="flex flex-wrap items-center gap-2">
                        <Button asChild size="sm" variant="secondary">
                            <Link href={pos.url(slug)}>
                                <Store className="size-4" /> POS
                            </Link>
                        </Button>
                        {can('order:prepare') && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={kitchen.url(slug)}>
                                    <ChefHat className="size-4" /> Kitchen
                                </Link>
                            </Button>
                        )}
                        <Button asChild size="sm" variant="outline">
                            <Link href={orders.url(slug)}>
                                <Receipt className="size-4" /> Orders
                            </Link>
                        </Button>
                        {can('report:view') && (
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={reports.url(slug, {
                                        query: { scope: 'restaurant' },
                                    })}
                                >
                                    <ChartNoAxesColumn className="size-4" />{' '}
                                    Restaurant report
                                </Link>
                            </Button>
                        )}
                    </nav>
                </div>
            </header>
            <main className="mx-auto max-w-[1600px] p-4 print:max-w-none print:p-0">
                {children}
            </main>
        </div>
    );
}
