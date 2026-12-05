import { Copy, Lock, Plus, Share, type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

/** Small labelled pill that sits above every section heading. */
export function Badge({
    icon: Icon,
    children,
    tone = 'light',
}: {
    icon: LucideIcon;
    children: ReactNode;
    tone?: 'light' | 'dark';
}) {
    return (
        <span
            className={`inline-flex h-7 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium ${
                tone === 'dark'
                    ? 'border-white/10 bg-white/5 text-white/80'
                    : 'border-border bg-card text-foreground shadow-xs'
            }`}
        >
            <Icon
                className={`h-3.5 w-3.5 ${tone === 'dark' ? 'text-white/50' : 'text-muted-foreground'}`}
                aria-hidden="true"
            />
            {children}
        </span>
    );
}

export function SectionHeader({
    icon,
    badge,
    title,
    subtitle,
    tone = 'light',
}: {
    icon: LucideIcon;
    badge: string;
    title: ReactNode;
    subtitle?: ReactNode;
    tone?: 'light' | 'dark';
}) {
    return (
        <div className="mx-auto flex max-w-2xl flex-col items-center text-center">
            <Badge icon={icon} tone={tone}>
                {badge}
            </Badge>
            <h2
                className={`mt-5 text-[2rem] leading-[1.1] font-semibold tracking-[-0.03em] text-balance sm:text-5xl sm:leading-[1.1] ${
                    tone === 'dark' ? 'text-white' : 'text-foreground'
                }`}
            >
                {title}
            </h2>
            {subtitle && (
                <p
                    className={`mt-4 max-w-lg text-base leading-relaxed ${tone === 'dark' ? 'text-white/55 [&_b]:text-white/85' : 'text-muted-foreground [&_b]:text-foreground'} [&_b]:font-medium`}
                >
                    {subtitle}
                </p>
            )}
        </div>
    );
}

/** Hairline with a small tile in the middle, used between sections. */
export function Divider({ icon: Icon }: { icon: LucideIcon }) {
    return (
        <div
            aria-hidden="true"
            className="mx-auto flex max-w-sm items-center gap-1.5 px-5 py-6"
        >
            <span className="h-1.5 w-1.5 rounded-full border border-border bg-background" />
            <span className="h-px flex-1 bg-border" />
            <span className="h-1.5 w-1.5 rounded-full border border-border bg-background" />
            <span className="mx-1 flex h-6 w-6 items-center justify-center rounded-md border border-border bg-card text-muted-foreground/70 shadow-xs">
                <Icon className="h-3 w-3" />
            </span>
            <span className="h-1.5 w-1.5 rounded-full border border-border bg-background" />
            <span className="h-px flex-1 bg-border" />
            <span className="h-1.5 w-1.5 rounded-full border border-border bg-background" />
        </div>
    );
}

/** A browser window frame around product previews. */
export function Window({
    url = 'penniepal.com',
    toolbar,
    children,
    className = '',
}: {
    url?: string;
    toolbar?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={`rounded-2xl border border-border bg-muted/70 p-1.5 shadow-[0_30px_80px_-40px_rgba(15,23,42,0.35)] dark:bg-muted/40 dark:shadow-none ${className}`}
        >
            <div className="relative flex h-8 items-center px-2.5">
                <span aria-hidden="true" className="flex gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-full bg-[#ff5f57]" />
                    <span className="h-2.5 w-2.5 rounded-full bg-[#febc2e]" />
                    <span className="h-2.5 w-2.5 rounded-full bg-[#28c840]" />
                </span>
                <span className="absolute left-1/2 flex -translate-x-1/2 items-center gap-1 text-xs text-muted-foreground">
                    <Lock className="h-3 w-3" aria-hidden="true" />
                    {url}
                </span>
                <span
                    aria-hidden="true"
                    className="ml-auto hidden items-center gap-3 text-muted-foreground/50 sm:flex"
                >
                    <Share className="h-3.5 w-3.5" />
                    <Plus className="h-3.5 w-3.5" />
                    <Copy className="h-3.5 w-3.5" />
                </span>
            </div>
            {toolbar && (
                <div className="flex h-9 items-center gap-1 overflow-x-auto px-2 text-xs">
                    {toolbar}
                </div>
            )}
            <div className="overflow-hidden rounded-xl border border-border/70 bg-card">
                {children}
            </div>
        </div>
    );
}

/** Full-bleed hairline with square nodes where it meets the content edges. */
export function GuideLine({ className = '' }: { className?: string }) {
    return (
        <div
            aria-hidden="true"
            className={`pointer-events-none absolute inset-x-0 ${className}`}
        >
            <span className="absolute top-0 left-1/2 h-px w-screen -translate-x-1/2 bg-border/80" />
            <span className="absolute -top-[3px] -left-[3px] h-[7px] w-[7px] rounded-[2px] border border-border bg-background" />
            <span className="absolute -top-[3px] -right-[3px] h-[7px] w-[7px] rounded-[2px] border border-border bg-background" />
        </div>
    );
}

const RULER_MARKS = Array.from({ length: 15 }, (_, index) => index * 50);

/** Pixel rulers along the page's guide rails, as on a design canvas. */
export function Ruler() {
    return (
        <div
            aria-hidden="true"
            className="pointer-events-none absolute inset-x-0 top-28 hidden h-[750px] [mask-image:linear-gradient(to_bottom,black_60%,transparent)] lg:block"
        >
            {(['left', 'right'] as const).map((side) => (
                <div
                    key={side}
                    className={`absolute inset-y-0 w-8 ${side === 'left' ? 'left-[calc(50%-36rem-2rem)]' : 'left-[calc(50%+36rem)]'}`}
                >
                    {RULER_MARKS.map((mark) => (
                        <span
                            key={mark}
                            className={`absolute flex items-center gap-1 font-mono text-[9px] text-muted-foreground/40 ${
                                side === 'left'
                                    ? 'right-0 flex-row'
                                    : 'left-0 flex-row-reverse'
                            }`}
                            style={{ top: mark }}
                        >
                            <span className="-rotate-90 tabular-nums">
                                {mark}
                            </span>
                            <span className="h-px w-1.5 bg-border" />
                        </span>
                    ))}
                </div>
            ))}
        </div>
    );
}
