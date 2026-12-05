import { Link } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

const groups = [
    {
        title: 'Product',
        links: [
            { href: '/#getting-started', label: 'Getting started' },
            { href: '/#features', label: 'Features' },
            { href: '/#pricing', label: 'Pricing' },
            { href: '/#faq', label: 'FAQ' },
        ],
    },
    {
        title: 'Account',
        links: [
            { href: '/login', label: 'Log in', inertia: true },
            { href: '/register', label: 'Create account', inertia: true },
        ],
    },
    {
        title: 'Trust',
        links: [
            { href: '/#privacy', label: 'Privacy' },
            { href: '/privacy-policy', label: 'Privacy policy', inertia: true },
            { href: '/status', label: 'Service status', inertia: true },
        ],
    },
];

export default function Footer() {
    return (
        <footer className="border-t border-border">
            <div className="mx-auto max-w-5xl px-5 pt-16 pb-10 sm:px-8">
                <div className="flex flex-col items-center text-center">
                    <Link
                        href="/"
                        aria-label="Penniepal home"
                        className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-[inset_0_1px_0_rgba(255,255,255,0.25),0_6px_16px_-6px_var(--primary)] transition-transform hover:-rotate-6 motion-reduce:transform-none"
                    >
                        <AppLogoIcon className="h-5 w-5" />
                    </Link>
                    <p className="mt-5 text-xl font-semibold tracking-[-0.02em] text-foreground">
                        See where your money went.
                        <br />
                        <span className="text-muted-foreground">
                            Decide where it goes next.
                        </span>
                    </p>
                </div>

                <nav
                    aria-label="Footer"
                    className="mt-12 grid grid-cols-2 border-t border-border sm:grid-cols-3"
                >
                    {groups.map((group, index) => (
                        <div
                            key={group.title}
                            className={`px-4 pt-8 sm:px-6 ${index > 0 ? 'sm:border-l sm:border-border' : ''}`}
                        >
                            <h2 className="text-sm font-medium text-foreground">
                                {group.title}
                            </h2>
                            <ul className="mt-4 space-y-3">
                                {group.links.map((link) => (
                                    <li key={link.href}>
                                        {'inertia' in link ? (
                                            <Link
                                                href={link.href}
                                                className="text-sm text-muted-foreground transition-colors hover:text-foreground"
                                            >
                                                {link.label}
                                            </Link>
                                        ) : (
                                            <a
                                                href={link.href}
                                                className="text-sm text-muted-foreground transition-colors hover:text-foreground"
                                            >
                                                {link.label}
                                            </a>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </nav>

                <p className="mt-14 text-center text-xs text-muted-foreground">
                    © {new Date().getFullYear()} Penniepal
                </p>
            </div>
        </footer>
    );
}
