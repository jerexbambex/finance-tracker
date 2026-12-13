import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Check,
    ChevronRight,
    Globe2,
    KeyRound,
    Landmark,
    type LucideIcon,
    Repeat,
    RotateCcw,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import {
    type FormEvent,
    type KeyboardEvent,
    type ReactNode,
    useEffect,
    useId,
    useRef,
    useState,
} from 'react';

import { formatCurrency } from '@/lib/formatCurrency';
import { type SharedData } from '@/types';

import { GuideLine, Ruler, Window } from './kit';
import { useAnimatedNumber } from './motion';
import { CurrencyVisual, ForecastVisual, RolloverVisual } from './Visuals';

type CategoryKey = 'food' | 'transport' | 'fun';

interface Entry {
    id: number;
    when: string;
    label: string;
    category: string;
    amount: number;
}

const CATEGORIES: Record<
    CategoryKey,
    { name: string; limit: number; spent: number; color: string }
> = {
    food: {
        name: 'Food & dining',
        limit: 400,
        spent: 212.4,
        color: 'bg-chart-1',
    },
    transport: {
        name: 'Transport',
        limit: 150,
        spent: 96,
        color: 'bg-chart-2',
    },
    fun: { name: 'Entertainment', limit: 120, spent: 104, color: 'bg-chart-3' },
};

const STARTING_BALANCE = 2480.6;

const STARTING_ENTRIES: Entry[] = [
    {
        id: 3,
        when: 'Yesterday',
        label: 'Groceries',
        category: 'Food & dining',
        amount: -86.4,
    },
    { id: 2, when: 'Oct 3', label: 'Rent', category: 'Housing', amount: -1150 },
    { id: 1, when: 'Oct 1', label: 'Salary', category: 'Income', amount: 3200 },
];

// A sample of the thirteen supported currencies, stacked in the hero pill.
const CURRENCIES = [
    ['$', 'USD'],
    ['€', 'EUR'],
    ['£', 'GBP'],
    ['₦', 'NGN'],
];

const QUICK_ADDS: { label: string; category: CategoryKey; amount: number }[] = [
    { label: 'Coffee', category: 'food', amount: 4.5 },
    { label: 'Taxi home', category: 'transport', amount: 18 },
    { label: 'Cinema', category: 'fun', amount: 24 },
];

function LedgerDemo() {
    const formId = useId();
    const [entries, setEntries] = useState<Entry[]>(STARTING_ENTRIES);
    const [added, setAdded] = useState<Record<CategoryKey, number>>({
        food: 0,
        transport: 0,
        fun: 0,
    });
    const [label, setLabel] = useState('');
    const [amount, setAmount] = useState('');
    const [category, setCategory] = useState<CategoryKey>('food');
    const [lastDelta, setLastDelta] = useState<{
        id: number;
        amount: number;
    } | null>(null);
    const [justAdded, setJustAdded] = useState(false);

    const totalAdded = added.food + added.transport + added.fun;
    const balance = STARTING_BALANCE - totalAdded;
    const shownBalance = useAnimatedNumber(balance);
    const isDirty = entries.length > STARTING_ENTRIES.length;

    useEffect(() => {
        if (!justAdded) return;
        const timer = setTimeout(() => setJustAdded(false), 1100);
        return () => clearTimeout(timer);
    }, [justAdded]);

    const addExpense = (name: string, key: CategoryKey, value: number) => {
        if (!Number.isFinite(value) || value <= 0) return;

        setEntries((current) => [
            {
                id: current.length + 1,
                when: 'Today',
                label: name || CATEGORIES[key].name,
                category: CATEGORIES[key].name,
                amount: -value,
            },
            ...current,
        ]);
        setAdded((current) => ({ ...current, [key]: current[key] + value }));
        setLastDelta((current) => ({
            id: (current?.id ?? 0) + 1,
            amount: value,
        }));
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        addExpense(label.trim(), category, Number.parseFloat(amount));
        setJustAdded(true);
        setLabel('');
        setAmount('');
    };

    const reset = () => {
        setEntries(STARTING_ENTRIES);
        setAdded({ food: 0, transport: 0, fun: 0 });
        setLastDelta(null);
    };

    return (
        <div>
            <div className="flex items-end justify-between gap-4 border-b border-border px-5 py-4 sm:px-6">
                <div>
                    <p className="text-sm text-muted-foreground">
                        Main account
                    </p>
                    <p className="relative font-display text-3xl font-semibold tracking-tight text-foreground tabular-nums sm:text-4xl">
                        <span aria-hidden="true">
                            {formatCurrency(shownBalance, 'USD')}
                        </span>
                        <span className="sr-only" aria-live="polite">
                            Balance {formatCurrency(balance, 'USD')}
                        </span>
                        {lastDelta && (
                            <span
                                key={lastDelta.id}
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1 left-full ml-3 animate-out font-sans text-sm font-medium whitespace-nowrap text-destructive delay-300 duration-700 fill-mode-forwards fade-out slide-out-to-top-3 motion-reduce:hidden"
                            >
                                −{formatCurrency(lastDelta.amount, 'USD')}
                            </span>
                        )}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={reset}
                    disabled={!isDirty}
                    className="inline-flex h-8 items-center gap-1.5 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:invisible"
                >
                    <RotateCcw className="h-3.5 w-3.5" />
                    Reset
                </button>
            </div>

            <form
                onSubmit={handleSubmit}
                className="border-b border-border px-5 py-4 sm:px-6"
            >
                <p
                    id={`${formId}-hint`}
                    className="text-sm font-medium text-foreground"
                >
                    Add an expense and watch the budget move
                </p>
                <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-[1fr_9rem_6.5rem_auto]">
                    <label className="sr-only" htmlFor={`${formId}-label`}>
                        Description
                    </label>
                    <input
                        id={`${formId}-label`}
                        value={label}
                        onChange={(event) => setLabel(event.target.value)}
                        placeholder="Lunch"
                        maxLength={24}
                        className="col-span-2 h-10 rounded-lg border border-input bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground/70 focus-visible:outline-2 focus-visible:outline-ring sm:col-span-1"
                    />
                    <label className="sr-only" htmlFor={`${formId}-category`}>
                        Category
                    </label>
                    <select
                        id={`${formId}-category`}
                        value={category}
                        onChange={(event) =>
                            setCategory(event.target.value as CategoryKey)
                        }
                        className="h-10 rounded-lg border border-input bg-background px-2 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring"
                    >
                        {(Object.keys(CATEGORIES) as CategoryKey[]).map(
                            (key) => (
                                <option key={key} value={key}>
                                    {CATEGORIES[key].name}
                                </option>
                            ),
                        )}
                    </select>
                    <label className="sr-only" htmlFor={`${formId}-amount`}>
                        Amount in dollars
                    </label>
                    <input
                        id={`${formId}-amount`}
                        value={amount}
                        onChange={(event) => setAmount(event.target.value)}
                        inputMode="decimal"
                        type="number"
                        min="0.01"
                        step="0.01"
                        max="9999"
                        required
                        placeholder="0.00"
                        className="h-10 rounded-lg border border-input bg-background px-3 text-right text-sm text-foreground tabular-nums placeholder:text-muted-foreground/70 focus-visible:outline-2 focus-visible:outline-ring"
                    />
                    <button
                        type="submit"
                        className="col-span-2 h-10 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.97] sm:col-span-1"
                    >
                        {justAdded ? (
                            <span className="inline-flex animate-in items-center gap-1 duration-200 zoom-in-75 fade-in motion-reduce:animate-none">
                                <Check
                                    className="h-4 w-4"
                                    strokeWidth={2.5}
                                    aria-hidden="true"
                                />
                                Added
                            </span>
                        ) : (
                            'Add'
                        )}
                    </button>
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-2">
                    <span className="text-xs text-muted-foreground">
                        Or try
                    </span>
                    {QUICK_ADDS.map((item) => (
                        <button
                            key={item.label}
                            type="button"
                            onClick={() =>
                                addExpense(
                                    item.label,
                                    item.category,
                                    item.amount,
                                )
                            }
                            className="h-7 rounded-full border border-border px-2.5 text-xs text-foreground transition hover:-translate-y-px hover:border-foreground/30 hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring active:translate-y-0 active:scale-95 motion-reduce:transform-none"
                        >
                            {item.label} {formatCurrency(item.amount, 'USD')}
                        </button>
                    ))}
                </div>
            </form>

            <div className="grid sm:grid-cols-5">
                <div className="border-b border-border px-5 py-4 sm:col-span-3 sm:border-r sm:border-b-0 sm:px-6">
                    <h3 className="text-sm font-medium text-foreground">
                        Recent transactions
                    </h3>
                    <ul className="mt-2 divide-y divide-border/70">
                        {entries.slice(0, 4).map((entry) => (
                            <li
                                key={entry.id}
                                className={`flex items-baseline justify-between gap-3 py-2.5 ${
                                    entry.id > STARTING_ENTRIES.length
                                        ? 'animate-in duration-300 fade-in slide-in-from-top-1 motion-reduce:animate-none'
                                        : ''
                                }`}
                            >
                                <div className="min-w-0">
                                    <p className="truncate text-sm text-foreground">
                                        {entry.label}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {entry.when}, {entry.category}
                                    </p>
                                </div>
                                <p
                                    className={`shrink-0 text-sm tabular-nums ${entry.amount > 0 ? 'text-primary' : 'text-foreground'}`}
                                >
                                    {entry.amount > 0 ? '+' : '−'}
                                    {formatCurrency(
                                        Math.abs(entry.amount),
                                        'USD',
                                    )}
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>

                <div className="px-5 py-4 sm:col-span-2 sm:px-6">
                    <h3 className="text-sm font-medium text-foreground">
                        October budgets
                    </h3>
                    <ul className="mt-3 space-y-4">
                        {(Object.keys(CATEGORIES) as CategoryKey[]).map(
                            (key) => {
                                const budget = CATEGORIES[key];
                                const spent = budget.spent + added[key];
                                const over = spent > budget.limit;
                                const percent = Math.min(
                                    100,
                                    (spent / budget.limit) * 100,
                                );

                                return (
                                    <li key={key}>
                                        <div className="flex items-baseline justify-between gap-2">
                                            <span className="text-xs text-foreground">
                                                {budget.name}
                                            </span>
                                            <span
                                                className={`text-xs tabular-nums ${over ? 'font-medium text-destructive' : 'text-muted-foreground'}`}
                                            >
                                                {over
                                                    ? `${formatCurrency(spent - budget.limit, 'USD')} over`
                                                    : `${formatCurrency(budget.limit - spent, 'USD')} left`}
                                            </span>
                                        </div>
                                        <div
                                            className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                                            role="progressbar"
                                            aria-label={`${budget.name} budget used`}
                                            aria-valuemin={0}
                                            aria-valuemax={100}
                                            aria-valuenow={Math.round(percent)}
                                        >
                                            <div
                                                className={`h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none ${over ? 'bg-destructive' : budget.color}`}
                                                style={{ width: `${percent}%` }}
                                            />
                                        </div>
                                    </li>
                                );
                            },
                        )}
                    </ul>
                </div>
            </div>
        </div>
    );
}

interface Tab {
    id: string;
    icon: LucideIcon;
    label: string;
    hint: string;
    page: string;
    tag?: string;
    title?: string;
    body?: string;
    visual?: ReactNode;
}

const TABS: Tab[] = [
    {
        id: 'ledger',
        icon: Wallet,
        label: 'Live ledger',
        hint: 'Add an expense, right here',
        page: 'Dashboard',
        tag: 'Try it',
    },
    {
        id: 'currencies',
        icon: Globe2,
        label: 'Every currency',
        hint: 'Thirteen currencies, one total',
        page: 'Accounts',
        title: 'Every account, in its own currency',
        body: 'Keep naira, dollars, pounds and seven more side by side. Each account stays in its own currency, and your total converts with rates refreshed daily.',
        visual: <CurrencyVisual />,
    },
    {
        id: 'rollover',
        icon: Repeat,
        label: 'Rollover budgets',
        hint: 'Unspent money carries over',
        page: 'Budgets',
        title: 'Budgets that carry over',
        body: 'Set a monthly limit per category. Turn on rollover and whatever you leave unspent is added to next month, so a quiet month pays for a busy one.',
        visual: <RolloverVisual />,
    },
    {
        id: 'forecast',
        icon: TrendingUp,
        label: '90-day forecast',
        hint: 'See a tight week coming',
        page: 'Cash flow',
        title: 'The next 90 days, before they happen',
        body: 'Recurring income and bills are projected forward day by day, so you can see a tight week coming while there is still time to move money.',
        visual: <ForecastVisual />,
    },
];

function ShowcaseTabs() {
    const [active, setActive] = useState(0);
    const tabRefs = useRef<(HTMLButtonElement | null)[]>([]);
    const tab = TABS[active];

    const handleKey = (event: KeyboardEvent<HTMLDivElement>) => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        const next =
            (active + (event.key === 'ArrowRight' ? 1 : TABS.length - 1)) %
            TABS.length;
        setActive(next);
        tabRefs.current[next]?.focus();
    };

    return (
        <div className="animate-in delay-300 duration-700 fill-mode-both fade-in slide-in-from-bottom-3 motion-reduce:animate-none">
            <div className="relative">
                <GuideLine className="top-0" />
                <GuideLine className="bottom-0" />
                <div
                    role="tablist"
                    aria-label="Product tour"
                    onKeyDown={handleKey}
                    className="grid grid-cols-2 md:grid-cols-4"
                >
                    {TABS.map((item, index) => {
                        const selected = index === active;
                        const Icon = item.icon;
                        return (
                            <button
                                key={item.id}
                                ref={(node) => {
                                    tabRefs.current[index] = node;
                                }}
                                type="button"
                                role="tab"
                                id={`tour-tab-${item.id}`}
                                aria-selected={selected}
                                aria-controls={`tour-panel-${item.id}`}
                                tabIndex={selected ? 0 : -1}
                                onClick={() => setActive(index)}
                                className={`group relative flex flex-col items-center gap-2 px-3 py-6 text-center focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring ${
                                    index % 2 === 1
                                        ? 'before:absolute before:inset-y-5 before:left-0 before:w-px before:bg-border'
                                        : 'md:before:absolute md:before:inset-y-5 md:before:left-0 md:before:w-px md:before:bg-border md:first:before:hidden'
                                }`}
                            >
                                <span
                                    aria-hidden="true"
                                    className={`absolute -top-px left-1/2 h-px w-14 -translate-x-1/2 bg-primary transition-[opacity,transform] duration-300 ${
                                        selected
                                            ? 'scale-x-100 opacity-100'
                                            : 'scale-x-0 opacity-0'
                                    }`}
                                />
                                <span
                                    className={`flex h-9 w-9 items-center justify-center rounded-[0.625rem] transition duration-200 ${
                                        selected
                                            ? 'bg-gradient-to-b from-primary to-[color-mix(in_oklch,var(--primary)_80%,black)] text-primary-foreground shadow-[inset_0_1px_0_rgba(255,255,255,0.3),0_6px_14px_-6px_var(--primary)]'
                                            : 'bg-card text-muted-foreground shadow-xs ring-1 ring-border group-hover:text-foreground'
                                    }`}
                                >
                                    <Icon
                                        className="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className="flex items-center gap-1.5 text-sm font-medium text-foreground">
                                    {item.label}
                                    {item.tag && (
                                        <span className="rounded-md bg-primary/10 px-1.5 py-px text-[10px] font-semibold tracking-wide text-primary uppercase">
                                            {item.tag}
                                        </span>
                                    )}
                                </span>
                                <span className="hidden text-xs text-muted-foreground sm:block">
                                    {item.hint}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <Window
                className="mt-8"
                toolbar={TABS.map((item, index) => (
                    <button
                        key={item.id}
                        type="button"
                        tabIndex={-1}
                        aria-hidden="true"
                        onClick={() => setActive(index)}
                        className={`inline-flex h-7 shrink-0 items-center gap-1.5 rounded-lg px-2.5 transition-colors ${
                            index === active
                                ? 'bg-card text-foreground shadow-xs ring-1 ring-border/70'
                                : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        <item.icon className="h-3 w-3" />
                        {item.page}
                    </button>
                ))}
            >
                <div
                    role="tabpanel"
                    id={`tour-panel-${tab.id}`}
                    aria-labelledby={`tour-tab-${tab.id}`}
                    key={tab.id}
                    className="animate-in duration-300 fade-in motion-reduce:animate-none"
                >
                    {tab.visual ? (
                        <div className="grid md:grid-cols-2">
                            <div className="flex flex-col justify-center border-b border-border px-6 py-8 md:border-r md:border-b-0 md:px-10 md:py-14">
                                <h3 className="text-2xl font-semibold tracking-[-0.02em] text-foreground">
                                    {tab.title}
                                </h3>
                                <p className="mt-3 text-[0.95rem] leading-relaxed text-muted-foreground">
                                    {tab.body}
                                </p>
                            </div>
                            <div className="flex min-h-72 flex-col justify-center bg-[radial-gradient(var(--border)_1px,transparent_1px)] [background-size:16px_16px] px-6 py-8 md:px-10">
                                <div className="rounded-xl border border-border bg-card p-5 shadow-sm">
                                    {tab.visual}
                                </div>
                            </div>
                        </div>
                    ) : (
                        <LedgerDemo />
                    )}
                </div>
            </Window>
        </div>
    );
}

const primaryButton =
    'group inline-flex h-11 items-center gap-2 rounded-xl bg-gradient-to-b from-foreground/90 to-foreground pr-3 pl-5 text-sm font-medium text-background shadow-[inset_0_1px_0_rgba(255,255,255,0.18),0_0_0_1px_var(--foreground),0_10px_24px_-10px_rgba(0,0,0,0.55)] transition hover:to-foreground/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.98]';

export default function Hero() {
    const { auth, canRegister = true } = usePage<
        SharedData & { canRegister?: boolean }
    >().props;
    const user = auth?.user;

    return (
        <section className="relative">
            <Ruler />

            <div className="relative mx-auto max-w-5xl px-5 pt-36 pb-6 sm:px-8 sm:pt-44">
                <div className="flex flex-col items-center text-center">
                    <span className="inline-flex h-8 animate-in items-center gap-2.5 rounded-full border border-border bg-card pr-3 pl-1 text-xs text-muted-foreground shadow-xs duration-500 fill-mode-both fade-in slide-in-from-bottom-2 motion-reduce:animate-none">
                        <span aria-hidden="true" className="flex -space-x-1.5">
                            {CURRENCIES.slice(0, 4).map(([symbol, code]) => (
                                <span
                                    key={code}
                                    className="flex h-6 w-6 items-center justify-center rounded-full bg-muted text-[11px] font-semibold text-foreground ring-2 ring-card"
                                >
                                    {symbol}
                                </span>
                            ))}
                        </span>
                        <span className="h-3.5 w-px bg-border" />
                        <span>
                            One ledger for{' '}
                            <span className="font-medium text-foreground">
                                thirteen currencies
                            </span>
                        </span>
                    </span>

                    <h1 className="mt-7 max-w-5xl animate-in text-[2.6rem] leading-[1.05] font-semibold tracking-[-0.04em] text-balance text-foreground delay-75 duration-500 fill-mode-both fade-in slide-in-from-bottom-2 motion-reduce:animate-none sm:text-6xl sm:leading-[1.05] lg:text-[4.5rem]">
                        See where your money went.{' '}
                        <br className="hidden sm:block" />
                        <span className="text-muted-foreground/70">
                            Decide where it goes next.
                        </span>
                    </h1>

                    <p className="mt-6 max-w-xl animate-in text-lg leading-relaxed text-muted-foreground delay-150 duration-500 fill-mode-both fade-in slide-in-from-bottom-2 motion-reduce:animate-none">
                        Accounts, budgets, savings goals and bills, kept in one
                        ledger you can actually read.
                    </p>

                    <ul className="mt-5 flex animate-in flex-col items-center justify-center gap-x-3 gap-y-2 text-sm text-muted-foreground delay-200 duration-500 fill-mode-both fade-in motion-reduce:animate-none sm:flex-row sm:flex-wrap">
                        <li className="inline-flex items-center gap-1.5">
                            <Landmark
                                className="h-4 w-4 text-primary"
                                aria-hidden="true"
                            />
                            <span className="font-medium text-foreground">
                                No bank login
                            </span>{' '}
                            needed
                        </li>
                        <li
                            aria-hidden="true"
                            className="hidden text-border sm:block"
                        >
                            •
                        </li>
                        <li className="inline-flex items-center gap-1.5">
                            <KeyRound
                                className="h-4 w-4 text-primary"
                                aria-hidden="true"
                            />
                            Secured with{' '}
                            <span className="font-medium text-foreground">
                                two-factor
                            </span>
                        </li>
                    </ul>

                    <div className="mt-9 flex animate-in flex-wrap items-center justify-center gap-3 delay-300 duration-500 fill-mode-both fade-in slide-in-from-bottom-2 motion-reduce:animate-none">
                        {user ? (
                            <Link href="/dashboard" className={primaryButton}>
                                Open dashboard
                                <ChevronRight
                                    className="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        ) : (
                            <>
                                {canRegister && (
                                    <Link
                                        href="/register"
                                        className={primaryButton}
                                    >
                                        Get started
                                        <span className="text-background/50">
                                            · It's free
                                        </span>
                                        <ChevronRight
                                            className="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                )}
                                <Link
                                    href="/login"
                                    className="group inline-flex h-11 items-center gap-1.5 rounded-xl px-4 text-sm font-medium text-foreground transition hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    Log in
                                    <ArrowRight
                                        className="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </>
                        )}
                    </div>
                </div>

                <div className="mt-16 sm:mt-20">
                    <ShowcaseTabs />
                </div>
            </div>
        </section>
    );
}
