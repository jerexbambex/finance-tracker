import { Transition } from '@headlessui/react';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import PhoneNumberSettings, { type PhoneSettings } from '@/components/phone-number-settings';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout, { SettingsRow } from '@/layouts/settings/layout';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import { type BreadcrumbItem, type SharedData } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Profile settings',
        href: edit().url,
    },
];

interface CurrencyOption {
    value: string;
    label: string;
}

export default function Profile({
    mustVerifyEmail,
    status,
    currencies,
    phone,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    currencies: CurrencyOption[];
    phone: PhoneSettings;
}) {
    const { auth } = usePage<SharedData>().props;
    const [email, setEmail] = useState(auth.user.email);
    // A new email can reset the password, so changing it asks for the current one.
    const emailChanged = email.trim().toLowerCase() !== auth.user.email.toLowerCase();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Profile settings" />

            <h1 className="sr-only">Profile Settings</h1>

            <SettingsLayout>
                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                >
                    {({ processing, recentlySuccessful, errors }) => (
                        <>
                            <SettingsRow title="Full name" description="Shown on your dashboard and in emails.">
                                <Label htmlFor="name" className="sr-only">Full name</Label>
                                <Input
                                    id="name"
                                    className="h-10 rounded-[10px]"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder="Full name"
                                />
                                <InputError className="mt-2" message={errors.name} />
                            </SettingsRow>

                            <SettingsRow title="Email address" description="Used to sign in and for bill reminders.">
                                <Label htmlFor="email" className="sr-only">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    className="h-10 rounded-[10px]"
                                    defaultValue={auth.user.email}
                                    onChange={(event) => setEmail(event.target.value)}
                                    name="email"
                                    required
                                    autoComplete="username"
                                    placeholder="Email address"
                                />
                                <InputError className="mt-2" message={errors.email} />

                                {mustVerifyEmail && auth.user.email_verified_at === null && (
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        Your email address is unverified.{' '}
                                        <Link
                                            href={send()}
                                            as="button"
                                            className="font-medium text-primary hover:underline"
                                        >
                                            Resend the verification email
                                        </Link>
                                        {status === 'verification-link-sent' && (
                                            <span className="mt-1 block font-medium text-emerald-600">
                                                A new verification link has been sent to your email address.
                                            </span>
                                        )}
                                    </p>
                                )}
                            </SettingsRow>

                            {emailChanged && (
                                <SettingsRow title="Current password" description="Needed to change your email address.">
                                    <Label htmlFor="current_password" className="sr-only">Current password</Label>
                                    <Input
                                        id="current_password"
                                        type="password"
                                        className="h-10 rounded-[10px]"
                                        name="current_password"
                                        required
                                        autoComplete="current-password"
                                        placeholder="Current password"
                                    />
                                    <InputError className="mt-2" message={errors.current_password} />
                                </SettingsRow>
                            )}

                            <SettingsRow
                                title="Net worth currency"
                                description="Balances in other currencies are converted into this one on your Net Worth page."
                            >
                                <Label htmlFor="base_currency" className="sr-only">Net worth currency</Label>
                                <select
                                    id="base_currency"
                                    name="base_currency"
                                    defaultValue={auth.user.base_currency}
                                    className="flex h-10 w-full min-w-0 rounded-[10px] border border-input bg-card px-3 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    {currencies.map((currency) => (
                                        <option key={currency.value} value={currency.value}>
                                            {currency.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError className="mt-2" message={errors.base_currency} />
                            </SettingsRow>

                            <div className="grid gap-3 border-b border-border py-5 md:grid-cols-2 md:gap-8">
                                <div className="hidden md:block" />
                                <div className="flex items-center gap-3">
                                    <Button
                                        disabled={processing}
                                        data-test="update-profile-button"
                                        className="h-9 rounded-[10px] px-4"
                                    >
                                        Save changes
                                    </Button>
                                    <Transition
                                        show={recentlySuccessful}
                                        enter="transition ease-in-out"
                                        enterFrom="opacity-0"
                                        leave="transition ease-in-out"
                                        leaveTo="opacity-0"
                                    >
                                        <p className="text-sm text-muted-foreground">Saved</p>
                                    </Transition>
                                </div>
                            </div>
                        </>
                    )}
                </Form>

                <PhoneNumberSettings phone={phone} status={status} />

                <DeleteUser />
            </SettingsLayout>
        </AppLayout>
    );
}
