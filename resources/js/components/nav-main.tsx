import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useActiveUrl } from '@/hooks/use-active-url';
import { type NavItem } from '@/types';

export function NavMain({ items = [] }: { items: NavItem[] }) {
    const { urlIsActiveOrChild } = useActiveUrl();

    return (
        <SidebarMenu>
            {items.map((item) => {
                const active = urlIsActiveOrChild(item.href);
                return (
                    <SidebarMenuItem key={item.title} className="relative">
                        {active && (
                            <span
                                aria-hidden
                                className="absolute top-1/2 -left-3 h-5 w-1 -translate-y-1/2 rounded-r-full bg-primary group-data-[collapsible=icon]:hidden"
                            />
                        )}
                        <SidebarMenuButton
                            asChild
                            isActive={active}
                            tooltip={{ children: item.title }}
                            className="h-9 rounded-lg px-3 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:text-foreground"
                        >
                            <Link href={item.href} prefetch className="flex items-center gap-2.5">
                                {item.icon && (
                                    <item.icon className={`h-[18px] w-[18px] shrink-0 ${active ? 'text-primary' : ''}`} />
                                )}
                                <span className="truncate">{item.title}</span>
                                {item.badge !== undefined && item.badge > 0 ? (
                                    <span className="ml-auto flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[11px] font-semibold text-primary-foreground">
                                        {item.badge}
                                    </span>
                                ) : (
                                    active && <ChevronRight className="ml-auto h-4 w-4 text-muted-foreground" />
                                )}
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                );
            })}
        </SidebarMenu>
    );
}
