import { Link, usePage } from '@inertiajs/react';
import {
    BedDouble,
    Boxes,
    CalendarCheck,
    CalendarDays,
    ChartColumn,
    ChefHat,
    CreditCard,
    DoorOpen,
    ClipboardCheck,
    FolderGit2,
    Image as ImageIcon,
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
import { index as customers } from '@/routes/admin/customers';
import { index as gallery } from '@/routes/admin/gallery';
import { index as guests } from '@/routes/admin/guests';
import { index as housekeeping } from '@/routes/admin/housekeeping';
import { index as loyalty } from '@/routes/admin/loyalty';
import { index as rates } from '@/routes/admin/rates';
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
            when: can('report:view'),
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
            title: 'Housekeeping',
            href: housekeeping.url(slug),
            icon: ClipboardCheck,
            when: can('housekeeping:manage'),
        },
        {
            title: 'Seasonal rates',
            href: rates.url(slug),
            icon: CalendarDays,
            when: can('settings:update'),
        },
        {
            title: 'Loyalty',
            href: loyalty.url(slug),
            icon: Star,
            when: can('report:view') || can('wallet:manage'),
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
            when: can('hotel-payment:take') || can('report:view'),
        },
        {
            title: 'Gallery',
            href: gallery.url(slug),
            icon: ImageIcon,
            when: can('settings:update'),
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
            title: 'Portfolio',
            href: portfolio.url(),
            icon: FolderGit2,
            when: page.props.isHotelOwner || page.props.isSuperAdmin,
        },
    ];

    const restaurantNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: slug ? `/${slug}/restaurant-dashboard` : '/',
            icon: LayoutGrid,
            when: can('report:view'),
        },
        {
            title: 'Reservations',
            href: reservations.url(slug),
            icon: CalendarCheck,
            when:
                can('order:take') ||
                can('booking:manage') ||
                can('report:view'),
        },
        {
            title: 'Customers',
            href: customers.url(slug),
            icon: UserRound,
            when:
                can('booking:manage') ||
                can('order:take') ||
                can('report:view'),
        },
        {
            title: 'Orders',
            href: orders.url(slug),
            icon: Receipt,
            when:
                can('order:take') ||
                can('order:prepare') ||
                can('restaurant-payment:take') ||
                can('report:view'),
        },
        {
            title: 'POS',
            href: pos.url(slug),
            icon: Store,
            when: can('order:take') || can('shift:manage'),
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
            title: 'Inventory',
            href: `/${slug}/inventory`,
            icon: Boxes,
            when:
                can('settings:update') ||
                can('order:take') ||
                can('order:prepare'),
        },
        {
            title: 'Restaurant report',
            href: reports.url(slug, { query: { scope: 'restaurant' } }),
            icon: ChartColumn,
            when: can('report:view'),
        },
    ];

    // The Restaurant section belongs to restaurant roles only (waiter,
    // kitchen, cashier, manager, owner). Front-desk/reception staff —
    // whose permissions are booking/payment/report based — never see it.
    const restaurantSectionVisible =
        can('order:take') || can('order:prepare') || can('shift:manage');

    const navSections: NavSection[] = [
        { title: 'Hotel', items: hotelNavItems },
        {
            title: 'Restaurant',
            items: restaurantSectionVisible ? restaurantNavItems : [],
        },
    ];

    const footerNavItems: NavItem[] = [
        {
            title: 'Wallets',
            href: wallets.url(slug),
            icon: Wallet,
            when: can('wallet:manage') || can('report:view'),
        },
        {
            title: 'Audit logs',
            href: auditLogs.url(slug),
            icon: ScrollText,
            when: can('report:view'),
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
