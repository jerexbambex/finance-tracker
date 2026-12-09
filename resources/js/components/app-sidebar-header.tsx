import { Link, usePage } from '@inertiajs/react';
import { Bell, Search, Sparkles } from 'lucide-react';

import {
    assistantShortcutLabel,
    openAssistant,
} from '@/components/assistant/assistant-shortcut';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';

// Mac shows ⌘K; everyone else shows Ctrl K, matching what the global keydown
// listener in GlobalSearch actually accepts. Read once at module load rather
// than via an effect — this app is client-render only (no SSR), so
// `navigator` is always available here.
const shortcutLabel = typeof navigator !== 'undefined' && /Mac|iPod|iPhone|iPad/.test(navigator.platform) ? '⌘K' : 'Ctrl K';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { unreadNotifications } = usePage().props as { unreadNotifications?: number };
    const unread = unreadNotifications ?? 0;

    return (
        <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-3 border-b border-border bg-background/90 px-4 sm:px-6 backdrop-blur-md transition-all ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12">
            <div className="flex items-center gap-2.5 min-w-0">
                <SidebarTrigger className="-ml-1 text-muted-foreground hover:text-foreground" />
                <div className="h-4 w-px bg-border/60 hidden sm:block" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>

            <div className="flex items-center gap-2">
                <button
                    type="button"
                    onClick={() => window.dispatchEvent(new CustomEvent('open-global-search'))}
                    className="flex h-9 items-center gap-2 rounded-lg border border-border bg-card px-3 text-sm text-muted-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] transition-colors hover:bg-muted hover:text-foreground sm:w-56"
                >
                    <Search className="h-3.5 w-3.5 text-muted-foreground" />
                    <span className="hidden sm:inline">Search...</span>
                    <kbd className="ml-auto hidden sm:inline-flex h-4 items-center rounded border border-border/70 bg-muted/60 px-1 font-mono text-[9px] font-semibold text-muted-foreground">
                        {shortcutLabel}
                    </kbd>
                </button>
                <button
                    type="button"
                    onClick={() => openAssistant()}
                    aria-label="Ask the assistant"
                    title={`Ask the assistant (${assistantShortcutLabel})`}
                    className="flex h-9 items-center gap-2 rounded-lg px-2.5 text-sm font-medium text-primary transition-colors hover:bg-primary/10"
                >
                    <Sparkles className="h-[18px] w-[18px]" />
                    <span className="hidden lg:inline">Ask AI</span>
                    <kbd className="hidden lg:inline-flex h-4 items-center rounded border border-border/70 bg-muted/60 px-1 font-mono text-[9px] font-semibold text-muted-foreground">
                        {assistantShortcutLabel}
                    </kbd>
                </button>
                <Link
                    href="/notifications"
                    aria-label={unread > 0 ? `Notifications (${unread} unread)` : 'Notifications'}
                    className="relative flex h-9 w-9 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    <Bell className="h-[18px] w-[18px]" />
                    {unread > 0 && (
                        <span className="absolute top-2 right-2 h-2 w-2 rounded-full bg-rose-500 ring-2 ring-background" />
                    )}
                </Link>
            </div>
        </header>
    );
}
