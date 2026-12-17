import { Head, router } from '@inertiajs/react';
import { Check, CheckCircle2, ExternalLink, Loader2 } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout, { SettingsRow } from '@/layouts/settings/layout';
import { formatCurrency } from '@/lib/formatCurrency';
import { barWidth, formatShare } from '@/lib/percent';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';

interface Plan {
    id: string;
    name: string;
    description: string | null;
    features: string[];
    /** Minor units (kobo, cents). */
    price_month: number;
    price_year: number;
    purchasable: boolean;
    is_free: boolean;
    is_current: boolean;
}

interface Usage {
    plan: string;
    reads_used: number;
    reads_limit: number | null;
    max_pages: number | null;
    chat_used: number;
    chat_limit: number | null;
    receipts_used: number;
    receipts_limit: number | null;
    /** Share of the plan's monthly AI allowance used (0–1); null when uncapped. */
    ai_used_ratio: number | null;
    spend_left_ratio: number | null;
    tokens: Record<
        string,
        {
            label: string;
            calls: number;
            input_tokens: number;
            output_tokens: number;
        }
    >;
}

const compact = new Intl.NumberFormat(undefined, {
    notation: 'compact',
    maximumFractionDigits: 1,
});

interface Props {
    currency: string;
    plans: Plan[];
    usage: Usage;
    subscription: { cancelled: boolean; ends_at: string | null } | null;
    billingAvailable: boolean;
    // Set by Penniepal from the admin panel; overrides any subscription, so
    // buying a plan meanwhile would change nothing.
    assignedPlan: boolean;
}

type Interval = 'month' | 'year';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Plan & billing', href: '/settings/billing' },
];

export default function Billing({
    currency,
    plans,
    usage,
    subscription,
    billingAvailable,
    assignedPlan,
}: Props) {
    const [interval, setInterval] = useState<Interval>('month');
    const [busy, setBusy] = useState<string | null>(null);
    const justPaid =
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('checkout') ===
            'success';
    const price = (plan: Plan) =>
        interval === 'month' ? plan.price_month : plan.price_year;
    const money = (minor: number) => formatCurrency(minor / 100, currency);

    const choose = (plan: Plan) =>
        router.post(
            '/settings/billing/checkout',
            { plan_id: plan.id, interval },
            {
                preserveScroll: true,
                onStart: () => setBusy(plan.id),
                onFinish: () => setBusy(null),
            },
        );
    const manage = () =>
        router.post(
            '/settings/billing/portal',
            {},
            { onStart: () => setBusy('portal'), onFinish: () => setBusy(null) },
        );

    const readsLeft =
        usage.reads_limit === null
            ? null
            : Math.max(0, usage.reads_limit - usage.reads_used);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Plan & billing" />
            <h1 className="sr-only">Plan and billing</h1>

            <SettingsLayout>
                {justPaid && (
                    <div className="mb-2 flex items-start gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-3 text-sm">
                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                        Thanks for subscribing! Your plan updates as soon as
                        Stripe confirms the payment, usually within a minute.
                    </div>
                )}

                <SettingsRow
                    title="This month"
                    description="PDF statements, the assistant and AI insights all use AI. Each plan includes a monthly AI allowance they share, plus a number of statements and messages. CSV and Excel imports are always unlimited."
                >
                    <div className="space-y-3 text-sm">
                        <p>
                            You&rsquo;re on the{' '}
                            <span className="font-semibold">{usage.plan}</span>{' '}
                            plan.
                        </p>
                        {usage.reads_limit === null ? (
                            <p className="text-muted-foreground">
                                {usage.reads_used} PDF statements read this
                                month, no monthly limit.
                            </p>
                        ) : (
                            <div>
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>PDF statements</span>
                                    <span>
                                        {usage.reads_used} of{' '}
                                        {usage.reads_limit} used
                                    </span>
                                </div>
                                <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={cn(
                                            'h-full rounded-full',
                                            readsLeft === 0
                                                ? 'bg-amber-500'
                                                : 'bg-primary',
                                        )}
                                        style={{
                                            width: `${Math.min(100, (usage.reads_used / Math.max(1, usage.reads_limit)) * 100)}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        )}
                        {usage.chat_limit !== null && (
                            <div>
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>Assistant messages</span>
                                    <span>
                                        {usage.chat_used} of {usage.chat_limit}{' '}
                                        used
                                    </span>
                                </div>
                                <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={cn(
                                            'h-full rounded-full',
                                            usage.chat_used >= usage.chat_limit
                                                ? 'bg-amber-500'
                                                : 'bg-primary',
                                        )}
                                        style={{
                                            width: `${Math.min(100, (usage.chat_used / Math.max(1, usage.chat_limit)) * 100)}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        )}
                        {usage.receipts_limit !== null && (
                            <div>
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>Receipt scans</span>
                                    <span>
                                        {usage.receipts_used} of{' '}
                                        {usage.receipts_limit} used
                                    </span>
                                </div>
                                <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={cn(
                                            'h-full rounded-full',
                                            usage.receipts_used >=
                                                usage.receipts_limit
                                                ? 'bg-amber-500'
                                                : 'bg-primary',
                                        )}
                                        style={{
                                            width: `${Math.min(100, (usage.receipts_used / Math.max(1, usage.receipts_limit)) * 100)}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        )}
                        {usage.max_pages !== null && (
                            <p className="text-xs text-muted-foreground">
                                Statements of up to {usage.max_pages} pages
                                each.
                            </p>
                        )}
                        {usage.ai_used_ratio !== null && (
                            <div>
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>AI usage</span>
                                    <span>
                                        {formatShare(usage.ai_used_ratio)} of
                                        this month&rsquo;s allowance
                                    </span>
                                </div>
                                <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={cn(
                                            'h-full rounded-full',
                                            usage.ai_used_ratio >= 0.8
                                                ? 'bg-amber-500'
                                                : 'bg-primary',
                                        )}
                                        style={{
                                            width: barWidth(
                                                usage.ai_used_ratio,
                                            ),
                                        }}
                                    />
                                </div>
                                {usage.ai_used_ratio >= 0.8 && (
                                    <p className="mt-1.5 text-xs text-amber-700 dark:text-amber-400">
                                        You&rsquo;re near this month&rsquo;s AI
                                        allowance. Long statements or chats may
                                        not fit until it resets.
                                    </p>
                                )}
                            </div>
                        )}
                        {Object.values(usage.tokens).some(
                            (t) => t.calls > 0,
                        ) && (
                            <table className="w-full text-xs">
                                <thead className="text-muted-foreground">
                                    <tr>
                                        <th className="py-1 text-left font-normal">
                                            Tokens this month
                                        </th>
                                        <th className="py-1 text-right font-normal">
                                            Read
                                        </th>
                                        <th className="py-1 text-right font-normal">
                                            Written
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="tabular-nums">
                                    {Object.entries(usage.tokens).map(
                                        ([feature, t]) => (
                                            <tr
                                                key={feature}
                                                className="border-t border-border"
                                            >
                                                <td className="py-1">
                                                    {t.label}
                                                </td>
                                                <td className="py-1 text-right">
                                                    {compact.format(
                                                        t.input_tokens,
                                                    )}
                                                </td>
                                                <td className="py-1 text-right">
                                                    {compact.format(
                                                        t.output_tokens,
                                                    )}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        )}
                    </div>
                </SettingsRow>

                <SettingsRow
                    title="Plans"
                    className="lg:grid-cols-1 lg:gap-4"
                    description={
                        assignedPlan
                            ? 'Your plan was set by Penniepal, so there’s nothing to pay. Contact support to change it.'
                            : billingAvailable
                              ? `Prices in ${currency}. Pay by card through Stripe; cancel any time.`
                              : 'Paid plans are coming soon.'
                    }
                >
                    <div className="space-y-4">
                        <div
                            role="radiogroup"
                            aria-label="Billing period"
                            className="inline-flex rounded-lg bg-muted p-0.5 text-xs font-medium"
                        >
                            {(['month', 'year'] as Interval[]).map((value) => (
                                <button
                                    key={value}
                                    type="button"
                                    role="radio"
                                    aria-checked={interval === value}
                                    onClick={() => setInterval(value)}
                                    className={cn(
                                        'rounded-md px-3 py-1.5 transition-colors',
                                        interval === value
                                            ? 'bg-card text-foreground shadow-xs'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {value === 'month' ? 'Monthly' : 'Yearly'}
                                </button>
                            ))}
                        </div>

                        <div className="grid gap-3 lg:grid-cols-[repeat(auto-fit,minmax(14rem,1fr))]">
                            {plans.map((plan) => (
                                <div
                                    key={plan.id}
                                    className={cn(
                                        'flex flex-col rounded-xl border p-4',
                                        plan.is_current
                                            ? 'border-primary/40 bg-primary/5'
                                            : 'border-border',
                                    )}
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold">
                                                {plan.name}
                                            </p>
                                            {plan.description && (
                                                <p className="text-xs text-muted-foreground">
                                                    {plan.description}
                                                </p>
                                            )}
                                        </div>
                                        <p className="text-right">
                                            <span className="text-lg font-semibold tabular-nums">
                                                {plan.is_free
                                                    ? 'Free'
                                                    : money(price(plan))}
                                            </span>
                                            {!plan.is_free && (
                                                <span className="text-xs text-muted-foreground">
                                                    {' '}
                                                    /{' '}
                                                    {interval === 'month'
                                                        ? 'month'
                                                        : 'year'}
                                                </span>
                                            )}
                                            {interval === 'year' &&
                                                plan.price_year > 0 &&
                                                plan.price_month * 12 >
                                                    plan.price_year && (
                                                    <span className="block text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                                                        Save{' '}
                                                        {money(
                                                            plan.price_month *
                                                                12 -
                                                                plan.price_year,
                                                        )}{' '}
                                                        a year
                                                    </span>
                                                )}
                                        </p>
                                    </div>
                                    {plan.features.length > 0 && (
                                        <ul className="mt-3 space-y-1 text-xs text-muted-foreground">
                                            {plan.features.map((feature) => (
                                                <li
                                                    key={feature}
                                                    className="flex items-center gap-1.5"
                                                >
                                                    <Check className="h-3 w-3 text-primary" />{' '}
                                                    {feature}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <div className="mt-auto pt-3">
                                        {plan.is_current ? (
                                            <span className="text-xs font-medium text-primary">
                                                Your current plan
                                            </span>
                                        ) : plan.is_free ? (
                                            subscription && (
                                                <span className="text-xs text-muted-foreground">
                                                    To switch to Free, cancel in
                                                    &ldquo;Manage
                                                    billing&rdquo;.
                                                </span>
                                            )
                                        ) : (
                                            <Button
                                                size="sm"
                                                className="rounded-lg text-xs"
                                                disabled={
                                                    assignedPlan ||
                                                    !billingAvailable ||
                                                    !plan.purchasable ||
                                                    price(plan) === 0 ||
                                                    busy !== null
                                                }
                                                onClick={() => choose(plan)}
                                            >
                                                {busy === plan.id && (
                                                    <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                                )}
                                                {subscription
                                                    ? `Switch to ${plan.name}`
                                                    : `Choose ${plan.name}`}
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </SettingsRow>

                {subscription && (
                    <SettingsRow
                        title="Payments"
                        description="Change your card, download invoices, or cancel on Stripe’s secure page."
                    >
                        <div className="space-y-2 text-sm">
                            {subscription.cancelled && subscription.ends_at && (
                                <p className="text-amber-700 dark:text-amber-400">
                                    Cancelled: your plan stays active until{' '}
                                    {new Date(
                                        `${subscription.ends_at}T00:00:00`,
                                    ).toLocaleDateString(undefined, {
                                        day: 'numeric',
                                        month: 'long',
                                        year: 'numeric',
                                    })}
                                    .
                                </p>
                            )}
                            <Button
                                variant="outline"
                                size="sm"
                                className="rounded-lg text-xs"
                                onClick={manage}
                                disabled={busy !== null}
                            >
                                {busy === 'portal' ? (
                                    <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                ) : (
                                    <ExternalLink className="h-3.5 w-3.5" />
                                )}
                                Manage billing
                            </Button>
                        </div>
                    </SettingsRow>
                )}
            </SettingsLayout>
        </AppLayout>
    );
}
