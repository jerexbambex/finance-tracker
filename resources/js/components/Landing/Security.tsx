import { Link } from '@inertiajs/react';
import {
    DownloadCloud,
    KeyRound,
    Landmark,
    Lock,
    type LucideIcon,
    Trash2,
} from 'lucide-react';

import { SectionHeader } from './kit';

const facts: { icon: LucideIcon; title: string; body: string }[] = [
    {
        icon: Landmark,
        title: 'No bank login, ever',
        body: 'Penniepal does not connect to your bank. You enter or import your own records, so there are no banking credentials to lose.',
    },
    {
        icon: KeyRound,
        title: 'Two-factor sign-in',
        body: 'Add an authenticator app and keep recovery codes for the day you lose your phone.',
    },
    {
        icon: DownloadCloud,
        title: 'Take everything with you',
        body: 'Export every account, transaction, budget and goal as one file, and restore it later.',
    },
    {
        icon: Trash2,
        title: 'Leave whenever you want',
        body: 'Delete your account from settings and your data goes with it.',
    },
];

export default function Security() {
    return (
        <section id="privacy" className="scroll-mt-24">
            <div className="mx-auto max-w-5xl px-5 py-16 sm:px-8 sm:py-24">
                <SectionHeader
                    icon={Lock}
                    badge="Privacy"
                    title="Your records stay yours."
                    subtitle={
                        <>
                            Built so that <b>you hold the data</b> and{' '}
                            <b>you decide</b> where it goes.
                        </>
                    }
                />

                <ul className="mt-12 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {facts.map(({ icon: Icon, title, body }) => (
                        <li
                            key={title}
                            className="group grid grid-cols-[1.75rem_1fr] gap-x-3 rounded-2xl border border-border bg-card px-4 py-4 text-left shadow-[0_12px_30px_-18px_rgba(15,23,42,0.25)] transition duration-300 hover:-translate-y-1 hover:shadow-[0_20px_40px_-20px_rgba(15,23,42,0.35)] motion-reduce:transform-none sm:flex sm:flex-col sm:items-center sm:px-5 sm:py-7 sm:text-center dark:shadow-none"
                        >
                            <Icon
                                className="row-span-2 mt-0.5 h-6 w-6 text-muted-foreground/60 transition-colors duration-300 group-hover:text-primary sm:h-8 sm:w-8 sm:text-muted-foreground/50"
                                strokeWidth={1.5}
                                aria-hidden="true"
                            />
                            <h3 className="text-sm font-medium text-foreground sm:mt-4">
                                {title}
                            </h3>
                            <p className="mt-1 text-[0.8125rem] leading-relaxed text-muted-foreground sm:mt-1.5">
                                {body}
                            </p>
                        </li>
                    ))}
                </ul>

                <p className="mt-6 text-center text-xs text-muted-foreground">
                    The details are in the{' '}
                    <Link
                        href="/privacy-policy"
                        className="text-foreground underline decoration-border underline-offset-4 hover:decoration-foreground"
                    >
                        privacy policy
                    </Link>
                    .
                </p>
            </div>
        </section>
    );
}
