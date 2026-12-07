import { Link } from '@inertiajs/react';
import { ChevronRight, CreditCard, Database, Lock, Palette, ShieldCheck, User, type LucideIcon } from 'lucide-react';
import { type PropsWithChildren, type ReactNode } from 'react';

import { PageTitle } from '@/components/page-title';
import { useActiveUrl } from '@/hooks/use-active-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { show } from '@/routes/two-factor';
import { edit as editPassword } from '@/routes/user-password';
import { type NavItem } from '@/types';

const sidebarNavItems: Array<{ title: string; description: string; href: NavItem['href']; icon: LucideIcon }> = [
    {
        title: 'Profile',
        description: 'Your name, email and the currency your totals use.',
        href: edit(),
        icon: User,
    },
    {
        title: 'Password',
        description: 'Keep your account behind a long, unique password.',
        href: editPassword(),
        icon: Lock,
    },
    {
        title: 'Two-factor auth',
        description: 'Add a second step when you sign in.',
        href: show(),
        icon: ShieldCheck,
    },
    {
        title: 'Appearance',
        description: 'Choose how Penniepal looks on this device.',
        href: editAppearance(),
        icon: Palette,
    },
    {
        title: 'Plan & billing',
        description: 'Your plan, what you’ve used this month, and payments.',
        href: '/settings/billing',
        icon: CreditCard,
    },
    {
        title: 'Data Management',
        description: 'Download a full backup or restore one.',
        href: '/settings/data-management',
        icon: Database,
    },
];

/**
 * AlignUI settings shell: a secondary column of categories, then the active
 * category's title and its content as label/value rows (see SettingsRow).
 */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const { urlIsActive } = useActiveUrl();

    if (typeof window === 'undefined') {
        return null;
    }

    const current = sidebarNavItems.find((item) => urlIsActive(item.href)) ?? sidebarNavItems[0];

    return (
        <div className="flex flex-1 flex-col lg:flex-row">
            <aside className="shrink-0 border-b border-border px-4 pt-4 pb-3 sm:px-6 lg:w-[264px] lg:border-r lg:border-b-0 lg:px-5 lg:py-5">
                <div className="hidden lg:block">
                    <h2 className="text-lg font-medium tracking-tight text-foreground">Settings</h2>
                    <p className="text-sm text-muted-foreground">Choose between categories.</p>
                    <div className="my-5 h-px bg-border" />
                </div>
                <nav className="-mx-1 flex gap-1 overflow-x-auto px-1 lg:mx-0 lg:flex-col lg:px-0" aria-label="Settings">
                    {sidebarNavItems.map((item, index) => {
                        const active = urlIsActive(item.href);
                        const Icon = item.icon;
                        return (
                            <Link
                                key={`${toUrl(item.href)}-${index}`}
                                href={item.href}
                                className={cn(
                                    'group flex h-9 shrink-0 items-center gap-2 rounded-lg px-3 text-sm font-medium whitespace-nowrap transition-colors',
                                    active
                                        ? 'bg-muted text-foreground'
                                        : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                                )}
                            >
                                <Icon className={cn('h-[18px] w-[18px] shrink-0', active ? 'text-primary' : 'text-muted-foreground')} />
                                <span className="flex-1">{item.title}</span>
                                {active && <ChevronRight className="hidden h-4 w-4 text-muted-foreground lg:block" />}
                            </Link>
                        );
                    })}
                </nav>
            </aside>

            <div className="min-w-0 flex-1 px-4 py-5 sm:px-6 lg:px-8">
                <div className="mx-auto w-full max-w-[880px]">
                    <div className="border-b border-border pb-5">
                        <PageTitle icon={current.icon} title={current.title}>
                            {current.description}
                        </PageTitle>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}

/**
 * One settings row: what it is on the left, the value or control on the
 * right. Stacks on small screens.
 */
export function SettingsRow({
    title,
    description,
    children,
    className,
}: {
    title: ReactNode;
    description?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('grid gap-3 border-b border-border py-5 last:border-b-0 md:grid-cols-2 md:gap-8', className)}>
            <div>
                <div className="text-sm font-medium text-foreground">{title}</div>
                {description && <p className="mt-1 text-xs text-muted-foreground">{description}</p>}
            </div>
            <div className="min-w-0">{children}</div>
        </div>
    );
}
