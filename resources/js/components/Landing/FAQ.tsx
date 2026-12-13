import { Plus } from 'lucide-react';

// Privacy questions are answered by the Privacy section above, so they are not repeated here.
const questions = [
    [
        'Is Penniepal really free?',
        'Yes. Every feature is included, there is no trial clock and we never ask for a card.',
    ],
    [
        'How do my transactions get in?',
        'Type them in as they happen, upload a statement from your bank (PDF, Excel or CSV), or set up recurring ones such as salary and rent to post on schedule.',
    ],
    [
        'Which currencies are supported?',
        'USD, EUR, GBP, NGN, CAD, AUD, INR, JPY, CNY, CHF, SAR, AED and ZAR. Each account keeps its own currency, and your total converts with rates refreshed daily.',
    ],
    [
        'Will it warn me before I overspend?',
        'Yes. Once a category passes 80% of its monthly limit you get an email and an in-app notice, while there is still room to adjust.',
    ],
    [
        'Can I use it on my phone?',
        'Yes. Open Penniepal in your phone’s browser and install it to the home screen, where it opens like an app.',
    ],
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

                <div className="divide-y divide-border border-y border-border">
                    {questions.map(([question, answer], index) => (
                        <details
                            key={question}
                            open={index === 0}
                            className="group py-1"
                        >
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 rounded-md py-3.5 text-[0.95rem] font-medium text-foreground focus-visible:outline-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                                {question}
                                <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-xs transition-colors group-open:bg-foreground group-open:text-background">
                                    <Plus
                                        className="h-3.5 w-3.5 transition-transform duration-200 group-open:rotate-45 motion-reduce:transition-none"
                                        aria-hidden="true"
                                    />
                                </span>
                            </summary>
                            <p className="pr-10 pb-4 text-sm leading-relaxed text-muted-foreground">
                                {answer}
                            </p>
                        </details>
                    ))}
                </div>
            </div>
        </section>
    );
}
