import { Link, usePage } from '@inertiajs/react';
import {
    LayoutGrid,
    Wallet,
    ArrowUpDown,
    PieChart,
    Target,
    Folder,
    Settings,
    TrendingUp,
    BarChart3,
    Bell,
    Repeat,
    LineChart,
    Landmark,
    CalendarClock,
    MessageCircle,
} from 'lucide-react';

import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { type NavItem } from '@/types';

import AppLogo from './app-logo';

export function AppSidebar() {
    const { unreadNotifications } = usePage().props as { unreadNotifications?: number };

    // Grouped by what people come to do: day-to-day money, planning ahead,
    // and looking back. Reports/Insights/Cash Flow/Net Worth used to sit in
    // the main list between Transactions and Notifications.
    const overviewItems: NavItem[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
        { title: 'Assistant', href: '/chat', icon: MessageCircle },
        { title: 'Transactions', href: '/transactions', icon: ArrowUpDown },
        { title: 'Accounts', href: '/accounts', icon: Wallet },
        {
            title: 'Notifications',
            href: '/notifications',
            icon: Bell,
            badge: (unreadNotifications ?? 0) > 0 ? unreadNotifications : undefined,
        },
    ];

    const planningItems: NavItem[] = [
        { title: 'Budgets', href: '/budgets', icon: PieChart },
        { title: 'Goals', href: '/goals', icon: Target },
        { title: 'Recurring', href: '/recurring-transactions', icon: Repeat },
        { title: 'Bill Reminders', href: '/reminders', icon: CalendarClock },
        { title: 'Categories', href: '/categories', icon: Folder },
    ];

    const analysisItems: NavItem[] = [
        { title: 'Reports', href: '/reports', icon: BarChart3 },
        { title: 'Insights', href: '/insights', icon: TrendingUp },
        { title: 'Cash Flow', href: '/cash-flow', icon: LineChart },
        { title: 'Net Worth', href: '/net-worth', icon: Landmark },
    ];

    const otherItems: NavItem[] = [{ title: 'Settings', href: '/settings', icon: Settings }];

    const groups: { label: string; items: NavItem[] }[] = [
        { label: 'Overview', items: overviewItems },
        { label: 'Plan', items: planningItems },
        { label: 'Analyze', items: analysisItems },
        { label: 'Others', items: otherItems },
    ];

    return (
        <Sidebar collapsible="icon" variant="sidebar" className="border-r border-sidebar-border">
            <SidebarHeader className="p-3">
                <SidebarMenu>
                    <SidebarMenuItem className="flex items-center gap-1">
                        <SidebarMenuButton size="lg" asChild className="flex-1">
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                        <AppearanceToggleDropdown className="group-data-[collapsible=icon]:hidden" />
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarSeparator className="mx-4 group-data-[collapsible=icon]:mx-2" />

            <SidebarContent className="gap-0 px-1 py-2">
                {groups.map((group) => (
                    <SidebarGroup key={group.label} className="py-1.5">
                        <SidebarGroupLabel className="h-6 px-3 text-[11px] font-medium uppercase tracking-[0.06em] text-muted-foreground/70">
                            {group.label}
                        </SidebarGroupLabel>
                        <NavMain items={group.items} />
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarSeparator className="mx-4 group-data-[collapsible=icon]:mx-2" />

            <SidebarFooter className="p-3">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
