import { Link, usePage } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import type { NavItem, NavSection } from '@/types';

export function NavMain({ sections }: { sections: NavSection[] }) {
    const page = usePage();
    const { isCurrentUrl } = useCurrentUrl();

    const isActive = (item: NavItem): boolean => {
        if (item.isActive !== undefined) {
            return item.isActive;
        }

        const href = toUrl(item.href);

        if (!isCurrentUrl(href.split('?')[0])) {
            return false;
        }

        const targetScope = new URL(href, 'http://localhost').searchParams.get(
            'scope',
        );

        if (targetScope === null) {
            return true;
        }

        const current = new URL(page.url, 'http://localhost');

        return current.searchParams.get('scope') === targetScope;
    };

    return (
        <>
            {sections.map((section) => {
                const items = section.items.filter(
                    (item) => item.when !== false,
                );

                if (items.length === 0) {
                    return null;
                }

                return (
                    <SidebarGroup key={section.title} className="px-2 py-0">
                        <SidebarGroupLabel>{section.title}</SidebarGroupLabel>
                        <SidebarMenu>
                            {items.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={isActive(item)}
                                        tooltip={{ children: item.title }}
                                    >
                                        <Link href={item.href} prefetch>
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroup>
                );
            })}
        </>
    );
}
