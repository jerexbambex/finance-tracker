import { Link } from '@inertiajs/react';
import { ArrowLeft, type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

/**
 * Centered single-card form, modelled on AlignUI's transfer wizard: a ringed
 * icon over faint vertical guide lines, a centered title, then the form card.
 * Fields inside get the AlignUI input treatment from `[data-form-shell]`
 * rules in app.css, so pages keep their existing markup.
 */
export function FormShell({
    icon: Icon,
    title,
    description,
    backHref,
    backLabel = 'Back',
    width = 'default',
    children,
}: {
    icon: LucideIcon;
    title: ReactNode;
    description?: ReactNode;
    backHref: string;
    backLabel?: string;
    width?: 'default' | 'wide';
    children: ReactNode;
}) {
    return (
        <div data-form-shell className="relative flex-1 overflow-hidden px-4 pt-4 pb-12 sm:px-6">
            {/* Guide lines behind the header, fading out downwards */}
            <div
                aria-hidden
                className="pointer-events-none absolute inset-x-0 top-0 mx-auto h-64 max-w-[640px] [mask-image:linear-gradient(to_bottom,black,transparent)]"
                style={{
                    backgroundImage:
                        'repeating-linear-gradient(to right, var(--color-border) 0 1px, transparent 1px 48px)',
                }}
            />

            <div className={cn('relative mx-auto w-full', width === 'wide' ? 'max-w-[640px]' : 'max-w-[520px]')}>
                <Link
                    href={backHref}
                    className="inline-flex items-center gap-1.5 rounded-lg px-1 py-1 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
                >
                    <ArrowLeft className="h-4 w-4" />
                    {backLabel}
                </Link>

                <div className="mt-4 flex flex-col items-center text-center">
                    <span className="flex h-16 w-16 items-center justify-center rounded-full bg-gradient-to-b from-muted to-transparent">
                        <span className="flex h-12 w-12 items-center justify-center rounded-full border border-border bg-card text-muted-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)]">
                            <Icon className="h-6 w-6" />
                        </span>
                    </span>
                    <h1 className="mt-3 text-xl font-medium tracking-tight text-foreground">{title}</h1>
                    {description && <p className="mt-1 max-w-sm text-sm text-muted-foreground">{description}</p>}
                </div>

                <div className="mt-6 rounded-[20px] border border-border bg-card p-4 shadow-[0_16px_32px_-12px_rgba(14,18,27,0.10)] sm:p-5">
                    {children}
                </div>
            </div>
        </div>
    );
}

/**
 * Form footer: buttons share the width equally, with the first child (the
 * submit button in existing markup) rendered on the right.
 */
export function FormFooter({ children }: { children: ReactNode }) {
    return (
        <div className="-mx-4 mt-2 flex flex-row-reverse gap-3 border-t border-border px-4 pt-4 sm:-mx-5 sm:px-5 [&>*]:h-10 [&>*]:flex-1 [&>*]:rounded-[10px] [&>*]:text-sm [&>*]:font-medium">
            {children}
        </div>
    );
}

/** Grey band separating groups of fields, like the wizard's "PAYMENT METHOD". */
export function FormSection({ children }: { children: ReactNode }) {
    return (
        <div className="-mx-4 bg-muted px-4 py-1.5 text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase sm:-mx-5 sm:px-5">
            {children}
        </div>
    );
}
