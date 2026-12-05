import { Head } from '@inertiajs/react';
import { HelpCircle, Layers, Tag } from 'lucide-react';

import CookieConsent from '@/components/Landing/CookieConsent';
import CTA from '@/components/Landing/CTA';
import FAQ from '@/components/Landing/FAQ';
import Features from '@/components/Landing/Features';
import Footer from '@/components/Landing/Footer';
import Hero from '@/components/Landing/Hero';
import HowItWorks from '@/components/Landing/HowItWorks';
import { Divider } from '@/components/Landing/kit';
import Navbar from '@/components/Landing/Navbar';
import Security from '@/components/Landing/Security';
import Testimonials from '@/components/Landing/Testimonials';

export default function Welcome() {
    return (
        <>
            <Head title="Budgets, goals and bills in one ledger" />

            <div className="relative min-h-screen overflow-x-hidden bg-background font-sans text-foreground selection:bg-primary/20">
                {/* Guide rails framing the content column, as on a design canvas. */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-y-0 left-1/2 hidden w-full max-w-6xl -translate-x-1/2 border-x border-border/70 lg:block"
                />

                <Navbar />

                <main className="relative">
                    <Hero />
                    <Divider icon={Layers} />
                    <HowItWorks />
                    <Features />
                    <Security />
                    <Divider icon={HelpCircle} />
                    <Testimonials />
                    <FAQ />
                    <Divider icon={Tag} />
                    <CTA />
                </main>

                <CookieConsent />

                <div className="relative">
                    <Footer />
                </div>
            </div>
        </>
    );
}
