import { Form, Head } from '@inertiajs/react';
import { ShieldBan, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout, { SettingsRow } from '@/layouts/settings/layout';
import { disable, enable, show } from '@/routes/two-factor';
import { type BreadcrumbItem } from '@/types';

interface TwoFactorProps {
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Two-Factor Authentication',
        href: show.url(),
    },
];

export default function TwoFactor({
    requiresConfirmation = false,
    twoFactorEnabled = false,
}: TwoFactorProps) {
    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Two-Factor Authentication" />

            <h1 className="sr-only">Two-Factor Authentication Settings</h1>

            <SettingsLayout>
                <SettingsRow
                    title="Status"
                    description="With 2FA on, signing in also asks for a code from an authenticator app on your phone."
                >
                    {twoFactorEnabled ? (
                        <span className="inline-flex items-center gap-1.5 rounded-md border border-border px-2 py-0.5 text-xs font-medium text-foreground">
                            <span className="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                            Enabled
                        </span>
                    ) : (
                        <span className="inline-flex items-center gap-1.5 rounded-md border border-border px-2 py-0.5 text-xs font-medium text-muted-foreground">
                            <span className="h-1.5 w-1.5 rounded-full bg-muted-foreground/60" />
                            Disabled
                        </span>
                    )}
                </SettingsRow>

                {twoFactorEnabled ? (
                    <>
                        <SettingsRow
                            title="Recovery codes"
                            description="Each code signs you in once if you lose your phone. Keep them somewhere safe."
                        >
                            <TwoFactorRecoveryCodes
                                recoveryCodesList={recoveryCodesList}
                                fetchRecoveryCodes={fetchRecoveryCodes}
                                errors={errors}
                            />
                        </SettingsRow>
                        <SettingsRow title="Turn off 2FA" description="Signing in will only need your password again.">
                            <Form {...disable.form()}>
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        type="submit"
                                        disabled={processing}
                                        className="h-9 rounded-[10px] border-destructive/40 px-4 text-destructive hover:bg-destructive/5 hover:text-destructive"
                                    >
                                        <ShieldBan /> Disable 2FA
                                    </Button>
                                )}
                            </Form>
                        </SettingsRow>
                    </>
                ) : (
                    <SettingsRow title="Set up" description="Scan a QR code with Google Authenticator, 1Password or similar.">
                        {hasSetupData ? (
                            <Button onClick={() => setShowSetupModal(true)} className="h-9 rounded-[10px] px-4">
                                <ShieldCheck />
                                Continue setup
                            </Button>
                        ) : (
                            <Form {...enable.form()} onSuccess={() => setShowSetupModal(true)}>
                                {({ processing }) => (
                                    <Button type="submit" disabled={processing} className="h-9 rounded-[10px] px-4">
                                        <ShieldCheck />
                                        Enable 2FA
                                    </Button>
                                )}
                            </Form>
                        )}
                    </SettingsRow>
                )}

                    <TwoFactorSetupModal
                        isOpen={showSetupModal}
                        onClose={() => setShowSetupModal(false)}
                        requiresConfirmation={requiresConfirmation}
                        twoFactorEnabled={twoFactorEnabled}
                        qrCodeSvg={qrCodeSvg}
                        manualSetupKey={manualSetupKey}
                        clearSetupData={clearSetupData}
                        fetchSetupData={fetchSetupData}
                        errors={errors}
                    />
            </SettingsLayout>
        </AppLayout>
    );
}
