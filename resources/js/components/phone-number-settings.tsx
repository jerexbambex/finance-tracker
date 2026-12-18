import { Form } from '@inertiajs/react';
import { useState } from 'react';

import PhoneController from '@/actions/App/Http/Controllers/Settings/PhoneController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SettingsRow } from '@/layouts/settings/layout';

export interface PhoneSettings {
    /** The account's verified number, in E.164. */
    number: string | null;
    /** A number texted a code that hasn't come back yet. */
    pending: string | null;
    /** Whether the server can text codes. */
    canAdd: boolean;
}

/**
 * The profile page's phone number: a second way to log in. A new number is
 * texted a 6-digit code and added once the code is entered here.
 */
export default function PhoneNumberSettings({
    phone,
    status,
}: {
    phone: PhoneSettings;
    status?: string;
}) {
    const [value, setValue] = useState(phone.number ?? '');
    const [removing, setRemoving] = useState(false);
    // Swapping the number that logs in takes the password, as changing the email does.
    const replacing =
        phone.number !== null &&
        value.trim() !== '' &&
        value.trim() !== phone.number;

    if (!phone.canAdd && phone.number === null) {
        return null;
    }

    return (
        <>
            <SettingsRow
                title="Phone number"
                description="Log in with it instead of your email. We text a code to check it's yours."
            >
                {phone.canAdd && (
                    <Form
                        {...PhoneController.store.form()}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing, errors }) => (
                            <div className="grid gap-3">
                                <div>
                                    <Label htmlFor="phone" className="sr-only">
                                        Phone number
                                    </Label>
                                    <Input
                                        id="phone"
                                        type="tel"
                                        inputMode="tel"
                                        className="h-10 rounded-[10px]"
                                        name="phone"
                                        value={value}
                                        onChange={(event) =>
                                            setValue(event.target.value)
                                        }
                                        required
                                        autoComplete="tel"
                                        placeholder="0803 123 4567"
                                    />
                                    <InputError
                                        className="mt-2"
                                        message={errors.phone}
                                    />
                                </div>

                                {replacing && (
                                    <div>
                                        <Label
                                            htmlFor="phone_current_password"
                                            className="sr-only"
                                        >
                                            Current password
                                        </Label>
                                        <Input
                                            id="phone_current_password"
                                            type="password"
                                            className="h-10 rounded-[10px]"
                                            name="current_password"
                                            required
                                            autoComplete="current-password"
                                            placeholder="Current password"
                                        />
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Needed to change your phone number.
                                        </p>
                                        <InputError
                                            className="mt-2"
                                            message={errors.current_password}
                                        />
                                    </div>
                                )}

                                {(phone.number === null || replacing) && (
                                    <div>
                                        <Button
                                            disabled={processing}
                                            variant="outline"
                                            className="h-9 rounded-[10px] px-4"
                                            data-test="send-phone-code-button"
                                        >
                                            {phone.pending
                                                ? 'Send a new code'
                                                : 'Send code'}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}
                    </Form>
                )}

                {!phone.canAdd && phone.number !== null && (
                    <p className="text-sm text-foreground">{phone.number}</p>
                )}

                {status === 'phone-added' && (
                    <p className="mt-2 text-sm font-medium text-emerald-600">
                        Phone number added. You can use it to log in.
                    </p>
                )}
                {status === 'phone-removed' && (
                    <p className="mt-2 text-sm font-medium text-emerald-600">
                        Phone number removed.
                    </p>
                )}
            </SettingsRow>

            {phone.pending && (
                <SettingsRow
                    title="Code"
                    description={`Enter the 6-digit code we sent to ${phone.pending}. It expires in 10 minutes.`}
                >
                    <Form
                        {...PhoneController.verify.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                    >
                        {({ processing, errors }) => (
                            <div className="flex flex-wrap items-start gap-3">
                                <div className="min-w-0 flex-1">
                                    <Label
                                        htmlFor="phone_code"
                                        className="sr-only"
                                    >
                                        Code
                                    </Label>
                                    <Input
                                        id="phone_code"
                                        className="h-10 rounded-[10px]"
                                        name="code"
                                        required
                                        inputMode="numeric"
                                        pattern="[0-9]{6}"
                                        maxLength={6}
                                        autoComplete="one-time-code"
                                        placeholder="123456"
                                    />
                                    <InputError
                                        className="mt-2"
                                        message={errors.code}
                                    />
                                </div>
                                <Button
                                    disabled={processing}
                                    className="h-10 rounded-[10px] px-4"
                                    data-test="verify-phone-button"
                                >
                                    Verify
                                </Button>
                            </div>
                        )}
                    </Form>
                </SettingsRow>
            )}

            {phone.number !== null && (
                <SettingsRow
                    title="Remove phone number"
                    description="You'll log in with your email only."
                >
                    {removing ? (
                        <Form
                            {...PhoneController.destroy.form()}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing, errors }) => (
                                <div className="flex flex-wrap items-start gap-3">
                                    <div className="min-w-0 flex-1">
                                        <Label
                                            htmlFor="remove_phone_password"
                                            className="sr-only"
                                        >
                                            Current password
                                        </Label>
                                        <Input
                                            id="remove_phone_password"
                                            type="password"
                                            className="h-10 rounded-[10px]"
                                            name="current_password"
                                            required
                                            autoComplete="current-password"
                                            placeholder="Current password"
                                        />
                                        <InputError
                                            className="mt-2"
                                            message={errors.current_password}
                                        />
                                    </div>
                                    <Button
                                        disabled={processing}
                                        variant="destructive"
                                        className="h-10 rounded-[10px] px-4"
                                    >
                                        Remove
                                    </Button>
                                </div>
                            )}
                        </Form>
                    ) : (
                        <Button
                            variant="outline"
                            className="h-9 rounded-[10px] px-4"
                            onClick={() => setRemoving(true)}
                        >
                            Remove number
                        </Button>
                    )}
                </SettingsRow>
            )}
        </>
    );
}
