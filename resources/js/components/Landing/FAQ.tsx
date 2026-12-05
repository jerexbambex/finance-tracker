import { Plus } from 'lucide-react';

const groups = [
    {
        title: 'Getting started',
        items: [
            [
                'Is Penniepal really free?',
                'Yes. Every feature is included, there is no trial clock and we never ask for a card.',
            ],
            [
                'Do I need to connect my bank?',
                'No. Penniepal never asks for a bank login. You type transactions in, import a CSV statement from your bank, or let recurring ones post on schedule.',
            ],
            [
                'Which currencies are supported?',
                'USD, EUR, GBP, NGN, CAD, AUD, INR, JPY, CNY and CHF. Each account keeps its own currency, and your total converts with rates refreshed daily.',
            ],
            [
                'Can I use it on my phone?',
                'Yes. Open Penniepal in your phone’s browser and install it to the home screen, where it opens like an app.',
            ],
        ],
    },
    {
        title: 'Your data',
        items: [
            [
                'Can I take my data with me?',
                'Export every account, transaction, budget and goal as a single file whenever you like, and restore it later. Reports also export as PDF or CSV.',
            ],
            [
                'How is my account protected?',
                'Turn on two-factor sign-in with an authenticator app, and keep the recovery codes somewhere safe.',
            ],
            [
                'What happens if I delete my account?',
                'Delete it from settings and your data goes with it.',
            ],
        ],
    },
];

export default function FAQ() {
    return (
        <section id="faq" className="scroll-mt-24">
            <div className="mx-auto grid max-w-5xl gap-10 px-5 py-16 sm:px-8 sm:py-24 lg:grid-cols-[1fr_1.5fr] lg:gap-16">
                <div>
                    <p className="text-sm text-muted-foreground">FAQ</p>
                    <h2 className="mt-2 text-4xl leading-[1.1] font-semibold tracking-[-0.03em] text-foreground">
                        Frequently asked
                        <br /> questions.
                    </h2>
                    <p className="mt-4 text-sm text-muted-foreground">
                        Get{' '}
                        <span className="font-medium text-foreground">
                            answers
                        </span>{' '}
                        to the things people ask{' '}
                        <span className="font-medium text-foreground">
                            before signing up
                        </span>
                        .
                    </p>
                </div>

                <div className="space-y-8">
                    {groups.map((group) => (
                        <div key={group.title}>
                            <h3 className="text-sm text-muted-foreground">
                                {group.title}
                            </h3>
                            <div className="mt-1 divide-y divide-border">
                                {group.items.map(([question, answer]) => (
                                    <details
                                        key={question}
                                        className="group py-1"
                                    >
                                        <summary className="flex cursor-pointer list-none items-center justify-between gap-4 rounded-md py-3 text-[0.95rem] font-medium text-foreground focus-visible:outline-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                                            {question}
                                            <Plus
                                                className="h-4 w-4 shrink-0 text-muted-foreground transition-transform duration-200 group-open:rotate-45 motion-reduce:transition-none"
                                                aria-hidden="true"
                                            />
                                        </summary>
                                        <p className="pr-8 pb-4 text-sm leading-relaxed text-muted-foreground">
                                            {answer}
                                        </p>
                                    </details>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </section>
    );
}
