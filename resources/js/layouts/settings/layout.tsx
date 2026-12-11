import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editPayments } from '@/routes/settings/payments';
import { edit as editApi } from '@/routes/settings/api';
import { edit as editLoyalty } from '@/routes/settings/loyalty';
import { edit as editRoles } from '@/routes/settings/roles';
import { edit as editWallet } from '@/routes/settings/wallet';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { index as staff } from '@/routes/settings/staff';
import { index as teams } from '@/routes/teams';
import type { NavItem } from '@/types';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { currentTeam, permissions } = usePage().props;
    const canManageStaff =
        permissions['member:add'] ||
        permissions['member:update'] ||
        permissions['member:remove'] ||
        permissions['invitation:create'];
    const sidebarNavItems: NavItem[] = [
        {
            title: 'Profile',
            href: edit(),
            icon: null,
        },
        {
            title: 'Security',
            href: editSecurity(),
            icon: null,
        },
        {
            title: 'Hotels',
            href: teams(),
            icon: null,
        },
        ...(canManageStaff && currentTeam
            ? [
                  {
                      title: 'Staff',
                      href: staff.url(currentTeam.slug),
                      icon: null,
                  },
              ]
            : []),
        ...(currentTeam && permissions['settings:update']
            ? [
                  {
                      title: 'Roles & permissions',
                      href: editRoles(currentTeam.slug),
                      icon: null,
                  },
              ]
            : []),
        ...(currentTeam && permissions['gateway:manage']
            ? [
                  {
                      title: 'Payments',
                      href: editPayments(currentTeam.slug),
                      icon: null,
                  },
              ]
            : []),
        ...(currentTeam && permissions['wallet:manage']
            ? [
                  {
                      title: 'Wallet',
                      href: editWallet(currentTeam.slug),
                      icon: null,
                  },
              ]
            : []),
        ...(currentTeam && permissions['settings:update']
            ? [
                  {
                      title: 'Loyalty',
                      href: editLoyalty(currentTeam.slug),
                      icon: null,
                  },
              ]
            : []),
        ...(currentTeam && permissions['settings:update']
            ? [
                  {
                      title: 'API access',
                      href: editApi(currentTeam.slug),
                      icon: null,
                  },
              ]
            : []),
        {
            title: 'Appearance',
            href: editAppearance(),
            icon: null,
        },
    ];

    return (
        <div className="px-4 py-6">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <div className="flex flex-col gap-6 lg:flex-row lg:gap-10">
                <aside className="w-full lg:w-56 lg:shrink-0">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Settings"
                    >
                        {sidebarNavItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': isCurrentOrParentUrl(item.href),
                                })}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="h-4 w-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="min-w-0 flex-1">
                    <section className="space-y-8">{children}</section>
                </div>
            </div>
        </div>
    );
}
