import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

/**
 * AlignUI-style page title: the page's icon in a ringed circle, a medium
 * weight title and a one-line description. Pages keep their own action
 * buttons beside it.
 */
export function PageTitle({
    icon: Icon,
    title,
    children,
    className,
}: {
    icon?: LucideIcon;
    title: ReactNode;
    children?: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex min-w-0 items-center gap-3.5', className)}>
            {Icon && (
                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border border-border bg-card text-muted-foreground">
                    <Icon className="h-6 w-6" />
                </span>
            )}
            <div className="min-w-0">
                <h1 className="truncate text-lg font-medium tracking-tight text-foreground">{title}</h1>
                {children && <p className="text-sm text-muted-foreground">{children}</p>}
            </div>
        </div>
    );
}
