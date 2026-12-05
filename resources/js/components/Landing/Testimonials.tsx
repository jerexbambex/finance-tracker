import { usePage } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';

import { SectionHeader } from './kit';

interface Testimonial {
    name: string;
    content: string;
    rating: number;
}

export default function Testimonials() {
    const { testimonials = [] } = usePage<{ testimonials?: Testimonial[] }>()
        .props;

    // Only real, approved testimonials are shown; with none yet, the section stays out of the page.
    if (testimonials.length === 0) {
        return null;
    }

    return (
        <section id="testimonials" className="scroll-mt-24">
            <div className="mx-auto max-w-5xl px-5 py-16 sm:px-8 sm:py-24">
                <SectionHeader
                    icon={MessageCircle}
                    badge="Testimonials"
                    title="From people who use it"
                />

                <div className="mt-12 grid gap-3 md:grid-cols-3">
                    {testimonials.map((testimonial, index) => (
                        <figure
                            key={`${testimonial.name}-${index}`}
                            className="rounded-2xl border border-border bg-card p-6 shadow-xs"
                        >
                            <blockquote className="text-base leading-relaxed text-pretty text-foreground">
                                “{testimonial.content}”
                            </blockquote>
                            <figcaption className="mt-5 text-sm text-muted-foreground">
                                {testimonial.name}
                                <span className="sr-only">
                                    , rated {testimonial.rating} out of 5
                                </span>
                            </figcaption>
                        </figure>
                    ))}
                </div>
            </div>
        </section>
    );
}
