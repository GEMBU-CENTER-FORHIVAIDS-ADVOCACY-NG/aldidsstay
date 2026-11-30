import { Link, usePage } from '@inertiajs/react';
import {
    BedDouble,
    BookOpen,
    CreditCard,
    FolderGit2,
    LayoutGrid,
    LayoutList,
    Soup,
    UtensilsCrossed,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { TeamSwitcher } from '@/components/team-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as menuCategories } from '@/routes/admin/menu-categories';
import { index as menuItems } from '@/routes/admin/menu-items';
import { index as payments } from '@/routes/admin/payments';
import { index as rooms } from '@/routes/admin/rooms';
import { index as roomTypes } from '@/routes/admin/room-types';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const page = usePage();
    const slug = page.props.currentTeam?.slug ?? '';
    const dashboardUrl = page.props.currentTeam
        ? dashboard(page.props.currentTeam.slug)
        : '/';

    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboardUrl,
            icon: LayoutGrid,
        },
        {
            title: 'Room types',
            href: roomTypes.url(slug),
            icon: BedDouble,
        },
        {
            title: 'Rooms',
            href: rooms.url(slug),
            icon: LayoutList,
        },
        {
            title: 'Menu categories',
            href: menuCategories.url(slug),
            icon: Soup,
        },
        {
            title: 'Menu items',
            href: menuItems.url(slug),
            icon: UtensilsCrossed,
        },
        {
            title: 'Payments',
            href: payments.url(slug),
            icon: CreditCard,
        },
    ];

    const footerNavItems: NavItem[] = [
        {
            title: 'Repository',
            href: 'https://github.com/laravel/react-starter-kit',
            icon: FolderGit2,
        },
        {
            title: 'Documentation',
            href: 'https://laravel.com/docs/starter-kits#react',
            icon: BookOpen,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboardUrl} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <TeamSwitcher />
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
