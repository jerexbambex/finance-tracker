import { Link } from '@inertiajs/react';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

/**
 * Dashboard card in the AlignUI idiom: icon + title on the left, one small
 * action on the right, a hairline divider, then the body.
 */
export function Widget({
    icon: Icon,
    title,
    action,
    children,
    className,
    bodyClassName,
}: {
    icon: LucideIcon;
    title: ReactNode;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
    bodyClassName?: string;
}) {
    return (
        <section
            className={cn(
                'flex min-w-0 flex-col rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] sm:p-5',
                className,
            )}
        >
            <header className="flex min-h-8 items-center justify-between gap-3">
                <h2 className="flex min-w-0 items-center gap-2 text-base font-medium tracking-tight">
                    <Icon className="h-5 w-5 shrink-0 text-muted-foreground" />
                    <span className="truncate">{title}</span>
                </h2>
                {action}
            </header>
            <div className="mt-4 mb-4 h-px w-full bg-border" />
            <div className={cn('flex flex-1 flex-col', bodyClassName)}>
                {children}
            </div>
        </section>
    );
}

const actionClass =
    'inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-sm font-medium text-muted-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] transition-colors hover:bg-muted hover:text-foreground';

export function WidgetAction({
    href,
    children,
    icon: Icon,
}: {
    href: string;
    children: ReactNode;
    icon?: LucideIcon;
}) {
    return (
        <Link href={href} className={actionClass}>
            {Icon && <Icon className="h-4 w-4" />}
            {children}
        </Link>
    );
}

/** Segmented control: grey track, the selected option lifts onto a white pill. */
export function Segmented<T extends string>({
    options,
    value,
    onChange,
    className,
}: {
    options: { value: T; label: ReactNode }[];
    value: T;
    onChange: (value: T) => void;
    className?: string;
}) {
    return (
        <div
            className={cn('flex w-full rounded-[10px] bg-muted p-1', className)}
            role="tablist"
        >
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    role="tab"
                    aria-selected={value === option.value}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'flex h-7 flex-1 items-center justify-center gap-1 rounded-md px-2 text-sm font-medium whitespace-nowrap transition-all',
                        value === option.value
                            ? 'bg-card text-foreground shadow-[0_1px_3px_0_rgba(14,18,27,0.12),0_0_0_1px_rgba(14,18,27,0.05)]'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}

export type BadgeTone = 'green' | 'red' | 'orange' | 'blue' | 'gray';

const toneClass: Record<BadgeTone, string> = {
    green: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-400',
    red: 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-400',
    orange: 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-400',
    blue: 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-400',
    gray: 'bg-muted text-muted-foreground',
};

export function StatusBadge({
    tone,
    children,
    className,
}: {
    tone: BadgeTone;
    children: ReactNode;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex h-5 items-center rounded-md px-1.5 text-[11px] font-medium whitespace-nowrap',
                toneClass[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}

/** Round icon tile used in list rows (transactions, bills, subscriptions). */
export function RowIcon({
    icon: Icon,
    color,
}: {
    icon: LucideIcon;
    color?: string | null;
}) {
    return (
        <span
            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-card text-muted-foreground"
            style={color ? { color } : undefined}
        >
            <Icon className="h-5 w-5" />
        </span>
    );
}

export function EmptyState({
    children,
    action,
}: {
    children: ReactNode;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground">
            <p>{children}</p>
            {action}
        </div>
    );
}
