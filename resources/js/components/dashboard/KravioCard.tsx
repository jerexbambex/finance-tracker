import React from 'react';

import { cn } from '@/lib/utils';

interface KravioCardProps extends React.HTMLAttributes<HTMLDivElement> {
    children: React.ReactNode;
    className?: string;
    innerClassName?: string;
    noPadding?: boolean;
    pattern?: boolean;
}

export function KravioCardPattern({ className }: { className?: string }) {
    return (
        <svg
            className={cn('pointer-events-none absolute inset-0 h-full w-full opacity-[0.35] dark:opacity-[0.12]', className)}
            xmlns="http://www.w3.org/2000/svg"
            width="100%"
            height="100%"
            fill="none"
        >
            <defs>
                <pattern id="kravio-grid" width="24" height="24" patternUnits="userSpaceOnUse">
                    <path d="M24 0H0v24" fill="none" stroke="currentColor" strokeWidth="0.6" strokeDasharray="2 3" className="text-foreground/30" />
                </pattern>
                <pattern id="kravio-dots" width="20" height="20" patternUnits="userSpaceOnUse">
                    <circle cx="2" cy="2" r="0.8" fill="currentColor" className="text-foreground/20" />
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill="url(#kravio-dots)" />
        </svg>
    );
}

/**
 * Flat AlignUI-style surface: one white card with a hairline stroke and a
 * barely-there shadow. `pattern` is accepted for older call sites but no
 * longer draws the dotted backdrop.
 */
export function KravioCard({
    children,
    className,
    innerClassName,
    noPadding = false,
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    pattern = false,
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
