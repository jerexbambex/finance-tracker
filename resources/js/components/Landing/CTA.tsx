import { Link, usePage } from '@inertiajs/react';
import { ChevronRight, CircleCheck, Tag } from 'lucide-react';

import { type SharedData } from '@/types';

import { SectionHeader } from './kit';

const included = [
    'Unlimited accounts',
    'Budgets, goals and reminders',
    'Reports and CSV import',
    'All thirteen currencies',
];

const primaryButton =
    'group inline-flex h-11 items-center gap-2 rounded-xl bg-foreground pr-3 pl-5 text-sm font-medium text-background shadow-[inset_0_1px_0_rgba(255,255,255,0.15),0_8px_20px_-8px_rgba(0,0,0,0.5)] transition hover:bg-foreground/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.98]';

export default function CTA() {
    const { auth, canRegister = true } = usePage<
        SharedData & { canRegister?: boolean }
    >().props;
    const user = auth?.user;

    return (
        <section id="pricing" className="scroll-mt-24">
            <div className="mx-auto max-w-5xl px-5 py-16 sm:px-8 sm:py-24">
                <SectionHeader
                    icon={Tag}
                    badge="Pricing"
                    title="Free, with everything included."
                    subtitle={
                        <>
                            No trial clock and <b>no card on file</b>. Start
                            with one account today and add the rest when you
                            have a minute.
                        </>
                    }
                />

                <div className="mt-8 flex flex-wrap justify-center gap-3">
                    {user ? (
                        <Link href="/dashboard" className={primaryButton}>
                            Open dashboard
                            <ChevronRight
                                className="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </Link>
                    ) : (
                        <>
                            {canRegister && (
                                <Link
                                    href="/register"
                                    className={primaryButton}
                                >
                                    Create free account
                                    <ChevronRight
                                        className="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                        aria-hidden="true"
                                    />
                                </Link>
                            )}
                            <Link
                                href="/login"
                                className="inline-flex h-11 items-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-foreground shadow-xs transition hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.98]"
                            >
                                Log in
                            </Link>
                        </>
                    )}
                </div>

                <ul className="mt-8 flex flex-wrap justify-center gap-x-6 gap-y-2">
                    {included.map((item) => (
                        <li
                            key={item}
                            className="inline-flex items-center gap-1.5 text-sm text-foreground"
                        >
                            <CircleCheck
                                className="h-4 w-4 text-primary"
                                aria-hidden="true"
                            />
                            {item}
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
