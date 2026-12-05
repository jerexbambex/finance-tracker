import { TrendingUp, TrendingDown, LucideIcon } from 'lucide-react';
import React from 'react';

import { cn } from '@/lib/utils';

import { KravioCard } from './KravioCard';

export interface KravioKPICardProps {
    title: string;
    value: React.ReactNode;
    subtitle?: React.ReactNode;
    icon: LucideIcon;
    iconColorClass?: string;
    headerRight?: React.ReactNode;
    children?: React.ReactNode;
    delta?: {
        value: string;
        isPositive: boolean;
        label?: string;
    };
    metaRight?: React.ReactNode;
    index?: number;
    className?: string;
    highlight?: 'default' | 'emerald' | 'amber' | 'rose' | 'blue';
}

/**
 * Stat tile in the AlignUI idiom: ringed icon, plain-case label, large
 * figure, and a footer with the change badge or a subtitle. `iconColorClass`
 * and `index` are kept for existing call sites; the icon now uses its text
 * colour only, on a neutral ring.
 */
export function KravioKPICard({
    title,
    value,
    subtitle,
    icon: Icon,
    iconColorClass = 'text-muted-foreground',
    headerRight,
    children,
    delta,
    metaRight,
    className,
}: KravioKPICardProps) {
    const iconText = iconColorClass
        .split(' ')
        .filter((c) => c.startsWith('text-') || c.startsWith('dark:text-'))
        .join(' ');

    return (
        <KravioCard className={cn('flex flex-col', className)} innerClassName="justify-between">
            <div>
                <div className="flex w-full items-start justify-between gap-2">
                    <span
                        className={cn(
                            'flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border',
                            iconText || 'text-muted-foreground',
                        )}
                    >
                        <Icon className="h-5 w-5" />
                    </span>
                    {headerRight}
                </div>

                <p className="mt-4 truncate text-sm text-muted-foreground">{title}</p>
                <div className="mt-1 flex items-baseline justify-between gap-2">
                    {typeof value === 'string' ? (
                        <span className="truncate text-2xl font-semibold tracking-tight text-foreground tabular-nums">
                            {value}
                        </span>
                    ) : (
                        value
                    )}
                </div>

                {children}
            </div>

            <div className="mt-4 flex w-full items-center justify-between gap-2 text-xs">
                {delta ? (
                    <div className="flex min-w-0 items-center gap-1.5">
                        <span
                            className={cn(
                                'inline-flex h-5 shrink-0 items-center gap-0.5 rounded-md px-1.5 text-[11px] font-medium',
                                delta.isPositive
                                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-400'
                                    : 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-400',
                            )}
                        >
                            {delta.isPositive ? (
                                <TrendingUp className="h-3 w-3 shrink-0" />
                            ) : (
                                <TrendingDown className="h-3 w-3 shrink-0" />
                            )}
                            {delta.value}
                        </span>
                        {delta.label && <span className="truncate text-muted-foreground">{delta.label}</span>}
                    </div>
                ) : (
                    <span className="truncate text-muted-foreground">{subtitle}</span>
                )}

                {metaRight && <div className="shrink-0 text-muted-foreground">{metaRight}</div>}
            </div>
        </KravioCard>
    );
}
