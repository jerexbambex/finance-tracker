import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ChevronRight,
    Menu,
    ShieldCheck,
    Smartphone,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

import AppLogoIcon from '@/components/app-logo-icon';
import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { type SharedData } from '@/types';

import { useActiveSection } from './motion';

// In page order, so the active-section highlight follows the scroll.
const links = [
    { href: '/#getting-started', label: 'Getting started' },
    { href: '/#features', label: 'Features' },
    { href: '/#privacy', label: 'Privacy' },
    { href: '/#faq', label: 'FAQ' },
    { href: '/#pricing', label: 'Pricing' },
];

export default function Navbar() {
    const { auth, canRegister = true } = usePage<
        SharedData & { canRegister?: boolean }
    >().props;
    const user = auth?.user;
    const [scrolled, setScrolled] = useState(false);
    const [open, setOpen] = useState(false);
    const active = useActiveSection(
        links.map((link) => link.href.replace('/#', '')),
    );

    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 24);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    return (
        <header className="fixed inset-x-0 top-0 z-50">
            {/* Announcement strip: folds away once the page scrolls. */}
            <div
                className={`grid bg-[#161616] text-white transition-[grid-template-rows] duration-300 motion-reduce:transition-none ${
                    scrolled ? 'grid-rows-[0fr]' : 'grid-rows-[1fr]'
                }`}
            >
                <div className="overflow-hidden">
                    <a
                        href="/#privacy"
                        tabIndex={scrolled ? -1 : 0}
                        className="group flex h-9 items-center justify-center gap-2 px-4 text-xs text-white/70 hover:text-white"
                    >
                        <ShieldCheck
                            className="h-3.5 w-3.5 text-primary"
                            aria-hidden="true"
                        />
                        <span className="truncate">
                            Penniepal never asks for your bank login.
                        </span>
                        <span className="hidden items-center gap-1 font-medium text-white sm:inline-flex">
                            See how
                            <ArrowRight
                                className="h-3 w-3 transition-transform group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </span>
                    </a>
                </div>
            </div>

            <div className="px-3 pt-3">
                <div
                    className={`mx-auto max-w-4xl rounded-2xl border bg-card/85 backdrop-blur-md transition-shadow duration-300 ${
                        scrolled || open
                            ? 'border-border shadow-[0_12px_32px_-12px_rgba(15,23,42,0.25)] dark:shadow-none'
                            : 'border-border/70 shadow-xs'
                    }`}
                >
                    <div className="flex h-13 items-center justify-between gap-4 pr-2 pl-3">
                        <Link
                            href="/"
                            className="group flex items-center gap-2 rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                        >
                            <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-[inset_0_1px_0_rgba(255,255,255,0.25)] transition-transform duration-200 group-hover:-rotate-6 motion-reduce:transform-none">
                                <AppLogoIcon className="h-3.5 w-3.5" />
                            </span>
                            <span className="text-[0.95rem] font-semibold tracking-tight text-foreground">
                                Penniepal
                            </span>
                        </Link>

                        <nav
                            aria-label="Main"
                            className="hidden items-center gap-0.5 md:flex"
                        >
                            {links.map((link) => (
                                <a
                                    key={link.href}
                                    href={link.href}
                                    aria-current={
                                        active === link.href.replace('/#', '')
                                            ? 'location'
                                            : undefined
                                    }
                                    className="rounded-lg px-2.5 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground aria-[current]:bg-muted aria-[current]:text-foreground"
                                >
                                    {link.label}
                                </a>
                            ))}
                        </nav>

                        <div className="hidden items-center gap-1.5 md:flex">
                            <AppearanceToggleDropdown />
                            {user ? (
                                <Link
                                    href="/dashboard"
                                    className="inline-flex h-8 items-center rounded-lg bg-foreground px-3 text-sm font-medium text-background transition hover:bg-foreground/85 active:scale-[0.97]"
                                >
                                    Dashboard
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/login"
                                        className="inline-flex h-8 items-center rounded-lg px-2.5 text-sm font-medium text-foreground transition-colors hover:bg-muted"
                                    >
                                        Log in
                                    </Link>
                                    {canRegister && (
                                        <Link
                                            href="/register"
                                            className="inline-flex h-8 items-center rounded-lg bg-foreground px-3 text-sm font-medium text-background transition hover:bg-foreground/85 active:scale-[0.97]"
                                        >
                                            Sign up
                                        </Link>
                                    )}
                                </>
                            )}
                        </div>

                        <button
                            type="button"
                            className="inline-flex h-9 w-9 items-center justify-center rounded-lg text-foreground hover:bg-muted md:hidden"
                            aria-expanded={open}
                            aria-controls="landing-mobile-menu"
                            aria-label={open ? 'Close menu' : 'Open menu'}
                            onClick={() => setOpen(!open)}
                        >
                            {open ? (
                                <X className="h-5 w-5" />
                            ) : (
                                <Menu className="h-5 w-5" />
                            )}
                        </button>
                    </div>

                    {open && (
                        <div
                            id="landing-mobile-menu"
                            className="border-t border-border px-3 pt-2 pb-3 md:hidden"
                        >
                            {links.map((link) => (
                                <a
                                    key={link.href}
                                    href={link.href}
                                    className="block rounded-lg px-2 py-2.5 text-sm text-foreground hover:bg-muted"
                                    onClick={() => setOpen(false)}
                                >
                                    {link.label}
                                </a>
                            ))}
                            <div className="mt-2 grid grid-cols-2 gap-2">
                                {user ? (
                                    <Link
                                        href="/dashboard"
                                        className="col-span-2 flex h-10 items-center justify-center rounded-lg bg-foreground text-sm font-medium text-background"
                                    >
                                        Open dashboard
                                    </Link>
                                ) : (
                                    <>
                                        <Link
                                            href="/login"
                                            className={`flex h-10 items-center justify-center rounded-lg border border-border text-sm font-medium text-foreground ${canRegister ? '' : 'col-span-2'}`}
                                        >
                                            Log in
                                        </Link>
                                        {canRegister && (
                                            <Link
                                                href="/register"
                                                className="flex h-10 items-center justify-center rounded-lg bg-foreground text-sm font-medium text-background"
                                            >
                                                Sign up
                                            </Link>
                                        )}
                                    </>
                                )}
                            </div>
                        </div>
                    )}
                </div>

                {/* Tray hanging under the bar; tucks away on scroll. */}
                <div
                    className={`mx-auto hidden w-fit transition-[opacity,transform] duration-300 motion-reduce:transition-none md:block ${
                        scrolled || open
                            ? 'pointer-events-none -translate-y-2 opacity-0'
                            : 'opacity-100'
                    }`}
                >
                    <a
                        href="/#faq"
                        tabIndex={scrolled ? -1 : 0}
                        className="group -mt-px flex h-8 items-center gap-2 rounded-b-xl border border-t-0 border-border/70 bg-muted/80 px-3.5 text-xs text-muted-foreground backdrop-blur-md hover:text-foreground"
                    >
                        <Smartphone
                            className="h-3.5 w-3.5 text-primary"
                            aria-hidden="true"
                        />
                        Installs on your phone, straight from the browser
                        <span className="h-3 w-px bg-border" />
                        <span className="inline-flex items-center gap-0.5 font-medium text-foreground">
                            How
                            <ChevronRight
                                className="h-3 w-3 transition-transform group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </span>
                    </a>
                </div>
            </div>
        </header>
    );
}
