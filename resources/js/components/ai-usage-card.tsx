import { Link, usePage } from '@inertiajs/react';

import { barWidth, formatShare } from '@/lib/percent';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';

type AiUsageMeter = {
    plan: string;
    free: boolean;
    /** Share of this month's AI allowance used, 0–1. */
    used_ratio: number;
    /** First day of next month in the user's timezone (YYYY-MM-DD). */
    resets_on: string;
};

/**
 * The plan's monthly AI allowance (PDF statements, assistant, insights),
 * in the sidebar footer. Shown as a share, never in dollars: the allowance
 * is what the AI costs us, not what the user pays.
 */
export function AiUsageCard() {
    const { aiUsage } = usePage<SharedData & { aiUsage: AiUsageMeter | null }>()
        .props;

    if (!aiUsage) {
        return null;
    }

    const ratio = aiUsage.used_ratio;
    const used = Math.round(ratio * 100);
    const tone = used >= 90 ? 'danger' : used >= 75 ? 'warn' : 'ok';
    const resets = new Date(`${aiUsage.resets_on}T00:00:00`).toLocaleDateString(
        undefined,
        {
            month: 'short',
            day: 'numeric',
        },
    );

    return (
        <Link
            href="/settings/billing"
            className="block rounded-xl border border-sidebar-border bg-sidebar-accent/40 p-0.5 outline-none group-data-[collapsible=icon]:hidden hover:border-sidebar-ring/40 focus-visible:ring-2 focus-visible:ring-sidebar-ring"
        >
            <p
                className={cn(
                    'px-2.5 pt-1.5 pb-1 text-xs font-semibold',
                    tone === 'ok' && 'text-primary',
                    tone === 'warn' && 'text-amber-600 dark:text-amber-400',
                    tone === 'danger' && 'text-red-600 dark:text-red-400',
                )}
            >
                AI allowance
            </p>
            <div className="space-y-2 rounded-[0.625rem] border border-sidebar-border bg-sidebar p-2.5">
                <p className="text-xs leading-snug text-muted-foreground">
                    {ratio >= 1 ? 'Used up' : `${formatShare(ratio)} used`} on{' '}
                    {aiUsage.plan} this month. Resets {resets}.
                </p>
                <div
                    role="progressbar"
                    aria-label="AI allowance used"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={used}
                    className="h-1.5 overflow-hidden rounded-full bg-[repeating-linear-gradient(-45deg,var(--color-muted)_0_3px,transparent_3px_6px)]"
                >
                    <div
                        className={cn(
                            'h-full rounded-full transition-[width]',
                            tone === 'ok' && 'bg-primary',
                            tone === 'warn' && 'bg-amber-500',
                            tone === 'danger' && 'bg-red-500',
                        )}
                        style={{
                            width: barWidth(ratio),
                        }}
                    />
                </div>
                <div className="flex justify-between text-xs text-muted-foreground tabular-nums">
                    <span>
                        <span className="font-semibold text-foreground">
                            {formatShare(ratio)}
                        </span>{' '}
                        Used
                    </span>
                    <span>
                        <span className="font-semibold text-foreground">
                            {formatShare(1 - ratio)}
                        </span>{' '}
                        Free
                    </span>
                </div>
            </div>
        </Link>
    );
}
