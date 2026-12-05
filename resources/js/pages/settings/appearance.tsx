import { Head } from '@inertiajs/react';
import { Monitor, Moon, Sun, type LucideIcon } from 'lucide-react';

import { type Appearance, useAppearance } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout, { SettingsRow } from '@/layouts/settings/layout';
import { cn } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Appearance settings',
        href: editAppearance().url,
    },
];

const THEMES: Array<{ value: Appearance; label: string; description: string; icon: LucideIcon }> = [
    { value: 'light', label: 'Light mode', description: 'A clean, bright theme.', icon: Sun },
    { value: 'dark', label: 'Dark mode', description: 'Easier on the eyes at night.', icon: Moon },
    { value: 'system', label: 'System', description: "Follows your device's setting.", icon: Monitor },
];

export default function AppearancePage() {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Appearance settings" />

            <h1 className="sr-only">Appearance Settings</h1>

            <SettingsLayout>
                <SettingsRow title="Theme" description="Saved on this device only.">
                    <div role="radiogroup" aria-label="Theme" className="space-y-1">
                        {THEMES.map(({ value, label, description, icon: Icon }) => {
                            const selected = appearance === value;
                            return (
                                <button
                                    key={value}
                                    type="button"
                                    role="radio"
                                    aria-checked={selected}
                                    onClick={() => updateAppearance(value)}
                                    className={cn(
                                        'flex w-full items-center gap-3 rounded-xl border px-3 py-2.5 text-left transition-colors',
                                        selected ? 'border-primary/40 bg-primary/5' : 'border-transparent hover:bg-muted',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'flex h-4 w-4 shrink-0 items-center justify-center rounded-full border',
                                            selected ? 'border-primary bg-primary' : 'border-border bg-card',
                                        )}
                                    >
                                        {selected && <span className="h-1.5 w-1.5 rounded-full bg-white" />}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-medium text-foreground">{label}</span>
                                        <span className="block text-xs text-muted-foreground">{description}</span>
                                    </span>
                                    <Icon className="h-4 w-4 text-muted-foreground" />
                                </button>
                            );
                        })}
                    </div>
                </SettingsRow>
            </SettingsLayout>
        </AppLayout>
    );
}
