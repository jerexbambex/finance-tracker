import {
    Check,
    ChevronsRight,
    CreditCard,
    Landmark,
    Rocket,
    Wallet,
} from 'lucide-react';
import { type ReactNode, useState } from 'react';

import { SectionHeader, Window } from './kit';
import { useInViewOnce } from './motion';

interface Step {
    title: string;
    chip: string;
    short: string;
    body: string;
    file: string;
    preview: ReactNode;
}

function Field({
    label,
    value,
    align = 'left',
}: {
    label: string;
    value: string;
    align?: 'left' | 'right';
}) {
    return (
        <div>
            <p className="text-xs font-medium text-foreground">{label}</p>
            <p
                className={`mt-1 flex h-9 items-center rounded-lg border border-border bg-background px-3 text-sm text-foreground ${align === 'right' ? 'justify-end tabular-nums' : ''}`}
            >
                {value}
            </p>
        </div>
    );
}

const steps: Step[] = [
    {
        chip: 'Add your accounts',
        short: 'Accounts',
        title: 'Add your accounts',
        body: 'Bank, cash, savings, cards. Give each one a name, a currency and its current balance.',
        file: 'Accounts / New account',
        preview: (
            <div className="space-y-3">
                <Field label="Name" value="Main checking" />
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Currency" value="USD" />
                    <Field label="Balance" value="$1,805.00" align="right" />
                </div>
                <div className="flex items-center gap-3 rounded-lg border border-border px-3 py-2.5">
                    <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-chart-2/15 text-chart-2">
                        <Landmark className="h-4 w-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="text-sm text-foreground">Main checking</p>
                        <p className="text-xs text-muted-foreground">
                            Bank account, USD
                        </p>
                    </div>
                    <p className="text-sm font-medium text-foreground tabular-nums">
                        $1,805.00
                    </p>
                </div>
            </div>
        ),
    },
    {
        chip: 'Record what moves',
        short: 'Transactions',
        title: 'Record what moves',
        body: 'Type transactions in as they happen, upload a statement from your bank, or set recurring ones to post on their own.',
        file: 'Transactions',
        preview: (
            <ul className="divide-y divide-border/70">
                {[
                    ['Groceries', 'Today, Food & dining', '−$62.00'],
                    ['Phone bill', 'Recurring, monthly', '−$25.00'],
                    ['Salary', 'Recurring, monthly', '+$3,200.00'],
                ].map(([label, meta, amount]) => (
                    <li key={label} className="flex items-center gap-3 py-2.5">
                        <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                            <CreditCard className="h-4 w-4" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="text-sm text-foreground">{label}</p>
                            <p className="text-xs text-muted-foreground">
                                {meta}
                            </p>
                        </div>
                        <p
                            className={`text-sm font-medium tabular-nums ${amount.startsWith('+') ? 'text-primary' : 'text-foreground'}`}
                        >
                            {amount}
                        </p>
                    </li>
                ))}
            </ul>
        ),
    },
    {
        chip: 'Set limits and targets',
        short: 'Limits',
        title: 'Set limits and targets',
        body: 'Give each category a monthly budget and each goal an amount. Penniepal tracks both against what you actually spend.',
        file: 'Budgets',
        preview: (
            <div className="space-y-4">
                {[
                    [
                        'Food & dining',
                        '$125.60 left of $400.00',
                        69,
                        'bg-chart-1',
                    ],
                    ['Transport', '$54.00 left of $150.00', 64, 'bg-chart-2'],
                    [
                        'Emergency fund',
                        '$2,100 of $5,000 saved',
                        42,
                        'bg-chart-4',
                    ],
                ].map(([label, meta, percent, color]) => (
                    <div key={label as string}>
                        <div className="flex items-baseline justify-between gap-3">
                            <p className="text-sm text-foreground">{label}</p>
                            <p className="text-xs text-muted-foreground tabular-nums">
                                {meta}
                            </p>
                        </div>
                        <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
                            <div
                                className={`h-full animate-in rounded-full duration-700 fill-mode-both slide-in-from-left motion-reduce:animate-none ${color}`}
                                style={{ width: `${percent}%` }}
                            />
                        </div>
                    </div>
                ))}
            </div>
        ),
    },
];

export default function HowItWorks() {
    const [active, setActive] = useState(0);
    const [paused, setPaused] = useState(false);
    const [tourRef, seen] = useInViewOnce<HTMLDivElement>();
    const step = steps[active];

    return (
        <section id="getting-started" className="scroll-mt-24">
            <div className="mx-auto max-w-5xl px-5 py-16 sm:px-8 sm:py-24">
                <SectionHeader
                    icon={Rocket}
                    badge="Getting started"
                    title={
                        <>
                            Set up in an evening.
                            <br className="hidden sm:block" /> Useful from the
                            first entry.
                        </>
                    }
                    subtitle={
                        <>
                            There is <b>nothing to connect</b> and nothing to
                            configure. Start with <b>one account</b> and build
                            from there.
                        </>
                    }
                />

                <div
                    ref={tourRef}
                    className="mt-12"
                    onMouseEnter={() => setPaused(true)}
                    onMouseLeave={() => setPaused(false)}
                    onFocusCapture={() => setPaused(true)}
                    onBlurCapture={() => setPaused(false)}
                >
                    <ol className="flex flex-wrap items-center justify-center gap-1.5">
                        {steps.map((item, index) => {
                            const done = index < active;
                            const current = index === active;
                            return (
                                <li
                                    key={item.chip}
                                    className="flex items-center gap-1.5"
                                >
                                    {index > 0 && (
                                        <ChevronsRight
                                            className="hidden h-3.5 w-3.5 text-muted-foreground/50 sm:block"
                                            aria-hidden="true"
                                        />
                                    )}
                                    <button
                                        type="button"
                                        aria-current={
                                            current ? 'step' : undefined
                                        }
                                        onClick={() => setActive(index)}
                                        className={`relative inline-flex h-9 items-center gap-1.5 overflow-hidden rounded-xl border px-2.5 text-[0.8125rem] transition focus-visible:outline-2 focus-visible:outline-ring sm:gap-2 sm:px-3 sm:text-sm ${
                                            current
                                                ? 'border-border bg-card font-medium text-foreground shadow-sm'
                                                : 'border-transparent bg-muted text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        <span
                                            className={`flex h-4 w-4 items-center justify-center rounded-full border text-[10px] ${
                                                done || current
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-muted-foreground/40'
                                            }`}
                                        >
                                            {done ? (
                                                <Check
                                                    className="h-2.5 w-2.5"
                                                    strokeWidth={3}
                                                    aria-hidden="true"
                                                />
                                            ) : current ? (
                                                index + 1
                                            ) : null}
                                        </span>
                                        <span className="sm:hidden">
                                            {item.short}
                                        </span>
                                        <span className="hidden sm:inline">
                                            {item.chip}
                                        </span>
                                        {current && (
                                            <span
                                                key={active}
                                                aria-hidden="true"
                                                onAnimationEnd={() =>
                                                    setActive(
                                                        (active + 1) %
                                                            steps.length,
                                                    )
                                                }
                                                style={{
                                                    animationPlayState:
                                                        paused || !seen
                                                            ? 'paused'
                                                            : 'running',
                                                }}
                                                className="absolute inset-x-0 bottom-0 h-0.5 origin-left animate-[step-progress_6s_linear_forwards] bg-primary motion-reduce:hidden motion-reduce:animate-none"
                                            />
                                        )}
                                    </button>
                                </li>
                            );
                        })}
                    </ol>

                    <Window
                        className="mx-auto mt-6 max-w-4xl"
                        toolbar={
                            <span className="inline-flex h-7 items-center gap-1.5 px-1 text-muted-foreground">
                                <Wallet
                                    className="h-3 w-3 text-primary"
                                    aria-hidden="true"
                                />
                                Penniepal
                                <span className="text-muted-foreground/40">
                                    /
                                </span>
                                <span className="text-foreground">
                                    {step.file}
                                </span>
                            </span>
                        }
                    >
                        <div
                            key={active}
                            className="grid md:grid-cols-[1fr_1.1fr]"
                            aria-live="polite"
                        >
                            <div className="flex flex-col justify-center border-b border-border px-6 py-8 md:border-r md:border-b-0 md:px-10">
                                <span className="font-mono text-xs text-muted-foreground">
                                    Step {active + 1} of {steps.length}
                                </span>
                                <h3 className="mt-2 animate-in text-2xl font-semibold tracking-[-0.02em] text-foreground duration-300 fade-in slide-in-from-bottom-1 motion-reduce:animate-none">
                                    {step.title}
                                </h3>
                                <p className="mt-3 animate-in text-[0.95rem] leading-relaxed text-muted-foreground duration-500 fade-in motion-reduce:animate-none">
                                    {step.body}
                                </p>
                            </div>
                            <div className="bg-[radial-gradient(var(--border)_1px,transparent_1px)] [background-size:16px_16px] px-6 py-8 md:px-10">
                                <div className="animate-in rounded-xl border border-border bg-card p-5 shadow-sm duration-300 fade-in zoom-in-[0.98] motion-reduce:animate-none">
                                    {step.preview}
                                </div>
                            </div>
                        </div>
                    </Window>
                </div>
            </div>
        </section>
    );
}
