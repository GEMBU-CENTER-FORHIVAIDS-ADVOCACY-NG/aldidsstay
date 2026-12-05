import { Link, usePage } from '@inertiajs/react';
import {
    BedDouble,
    BookOpen,
    CalendarCheck,
    CalendarDays,
    ChartColumn,
    ChefHat,
    CreditCard,
    DoorOpen,
    FolderGit2,
    LayoutGrid,
    LayoutList,
    MessageSquare,
    BadgePercent,
    Receipt,
    ScrollText,
    Soup,
    Star,
    Store,
    Table2,
    UserRound,
    Users,
    UtensilsCrossed,
    Wallet,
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
import { index as bookings } from '@/routes/admin/bookings';
import { index as contactMessages } from '@/routes/admin/contact-messages';
import { index as guests } from '@/routes/admin/guests';
import { index as menuCategories } from '@/routes/admin/menu-categories';
import { index as menuItems } from '@/routes/admin/menu-items';
import { index as orders } from '@/routes/admin/orders';
import { index as payments } from '@/routes/admin/payments';
import { index as pos, kitchen } from '@/routes/admin/pos';
import { index as reservations } from '@/routes/admin/reservations';
import { index as reviews } from '@/routes/admin/reviews';
import { index as offers } from '@/routes/admin/offers';
import { index as rooms } from '@/routes/admin/rooms';
import { index as roomTypes } from '@/routes/admin/room-types';
import { index as wallets } from '@/routes/admin/wallets';
import { index as auditLogs } from '@/routes/admin/audit-logs';
import { index as reports } from '@/routes/admin/reports';
import { index as restaurantTables } from '@/routes/admin/restaurant-tables';
import { index as staff } from '@/routes/admin/staff';
import { index as frontDesk } from '@/routes/front-desk';
import { portfolio } from '@/routes';
import type { NavItem, NavSection } from '@/types';

export function AppSidebar() {
    const page = usePage();
    const slug = page.props.currentTeam?.slug ?? '';
    const permissions = (page.props.permissions ?? {}) as Record<
        string,
        boolean
    >;
    const can = (permission: string): boolean =>
        permissions[permission] === true;
    const dashboardUrl = page.props.currentTeam
        ? dashboard(page.props.currentTeam.slug)
        : '/';

    const hotelNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboardUrl,
            icon: LayoutGrid,
        },
        {
            title: 'Front desk',
            href: frontDesk.url(slug),
            icon: DoorOpen,
            when: can('booking:manage') || can('booking:checkin'),
        },
        {
            title: 'Bookings',
            href: bookings.url(slug),
            icon: CalendarDays,
            when:
                can('booking:manage') ||
                can('booking:checkin') ||
                can('report:view'),
        },
        {
            title: 'Guests',
            href: guests.url(slug),
            icon: UserRound,
            when: can('booking:manage') || can('report:view'),
        },
        {
            title: 'Room types',
            href: roomTypes.url(slug),
            icon: BedDouble,
            when: can('settings:update'),
        },
        {
            title: 'Rooms',
            href: rooms.url(slug),
            icon: LayoutList,
            when: can('settings:update'),
        },
        {
            title: 'Payments',
            href: payments.url(slug),
            icon: CreditCard,
            when: can('payment:take') || can('report:view'),
        },
        {
            title: 'Hotel report',
            href: reports.url(slug, { query: { scope: 'hotel' } }),
            icon: ChartColumn,
            when: can('report:view'),
        },
        {
            title: 'Promo codes',
            href: offers.url(slug),
            icon: BadgePercent,
            when: can('settings:update'),
        },
        {
            title: 'Reviews',
            href: reviews.url(slug),
            icon: Star,
            when: can('settings:update'),
        },
        {
            title: 'Contact inbox',
            href: contactMessages.url(slug),
            icon: MessageSquare,
            when: can('settings:update'),
        },
        {
            title: 'Audit logs',
            href: auditLogs.url(slug),
            icon: ScrollText,
            when: can('report:view'),
        },
        {
            title: 'Wallets',
            href: wallets.url(slug),
            icon: Wallet,
            when: can('wallet:manage') || can('report:view'),
        },
        {
            title: 'Staff',
            href: slug ? staff.url(slug) : '/',
            icon: Users,
            when:
                can('member:add') ||
                can('member:update') ||
                can('member:remove') ||
                can('invitation:create'),
        },
        {
            title: 'Portfolio',
            href: portfolio.url(),
            icon: FolderGit2,
            when: page.props.isHotelOwner || page.props.isSuperAdmin,
        },
    ];

    const restaurantNavItems: NavItem[] = [
        {
            title: 'Reservations',
            href: reservations.url(slug),
            icon: CalendarCheck,
            when: can('order:take'),
        },
        {
            title: 'Orders',
            href: orders.url(slug),
            icon: Receipt,
            when:
                can('order:take') ||
                can('order:prepare') ||
                can('payment:take') ||
                can('report:view'),
        },
        {
            title: 'POS',
            href: pos.url(slug),
            icon: Store,
            when:
                can('order:take') || can('payment:take') || can('shift:manage'),
        },
        {
            title: 'Kitchen board',
            href: kitchen.url(slug),
            icon: ChefHat,
            when: can('order:prepare') || can('order:take'),
        },
        {
            title: 'Tables',
            href: restaurantTables.url(slug),
            icon: Table2,
            when: can('settings:update'),
        },
        {
            title: 'Menu categories',
            href: menuCategories.url(slug),
            icon: Soup,
            when: can('settings:update'),
        },
        {
            title: 'Menu items',
            href: menuItems.url(slug),
            icon: UtensilsCrossed,
            when: can('settings:update'),
        },
        {
            title: 'Restaurant report',
            href: reports.url(slug, { query: { scope: 'restaurant' } }),
            icon: ChartColumn,
            when: can('report:view'),
        },
    ];

    const navSections: NavSection[] = [
        { title: 'Hotel', items: hotelNavItems },
        { title: 'Restaurant', items: restaurantNavItems },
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
                <NavMain sections={navSections} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
