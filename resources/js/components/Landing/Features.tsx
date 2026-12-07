import {
    BarChart3,
    Bell,
    CalendarClock,
    FileUp,
    Lightbulb,
    LineChart,
    type LucideIcon,
    Repeat,
    Smartphone,
    Sparkles,
    Target,
} from 'lucide-react';

import { SectionHeader } from './kit';

const features: { icon: LucideIcon; title: string; body: string }[] = [
    {
        icon: Bell,
        title: 'Budget alerts',
        body: 'An email and an in-app notice once a category passes 80% of its limit.',
    },
    {
        icon: Target,
        title: 'Savings goals',
        body: 'Name a target and a date, then watch the gap close.',
    },
    {
        icon: Repeat,
        title: 'Recurring transactions',
        body: 'Salary, rent and subscriptions entered once, posted on schedule.',
    },
    {
        icon: CalendarClock,
        title: 'Bill reminders',
        body: 'A heads-up before something is due, not after it is late.',
    },
    {
        icon: LineChart,
        title: 'Net worth over time',
        body: 'A daily snapshot of everything you hold, charted across months.',
    },
    {
        icon: BarChart3,
        title: 'Reports to hand over',
        body: 'Spending by category and income against expenses, as PDF or CSV.',
    },
    {
        icon: FileUp,
        title: 'CSV import',
        body: 'Bring in a statement from your bank and skip the typing.',
    },
    {
        icon: Lightbulb,
        title: 'Spending insights',
        body: 'Plain-language notes on what changed and where a budget is under pressure.',
    },
    {
        icon: Smartphone,
        title: 'Works like an app',
        body: 'Install Penniepal on your home screen straight from the browser.',
    },
];

const TICKS = Array.from({ length: 12 }, (_, index) => index * 50);

/** The page's guide rails, carried through the dark panel with a ruler and a travelling beam. */
function Rail({ side }: { side: 'left' | 'right' }) {
    return (
        <div
            aria-hidden="true"
            className={`pointer-events-none absolute inset-y-0 hidden w-px bg-white/[0.08] lg:block ${
                side === 'left'
                    ? 'left-[calc(50%-36rem)]'
                    : 'left-[calc(50%+36rem)]'
            }`}
        >
            <div
                className={`absolute inset-y-16 flex flex-col justify-between font-mono text-[9px] text-white/20 ${
                    side === 'left' ? 'right-3' : 'left-3'
                }`}
            >
                {TICKS.map((tick) => (
                    <span key={tick} className="-rotate-90 tabular-nums">
                        {tick}
                    </span>
                ))}
            </div>
            <span
                className="absolute -left-px h-40 w-[3px] animate-[rail-beam_7s_cubic-bezier(0.4,0,0.2,1)_infinite] bg-gradient-to-b from-transparent via-primary to-transparent blur-[1px] motion-reduce:hidden"
                style={{ animationDelay: side === 'left' ? '0s' : '3.5s' }}
            />
        </div>
    );
}

export default function Features() {
    return (
        <section id="features" className="scroll-mt-24 px-2">
            {/* Neutral ink in both themes: the one inverted block on the page. */}
            <div className="relative overflow-hidden rounded-[1.75rem] bg-[#161616] py-20 ring-1 ring-black/5 sm:py-28 dark:ring-white/10">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 bg-[linear-gradient(to_right,rgba(255,255,255,0.04)_1px,transparent_1px),linear-gradient(to_bottom,rgba(255,255,255,0.04)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_top,black,transparent_70%)] bg-[size:48px_48px]"
                />
                <Rail side="left" />
                <Rail side="right" />

                <div className="relative mx-auto max-w-5xl px-5 sm:px-8">
                    <SectionHeader
                        tone="dark"
                        icon={Sparkles}
                        badge="Everything included"
                        title="What's inside Penniepal?"
                        subtitle={
                            <>
                                Nine tools that read from <b>one ledger</b>, so
                                every number <b>explains the others</b>.
                            </>
                        }
                    />

                    <ul className="mt-14 grid grid-cols-2 border-t border-l border-white/[0.07] lg:grid-cols-3">
                        {features.map(({ icon: Icon, title, body }) => (
                            <li
                                key={title}
                                className="group relative flex flex-col items-center border-r border-b border-white/[0.07] px-3 py-6 text-center last:col-span-2 sm:px-6 sm:py-8 lg:last:col-span-1"
                            >
                                <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-white/[0.04] ring-1 ring-white/10 transition duration-300 group-hover:-translate-y-0.5 group-hover:bg-primary/15 group-hover:ring-primary/40 motion-reduce:transform-none">
                                    <Icon
                                        className="h-4 w-4 text-primary"
                                        aria-hidden="true"
                                    />
                                </span>
                                <h3 className="mt-4 text-sm font-medium text-white">
                                    {title}
                                </h3>
                                <p className="mt-1.5 max-w-56 text-xs leading-relaxed text-white/60 sm:text-[0.8125rem]">
                                    {body}
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>
        </section>
    );
}
