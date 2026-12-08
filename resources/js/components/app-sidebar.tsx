import { Link, usePage } from '@inertiajs/react';
import {
    ArrowUpDown,
    BarChart3,
    Bell,
    CalendarClock,
    Folder,
    Landmark,
    LayoutGrid,
    LineChart,
    MessageCircle,
    PieChart,
    Repeat,
    Settings,
    Target,
    TrendingUp,
    Wallet,
} from 'lucide-react';

import { AiUsageCard } from '@/components/ai-usage-card';
import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { type NavItem } from '@/types';

import AppLogo from './app-logo';

export function AppSidebar() {
    const { unreadNotifications } = usePage().props as {
        unreadNotifications?: number;
    };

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
            badge:
                (unreadNotifications ?? 0) > 0
                    ? unreadNotifications
                    : undefined,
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

    const otherItems: NavItem[] = [
        { title: 'Settings', href: '/settings', icon: Settings },
    ];

    const groups: { label: string; items: NavItem[] }[] = [
        { label: 'Overview', items: overviewItems },
        { label: 'Plan', items: planningItems },
        { label: 'Analyze', items: analysisItems },
        { label: 'Others', items: otherItems },
    ];

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            className="border-r border-sidebar-border"
        >
            {/* Same height as the page header (h-14, h-12 collapsed) so the line under it runs straight across. */}
            <SidebarHeader className="h-14 justify-center border-b border-sidebar-border px-3 py-0 group-data-[collapsible=icon]:h-12 group-data-[collapsible=icon]:px-2">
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

            <SidebarContent className="gap-0 px-1 py-2">
                {groups.map((group) => (
                    <SidebarGroup key={group.label} className="py-1.5">
                        <SidebarGroupLabel className="h-6 px-3 text-[11px] font-medium tracking-[0.06em] text-muted-foreground/70 uppercase">
                            {group.label}
                        </SidebarGroupLabel>
                        <NavMain items={group.items} />
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarSeparator className="mx-4 group-data-[collapsible=icon]:mx-2" />

            <SidebarFooter className="gap-3 p-3">
                <AiUsageCard />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
