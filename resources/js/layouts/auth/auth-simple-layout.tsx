import { Link } from '@inertiajs/react';
import { type PropsWithChildren } from 'react';

import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';

interface AuthLayoutProps {
    name?: string;
    title?: string;
    description?: string;
}

/**
 * Shared shell for every sign-in screen, matching the app's form pages:
 * a logo bar, then a ringed mark over faint guide lines, a centred title
 * and the form card. `fin-theme` gives it the app's neutrals and font, and
 * `data-form-shell` the app's input styling.
 */
export default function AuthSimpleLayout({ children, title, description }: PropsWithChildren<AuthLayoutProps>) {
    return (
        <div className="fin-theme flex min-h-svh flex-col bg-background text-foreground">
            <header className="flex h-16 items-center px-4 sm:px-8">
                <Link href={home()} className="flex items-center gap-2.5">
                    <span className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-primary text-primary-foreground">
                        <AppLogoIcon className="h-5 w-5 fill-current" />
                    </span>
                    <span className="text-base font-medium tracking-tight">Penniepal</span>
                </Link>
            </header>

            <main data-form-shell className="relative flex flex-1 flex-col items-center px-4 pt-6 pb-12 sm:pt-12">
                {/* Guide lines behind the header, fading out downwards */}
                <div
                    aria-hidden
                    className="pointer-events-none absolute inset-x-0 top-0 mx-auto h-72 max-w-[640px] [mask-image:linear-gradient(to_bottom,black,transparent)]"
                    style={{ backgroundImage: 'repeating-linear-gradient(to right, var(--color-border) 0 1px, transparent 1px 48px)' }}
                />

                <div className="relative w-full max-w-[440px]">
                    <div className="flex flex-col items-center text-center">
                        <span className="flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-b from-muted to-transparent">
                            <span className="flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-primary shadow-[0_1px_2px_0_rgba(10,13,20,0.03)]">
                                <AppLogoIcon className="h-7 w-7 fill-current" />
                            </span>
                        </span>
                        {title && <h1 className="mt-4 text-2xl font-medium tracking-tight text-foreground">{title}</h1>}
                        {description && <p className="mt-1 max-w-sm text-sm text-muted-foreground">{description}</p>}
                    </div>

                    <div className="mt-8 rounded-[20px] border border-border bg-card p-5 shadow-[0_16px_32px_-12px_rgba(14,18,27,0.10)] sm:p-6">
                        {children}
                    </div>
                </div>
            </main>

            <footer className="px-4 pb-6 text-center text-xs text-muted-foreground sm:px-8">© {new Date().getFullYear()} Penniepal</footer>
        </div>
    );
}
