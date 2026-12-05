import React from 'react';

import { cn } from '@/lib/utils';

interface KravioCardProps extends React.HTMLAttributes<HTMLDivElement> {
    children: React.ReactNode;
    className?: string;
    innerClassName?: string;
    noPadding?: boolean;
}

/**
 * Flat AlignUI-style surface: one white card with a hairline stroke and a
 * barely-there shadow.
 */
export function KravioCard({
    children,
    className,
    innerClassName,
    noPadding = false,
    ...props
}: KravioCardProps) {
    return (
        <div className={cn('relative flex flex-col items-start', className)} {...props}>
            <div
                className={cn(
                    'relative flex w-full flex-1 flex-col rounded-2xl border border-border bg-card text-card-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)]',
                    noPadding ? 'p-0' : 'p-4 sm:p-5',
                    innerClassName,
                )}
            >
                {children}
            </div>
        </div>
    );
}
