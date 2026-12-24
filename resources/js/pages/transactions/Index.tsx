import { Head, InfiniteScroll, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpDown,
    ArrowUpRight,
    CheckCircle,
    ChevronRight,
    Copy,
    Download,
    Eye,
    FileText,
    Filter,
    History,
    MoreVertical,
    Pencil,
    Plus,
    Search,
    Trash2,
    Undo2,
    Upload,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import { CategoryOption } from '@/components/category-icon';
import { Segmented } from '@/components/dashboard/widget';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

interface Transaction {
    id: string;
    type: string;
    transfer_direction?: 'in' | 'out' | null;
    amount: number;
    description: string;
    transaction_date: string;
    account: { id: string; name: string; currency: string };
    category?: { id: string; name: string; color?: string };
    splits?: Array<{ id: string; category: { name: string }; amount: number }>;
    /** On a purchase: how much has been refunded, in cents. */
    refunded_cents?: number | string | null;
}

interface Account {
    id: string;
    name: string;
}

interface Category {
    id: string;
    name: string;
}

/** A preset date range, or 'custom' when explicit dates are set. */
type Range = '28d' | 'month' | '3m' | 'all' | 'custom';

const RANGE_LABELS: Record<Exclude<Range, 'custom'>, string> = {
    '28d': 'Last 28 days',
    month: 'This month',
    '3m': 'Last 3 months',
    all: 'All time',
};

interface Props {
    /** Cursor-paginated: "Load older" appends the next batch. */
    transactions: {
        data: Transaction[];
        per_page: number;
        next_cursor: string | null;
    };
    /** Every match in the range; deferred, so undefined until it arrives. */
    total?: number;
    range: Range;
    accounts: Account[];
    categories: Category[];
    currencies?: string[];
}

type TypeTab = 'all' | 'income' | 'expense' | 'refund' | 'transfer';
type SortKey = 'date_desc' | 'date_asc' | 'amount_desc' | 'amount_asc';

const SORT_LABELS: Record<SortKey, string> = {
    date_desc: 'Newest first',
    date_asc: 'Oldest first',
    amount_desc: 'Largest amount',
    amount_asc: 'Smallest amount',
};

const TYPE_LABEL: Record<string, string> = {
    income: 'Income',
    expense: 'Expense',
    refund: 'Refund',
    transfer: 'Transfer',
    opening: 'Opening balance',
    adjustment: 'Balance adjustment',
    neutral: 'Not income or spending',
};

/** Same rule as the server's Transaction::signedBalanceDelta. */
const signed = (tx: Transaction) =>
    tx.type === 'income' ||
    tx.type === 'refund' ||
    ((tx.type === 'opening' ||
        tx.type === 'adjustment' ||
        tx.type === 'neutral') &&
        tx.transfer_direction !== 'out') ||
    (tx.type === 'transfer' && tx.transfer_direction === 'in')
        ? tx.amount
        : -tx.amount;

const formatDate = (iso: string) =>
    new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });

export default function Index({
    transactions,
    total,
    range = '28d',
    accounts = [],
    categories = [],
    currencies = [],
}: Props) {
    const { confirm, dialog } = useConfirm();
    const page = usePage();
    const { flash } = page.props as { flash?: { success?: string } };
    const queryParams = new URLSearchParams(page.url.split('?')[1] ?? '');

    const [dismissedFlash, setDismissedFlash] = useState<typeof flash | null>(
        null,
    );
    const showSuccess = !!flash?.success && dismissedFlash !== flash;
    const [searchQuery, setSearchQuery] = useState(
        queryParams.get('search') || '',
    );
    const typeParam = queryParams.get('type');
    const typeTab: TypeTab =
        typeParam === 'income' ||
        typeParam === 'expense' ||
        typeParam === 'refund' ||
        typeParam === 'transfer'
            ? typeParam
            : 'all';
    const sortParam = queryParams.get('sort') as SortKey | null;
    const sort: SortKey =
        sortParam && sortParam in SORT_LABELS ? sortParam : 'date_desc';
    const [selectedCurrency, setSelectedCurrency] = useState<string>(
        queryParams.get('currency') || 'all',
    );
    const [selectedCategory, setSelectedCategory] = useState<string>(
        queryParams.get('category_id') || 'all',
    );
    const [selectedAccount, setSelectedAccount] = useState<string>(
        queryParams.get('account_id') || 'all',
    );
    const [dateFrom, setDateFrom] = useState(
        queryParams.get('date_from') || '',
    );
    const [dateTo, setDateTo] = useState(queryParams.get('date_to') || '');
    const amountMin = queryParams.get('amount_min') || '';
    const amountMax = queryParams.get('amount_max') || '';

    const [selectedIds, setSelectedIds] = useState<string[]>([]);
    const [bulkCategoryId, setBulkCategoryId] = useState('');
    const [isFilterOpen, setIsFilterOpen] = useState(false);

    const availableCurrencies = useMemo(() => {
        const list = new Set<string>(currencies);
        transactions.data.forEach((t) => {
            if (t.account?.currency) list.add(t.account.currency);
        });
        return Array.from(list);
    }, [currencies, transactions.data]);

    // Export modal state
    const [exportFrom, setExportFrom] = useState('');
    const [exportTo, setExportTo] = useState('');

    // Filters living in the popover (type, sort and search have their own controls)
    const activeFilterCount = [
        selectedCurrency !== 'all',
        selectedCategory !== 'all',
        selectedAccount !== 'all',
        !!dateFrom,
        !!dateTo,
        !!amountMin,
        !!amountMax,
    ].filter(Boolean).length;

    const selectedAccountName = accounts.find(
        (a) => a.id === selectedAccount,
    )?.name;

    useEffect(() => {
        if (flash?.success) {
            const timer = setTimeout(() => setDismissedFlash(flash), 3000);
            return () => clearTimeout(timer);
        }
    }, [flash]);

    // Every control funnels through here so the URL is the single source of truth.
    const applyFiltersToServer = (newParams?: Record<string, string>) => {
        const params: Record<string, string> = {
            ...(searchQuery ? { search: searchQuery } : {}),
            ...(typeTab !== 'all' ? { type: typeTab } : {}),
            ...(sort !== 'date_desc' ? { sort } : {}),
            ...(transactions.per_page !== 50
                ? { per_page: String(transactions.per_page) }
                : {}),
            // Explicit dates replace the preset.
            ...(range !== '28d' && range !== 'custom' && !dateFrom && !dateTo
                ? { range }
                : {}),
            ...(selectedCurrency !== 'all'
                ? { currency: selectedCurrency }
                : {}),
            ...(selectedCategory !== 'all'
                ? { category_id: selectedCategory }
                : {}),
            ...(selectedAccount !== 'all'
                ? { account_id: selectedAccount }
                : {}),
            ...(dateFrom ? { date_from: dateFrom } : {}),
            ...(dateTo ? { date_to: dateTo } : {}),
            ...(amountMin ? { amount_min: amountMin } : {}),
            ...(amountMax ? { amount_max: amountMax } : {}),
            ...newParams,
        };
        // Empty values mean "clear this param", as does 'all' for the
        // dropdowns ("All accounts"); for range, 'all' is a real choice.
        Object.keys(params).forEach((k) => {
            if (params[k] === '' || (params[k] === 'all' && k !== 'range'))
                delete params[k];
        });

        setSelectedIds([]);
        router.get('/transactions', params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const selectRange = (next: Exclude<Range, 'custom'>) => {
        setDateFrom('');
        setDateTo('');
        applyFiltersToServer({
            range: next === '28d' ? '' : next,
            date_from: '',
            date_to: '',
        });
    };

    const handleResetFilters = () => {
        setSelectedCurrency('all');
        setSelectedCategory('all');
        setSelectedAccount('all');
        setDateFrom('');
        setDateTo('');
        setSearchQuery('');
        setSelectedIds([]);
        router.get(
            '/transactions',
            typeTab !== 'all' ? { type: typeTab } : {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
        setIsFilterOpen(false);
    };

    const toggleSort = (column: 'date' | 'amount') => {
        const next: SortKey =
            column === 'date'
                ? sort === 'date_desc'
                    ? 'date_asc'
                    : 'date_desc'
                : sort === 'amount_desc'
                  ? 'amount_asc'
                  : 'amount_desc';
        applyFiltersToServer({ sort: next === 'date_desc' ? '' : next });
    };

    const toggleSelection = (id: string) => {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id],
        );
    };

    const allSelected =
        transactions.data.length > 0 &&
        selectedIds.length === transactions.data.length;
    const toggleAll = () => {
        setSelectedIds(allSelected ? [] : transactions.data.map((t) => t.id));
    };

    const handleBulkDelete = async () => {
        const count = selectedIds.length;
        const ok = await confirm({
            title: `Delete ${count} transaction${count === 1 ? '' : 's'}?`,
            description:
                'Account balances will be adjusted to reflect the removal. This cannot be undone.',
            confirmLabel: `Delete ${count}`,
        });
        if (!ok) return;

        router.post(
            '/transactions/bulk-delete',
            { ids: selectedIds },
            {
                onSuccess: () => setSelectedIds([]),
            },
        );
    };

    const handleBulkCategorize = () => {
        if (!bulkCategoryId) return;

        router.post(
            '/transactions/bulk-categorize',
            {
                ids: selectedIds,
                category_id: bulkCategoryId,
            },
            {
                onSuccess: () => {
                    setSelectedIds([]);
                    setBulkCategoryId('');
                },
            },
        );
    };

    const exportRangeQuery = () => {
        const params = new URLSearchParams();
        if (typeTab !== 'all') params.set('type', typeTab);
        if (selectedCurrency !== 'all')
            params.set('currency', selectedCurrency);
        if (searchQuery) params.set('search', searchQuery);
        if (exportFrom) params.set('date_from', exportFrom);
        if (exportTo) params.set('date_to', exportTo);
        return params.toString();
    };

    const applyExportPreset = (
        preset: 'this-month' | 'last-month' | 'this-year' | 'all',
    ) => {
        const now = new Date();
        const iso = (d: Date) => d.toLocaleDateString('en-CA');
        if (preset === 'all') {
            setExportFrom('');
            setExportTo('');
        } else if (preset === 'this-month') {
            setExportFrom(iso(new Date(now.getFullYear(), now.getMonth(), 1)));
            setExportTo(
                iso(new Date(now.getFullYear(), now.getMonth() + 1, 0)),
            );
        } else if (preset === 'last-month') {
            setExportFrom(
                iso(new Date(now.getFullYear(), now.getMonth() - 1, 1)),
            );
            setExportTo(iso(new Date(now.getFullYear(), now.getMonth(), 0)));
        } else {
            setExportFrom(iso(new Date(now.getFullYear(), 0, 1)));
            setExportTo(iso(new Date(now.getFullYear(), 11, 31)));
        }
    };

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Transactions', href: '/transactions' }]}
        >
            <Head title="Transactions" />

            <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
                {showSuccess && (
                    <div className="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-400">
                        <CheckCircle className="h-4 w-4 flex-shrink-0" />
                        <p className="text-sm font-medium">{flash?.success}</p>
                    </div>
                )}

                {/* Page header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3.5">
                        <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border border-border text-muted-foreground">
                            <History className="h-6 w-6" />
                        </span>
                        <div>
                            <h1 className="text-lg font-medium tracking-tight">
                                Transactions
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                Track every payment in and out, and keep your
                                categories tidy.
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {/* Export Modal Dialog */}
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button
                                    variant="outline"
                                    className="h-9 gap-1.5 rounded-lg text-sm font-medium text-muted-foreground"
                                >
                                    <Download className="h-4 w-4" />
                                    <span>Export</span>
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="rounded-2xl sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle className="tracking-tight">
                                        Export Transactions
                                    </DialogTitle>
                                    <DialogDescription className="text-xs">
                                        Choose a date range preset, then
                                        download a CSV spreadsheet or formatted
                                        PDF statement.
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="space-y-4 pt-2">
                                    <div className="flex flex-wrap gap-1.5">
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            className="h-7 rounded-lg text-xs"
                                            onClick={() =>
                                                applyExportPreset('this-month')
                                            }
                                        >
                                            This Month
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            className="h-7 rounded-lg text-xs"
                                            onClick={() =>
                                                applyExportPreset('last-month')
                                            }
                                        >
                                            Last Month
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            className="h-7 rounded-lg text-xs"
                                            onClick={() =>
                                                applyExportPreset('this-year')
                                            }
                                        >
                                            This Year
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            className="h-7 rounded-lg text-xs"
                                            onClick={() =>
                                                applyExportPreset('all')
                                            }
                                        >
                                            All Time
                                        </Button>
                                    </div>

                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-1">
                                            <label
                                                htmlFor="export_from"
                                                className="text-xs font-medium text-muted-foreground"
                                            >
                                                From
                                            </label>
                                            <Input
                                                id="export_from"
                                                type="date"
                                                value={exportFrom}
                                                max={exportTo || undefined}
                                                onChange={(e) =>
                                                    setExportFrom(
                                                        e.target.value,
                                                    )
                                                }
                                                className="h-9 rounded-xl font-mono text-xs"
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <label
                                                htmlFor="export_to"
                                                className="text-xs font-medium text-muted-foreground"
                                            >
                                                To
                                            </label>
                                            <Input
                                                id="export_to"
                                                type="date"
                                                value={exportTo}
                                                min={exportFrom || undefined}
                                                onChange={(e) =>
                                                    setExportTo(e.target.value)
                                                }
                                                className="h-9 rounded-xl font-mono text-xs"
                                            />
                                        </div>
                                    </div>
                                    <p className="text-[11px] text-muted-foreground">
                                        {exportFrom || exportTo
                                            ? 'Custom date range active.'
                                            : 'Full archive will be exported.'}
                                    </p>

                                    <div className="flex flex-col gap-2 pt-2 sm:flex-row">
                                        <a
                                            href={`/export/transactions?${exportRangeQuery()}`}
                                            className="flex-1"
                                        >
                                            <Button
                                                variant="outline"
                                                className="h-9 w-full gap-1.5 rounded-xl text-xs"
                                            >
                                                <FileText className="h-3.5 w-3.5" />
                                                Download CSV
                                            </Button>
                                        </a>
                                        <a
                                            href={`/export/statement?${exportRangeQuery()}`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="flex-1"
                                        >
                                            <Button className="h-9 w-full gap-1.5 rounded-xl text-xs">
                                                <FileText className="h-3.5 w-3.5" />
                                                PDF Statement
                                            </Button>
                                        </a>
                                    </div>
                                </div>
                            </DialogContent>
                        </Dialog>

                        <Link href="/import/transactions">
                            <Button
                                variant="outline"
                                className="h-9 gap-1.5 rounded-lg text-sm font-medium text-muted-foreground"
                            >
                                <Upload className="h-4 w-4" />
                                <span>Import</span>
                            </Button>
                        </Link>

                        <Link href="/transactions/create">
                            <Button className="h-9 gap-1.5 rounded-lg text-sm font-medium">
                                <Plus className="h-4 w-4" />
                                <span>New Transaction</span>
                            </Button>
                        </Link>
                    </div>
                </div>

                <div className="h-px bg-border" />

                {/* Scope line: which account, how many records */}
                <div className="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <DropdownMenu>
                            <DropdownMenuTrigger className="flex items-center gap-1 text-base font-medium tracking-tight outline-none">
                                {selectedAccountName ?? 'All Accounts'}
                                <ChevronRight className="h-4 w-4 rotate-90 text-muted-foreground" />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="w-56">
                                <DropdownMenuRadioGroup
                                    value={selectedAccount}
                                    onValueChange={(v) => {
                                        setSelectedAccount(v);
                                        applyFiltersToServer({ account_id: v });
                                    }}
                                >
                                    <DropdownMenuRadioItem value="all">
                                        All Accounts
                                    </DropdownMenuRadioItem>
                                    {accounts.map((a) => (
                                        <DropdownMenuRadioItem
                                            key={a.id}
                                            value={a.id}
                                        >
                                            {a.name}
                                        </DropdownMenuRadioItem>
                                    ))}
                                </DropdownMenuRadioGroup>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {total === undefined ? (
                                <span className="inline-block h-3.5 w-24 animate-pulse rounded bg-muted align-middle" />
                            ) : (
                                <>
                                    {total.toLocaleString()} transaction
                                    {total === 1 ? '' : 's'}
                                    {activeFilterCount > 0 || searchQuery
                                        ? ' matching your filters'
                                        : ''}
                                </>
                            )}
                        </p>
                    </div>
                </div>

                {/* Toolbar: type tabs left, search / filter / sort right */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <Segmented
                        className="lg:w-[400px]"
                        value={typeTab}
                        onChange={(v) =>
                            applyFiltersToServer({ type: v === 'all' ? '' : v })
                        }
                        options={[
                            { value: 'all', label: 'All' },
                            { value: 'income', label: 'Income' },
                            { value: 'expense', label: 'Expenses' },
                            { value: 'refund', label: 'Refunds' },
                            { value: 'transfer', label: 'Transfers' },
                        ]}
                    />

                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative flex-1 sm:flex-none">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                type="search"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter')
                                        applyFiltersToServer({
                                            search: searchQuery,
                                        });
                                }}
                                placeholder="Search description…"
                                aria-label="Search transactions"
                                className="h-9 w-full rounded-lg border border-border bg-card pr-8 pl-9 text-sm shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none sm:w-64 [&::-webkit-search-cancel-button]:hidden"
                            />
                            {searchQuery && (
                                <button
                                    type="button"
                                    aria-label="Clear search"
                                    onClick={() => {
                                        setSearchQuery('');
                                        applyFiltersToServer({ search: '' });
                                    }}
                                    className="absolute top-1/2 right-2.5 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            )}
                        </div>

                        <Popover
                            open={isFilterOpen}
                            onOpenChange={setIsFilterOpen}
                        >
                            <PopoverTrigger asChild>
                                <button
                                    type="button"
                                    className={cn(
                                        'flex h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-3 text-sm font-medium text-muted-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] transition-colors hover:bg-muted hover:text-foreground',
                                        activeFilterCount > 0 &&
                                            'border-primary/50 text-foreground',
                                    )}
                                >
                                    <Filter className="h-4 w-4" />
                                    <span>Filter</span>
                                    {activeFilterCount > 0 && (
                                        <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-[11px] font-semibold text-primary-foreground">
                                            {activeFilterCount}
                                        </span>
                                    )}
                                </button>
                            </PopoverTrigger>

                            <PopoverContent
                                align="end"
                                className="w-80 space-y-4 rounded-2xl p-4 shadow-xl"
                            >
                                <div className="flex items-center justify-between border-b border-border pb-2">
                                    <span className="text-xs font-medium tracking-wider text-muted-foreground uppercase">
                                        Filters
                                    </span>
                                    {activeFilterCount > 0 && (
                                        <button
                                            type="button"
                                            onClick={handleResetFilters}
                                            className="text-xs font-medium text-rose-600 hover:underline"
                                        >
                                            Clear all
                                        </button>
                                    )}
                                </div>

                                {/* Category Filter */}
                                <div className="space-y-1.5">
                                    <label className="text-[11px] font-medium text-muted-foreground uppercase">
                                        Category
                                    </label>
                                    <Select
                                        value={selectedCategory}
                                        onValueChange={setSelectedCategory}
                                    >
                                        <SelectTrigger className="h-8.5 rounded-xl border-border/70 bg-muted/20 text-xs">
                                            <SelectValue placeholder="All Categories" />
                                        </SelectTrigger>
                                        <SelectContent className="text-xs">
                                            <SelectItem value="all">
                                                All Categories
                                            </SelectItem>
                                            {categories.map((c) => (
                                                <SelectItem
                                                    key={c.id}
                                                    value={c.id}
                                                >
                                                    <CategoryOption category={c} />
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {/* Currency Filter */}
                                <div className="space-y-1.5">
                                    <label className="text-[11px] font-medium text-muted-foreground uppercase">
                                        Currency
                                    </label>
                                    <Select
                                        value={selectedCurrency}
                                        onValueChange={setSelectedCurrency}
                                    >
                                        <SelectTrigger className="h-8.5 rounded-xl border-border/70 bg-muted/20 font-mono text-xs">
                                            <SelectValue placeholder="All Currencies" />
                                        </SelectTrigger>
                                        <SelectContent className="text-xs">
                                            <SelectItem value="all">
                                                All Currencies
                                            </SelectItem>
                                            {availableCurrencies.map((c) => (
                                                <SelectItem
                                                    key={c}
                                                    value={c}
                                                    className="font-mono"
                                                >
                                                    {c}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {/* Account Filter */}
                                <div className="space-y-1.5">
                                    <label className="text-[11px] font-medium text-muted-foreground uppercase">
                                        Account
                                    </label>
                                    <Select
                                        value={selectedAccount}
                                        onValueChange={setSelectedAccount}
                                    >
                                        <SelectTrigger className="h-8.5 rounded-xl border-border/70 bg-muted/20 text-xs">
                                            <SelectValue placeholder="All Accounts" />
                                        </SelectTrigger>
                                        <SelectContent className="text-xs">
                                            <SelectItem value="all">
                                                All Accounts
                                            </SelectItem>
                                            {accounts.map((a) => (
                                                <SelectItem
                                                    key={a.id}
                                                    value={a.id}
                                                >
                                                    {a.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {/* Date Range */}
                                <div className="space-y-1.5">
                                    <label className="text-[11px] font-medium text-muted-foreground uppercase">
                                        Date Range
                                    </label>
                                    <div className="grid grid-cols-2 gap-2">
                                        <Input
                                            type="date"
                                            value={dateFrom}
                                            onChange={(e) =>
                                                setDateFrom(e.target.value)
                                            }
                                            className="h-8.5 rounded-xl border-border/70 bg-muted/20 font-mono text-xs"
                                        />
                                        <Input
                                            type="date"
                                            value={dateTo}
                                            onChange={(e) =>
                                                setDateTo(e.target.value)
                                            }
                                            className="h-8.5 rounded-xl border-border/70 bg-muted/20 font-mono text-xs"
                                        />
                                    </div>
                                </div>

                                <div className="flex items-center justify-end gap-2 border-t border-border pt-3">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-8 rounded-lg text-muted-foreground"
                                        onClick={handleResetFilters}
                                    >
                                        Reset
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="h-8 rounded-lg px-4"
                                        onClick={() => {
                                            applyFiltersToServer();
                                            setIsFilterOpen(false);
                                        }}
                                    >
                                        Apply Filters
                                    </Button>
                                </div>
                            </PopoverContent>
                        </Popover>

                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    className="flex h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-3 text-sm font-medium text-muted-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] transition-colors hover:bg-muted hover:text-foreground"
                                >
                                    <ArrowUpDown className="h-4 w-4" />
                                    <span className="hidden sm:inline">
                                        {sort === 'date_desc'
                                            ? 'Sort by'
                                            : SORT_LABELS[sort]}
                                    </span>
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-48">
                                <DropdownMenuLabel className="text-xs text-muted-foreground">
                                    Sort by
                                </DropdownMenuLabel>
                                <DropdownMenuRadioGroup
                                    value={sort}
                                    onValueChange={(v) =>
                                        applyFiltersToServer({
                                            sort: v === 'date_desc' ? '' : v,
                                        })
                                    }
                                >
                                    {(
                                        Object.keys(SORT_LABELS) as SortKey[]
                                    ).map((key) => (
                                        <DropdownMenuRadioItem
                                            key={key}
                                            value={key}
                                        >
                                            {SORT_LABELS[key]}
                                        </DropdownMenuRadioItem>
                                    ))}
                                </DropdownMenuRadioGroup>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                {/* Date range presets; custom dates live in the filter popover */}
                <div
                    className="flex flex-wrap items-center gap-1.5"
                    role="group"
                    aria-label="Date range"
                >
                    {(
                        Object.keys(RANGE_LABELS) as Exclude<Range, 'custom'>[]
                    ).map((key) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={range === key}
                            onClick={() => selectRange(key)}
                            className={cn(
                                'h-7 rounded-full border px-3 text-xs font-medium transition-colors',
                                range === key
                                    ? 'border-primary/30 bg-primary/10 text-primary'
                                    : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground',
                            )}
                        >
                            {RANGE_LABELS[key]}
                        </button>
                    ))}
                    {range === 'custom' && (
                        <span className="h-7 rounded-full border border-primary/30 bg-primary/10 px-3 text-xs leading-7 font-medium text-primary">
                            {dateFrom ? formatDate(dateFrom) : 'Start'} –{' '}
                            {dateTo ? formatDate(dateTo) : 'today'}
                        </span>
                    )}
                </div>

                {/* Bulk selection bar */}
                {selectedIds.length > 0 && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-primary/25 bg-primary/5 px-4 py-2.5">
                        <span className="text-sm">
                            <span className="font-semibold text-primary">
                                {selectedIds.length}
                            </span>{' '}
                            selected
                        </span>
                        <div className="flex items-center gap-2">
                            <Select
                                value={bulkCategoryId}
                                onValueChange={setBulkCategoryId}
                            >
                                <SelectTrigger className="h-8 w-44 rounded-lg bg-card text-sm">
                                    <SelectValue placeholder="Categorize as…" />
                                </SelectTrigger>
                                <SelectContent>
                                    {categories.map((cat) => (
                                        <SelectItem key={cat.id} value={cat.id}>
                                            <CategoryOption category={cat} />
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Button
                                size="sm"
                                className="h-8 rounded-lg"
                                onClick={handleBulkCategorize}
                                disabled={!bulkCategoryId}
                            >
                                Apply
                            </Button>
                        </div>
                        <Button
                            size="sm"
                            variant="destructive"
                            className="h-8 rounded-lg"
                            onClick={handleBulkDelete}
                        >
                            Delete
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            className="ml-auto h-8 rounded-lg text-muted-foreground"
                            onClick={() => setSelectedIds([])}
                        >
                            Clear selection
                        </Button>
                    </div>
                )}

                {/* Table; "Load older" appends the next batch */}
                <InfiniteScroll
                    data="transactions"
                    manual
                    onlyNext
                    preserveUrl
                    next={({ hasMore, loading, fetch }) =>
                        hasMore ? (
                            <div className="flex justify-center border-t border-border pt-4">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="h-9 rounded-lg px-4"
                                    onClick={fetch}
                                    disabled={loading}
                                >
                                    {loading ? 'Loading…' : 'Load older'}
                                </Button>
                            </div>
                        ) : transactions.data.length > 0 ? (
                            <p className="border-t border-border pt-4 text-center text-sm text-muted-foreground">
                                {range === 'all'
                                    ? "That's everything."
                                    : `That's everything in ${range === 'custom' ? 'this range' : RANGE_LABELS[range].toLowerCase()}.`}
                            </p>
                        ) : null
                    }
                >
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm sm:min-w-[760px]">
                            <thead>
                                <tr className="text-sm text-muted-foreground">
                                    <th className="w-10 rounded-l-lg bg-muted py-2 pl-3">
                                        <input
                                            type="checkbox"
                                            aria-label="Select all shown"
                                            checked={allSelected}
                                            onChange={toggleAll}
                                            className="h-4 w-4 cursor-pointer rounded border-border accent-[var(--color-primary)]"
                                        />
                                    </th>
                                    <th className="bg-muted px-3 py-2 font-normal">
                                        Description
                                    </th>
                                    <th className="bg-muted px-3 py-2 font-normal">
                                        <SortHeader
                                            label="Amount"
                                            active={sort.startsWith('amount')}
                                            asc={sort === 'amount_asc'}
                                            onClick={() => toggleSort('amount')}
                                        />
                                    </th>
                                    <th className="hidden bg-muted px-3 py-2 font-normal sm:table-cell">
                                        Account
                                    </th>
                                    <th className="hidden bg-muted px-3 py-2 font-normal sm:table-cell">
                                        <SortHeader
                                            label="Date"
                                            active={sort.startsWith('date')}
                                            asc={sort === 'date_asc'}
                                            onClick={() => toggleSort('date')}
                                        />
                                    </th>
                                    <th className="hidden bg-muted px-3 py-2 font-normal sm:table-cell">
                                        Category
                                    </th>
                                    <th className="w-10 rounded-r-lg bg-muted py-2 pr-3" />
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-border">
                                {transactions.data.length > 0 ? (
                                    transactions.data.map((tx) => {
                                        const amount = signed(tx);
                                        const isSelected = selectedIds.includes(
                                            tx.id,
                                        );
                                        const Icon =
                                            tx.type === 'transfer'
                                                ? ArrowLeftRight
                                                : amount > 0
                                                  ? ArrowDownLeft
                                                  : ArrowUpRight;

                                        return (
                                            <tr
                                                key={tx.id}
                                                className={cn(
                                                    'group cursor-pointer transition-colors hover:bg-muted/50',
                                                    isSelected &&
                                                        'bg-primary/5',
                                                )}
                                                onClick={() =>
                                                    router.visit(
                                                        `/transactions/${tx.id}`,
                                                    )
                                                }
                                            >
                                                <td
                                                    className="py-3 pl-3"
                                                    onClick={(e) =>
                                                        e.stopPropagation()
                                                    }
                                                >
                                                    <input
                                                        type="checkbox"
                                                        aria-label={`Select ${tx.description}`}
                                                        checked={isSelected}
                                                        onChange={() =>
                                                            toggleSelection(
                                                                tx.id,
                                                            )
                                                        }
                                                        className="h-4 w-4 cursor-pointer rounded border-border accent-[var(--color-primary)]"
                                                    />
                                                </td>
                                                <td className="px-3 py-3">
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        <span
                                                            className="hidden h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border text-muted-foreground sm:flex"
                                                            style={
                                                                tx.category
                                                                    ?.color
                                                                    ? {
                                                                          color: tx
                                                                              .category
                                                                              .color,
                                                                      }
                                                                    : undefined
                                                            }
                                                        >
                                                            <Icon className="h-5 w-5" />
                                                        </span>
                                                        <div className="min-w-0">
                                                            <p className="flex max-w-[44vw] items-center gap-1.5 font-medium sm:max-w-xs">
                                                                <span className="truncate">
                                                                    {
                                                                        tx.description
                                                                    }
                                                                </span>
                                                                {tx.type ===
                                                                    'expense' &&
                                                                    Number(
                                                                        tx.refunded_cents ??
                                                                            0,
                                                                    ) > 0 && (
                                                                        <span className="shrink-0 rounded-md bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700 dark:text-emerald-400">
                                                                            {Number(
                                                                                tx.refunded_cents,
                                                                            ) >=
                                                                            Math.round(
                                                                                tx.amount *
                                                                                    100,
                                                                            )
                                                                                ? 'Refunded'
                                                                                : 'Part refunded'}
                                                                        </span>
                                                                    )}
                                                            </p>
                                                            {/* Phones: the hidden columns, condensed */}
                                                            <p className="max-w-[44vw] truncate text-xs text-muted-foreground sm:hidden">
                                                                {formatDate(
                                                                    tx.transaction_date,
                                                                )}
                                                                {' · '}
                                                                {tx.splits
                                                                    ?.length
                                                                    ? 'Split'
                                                                    : (tx
                                                                          .category
                                                                          ?.name ??
                                                                      'Uncategorized')}
                                                            </p>
                                                            {tx.splits &&
                                                                tx.splits
                                                                    .length >
                                                                    0 && (
                                                                    <p className="hidden text-xs text-muted-foreground sm:block">
                                                                        Split
                                                                        across{' '}
                                                                        {
                                                                            tx
                                                                                .splits
                                                                                .length
                                                                        }{' '}
                                                                        categories
                                                                    </p>
                                                                )}
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    className={cn(
                                                        'px-3 py-3 whitespace-nowrap tabular-nums',
                                                        amount > 0 &&
                                                            'text-emerald-600 dark:text-emerald-400',
                                                    )}
                                                >
                                                    {amount < 0 ? '-' : ''}
                                                    {formatCurrency(
                                                        tx.amount,
                                                        tx.account.currency,
                                                    )}
                                                </td>
                                                <td className="hidden px-3 py-3 whitespace-nowrap text-muted-foreground sm:table-cell">
                                                    {tx.account.name}
                                                </td>
                                                <td className="hidden px-3 py-3 whitespace-nowrap text-muted-foreground sm:table-cell">
                                                    {formatDate(
                                                        tx.transaction_date,
                                                    )}
                                                </td>
                                                <td className="hidden px-3 py-3 whitespace-nowrap sm:table-cell">
                                                    <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                                                        <span
                                                            className="h-2 w-2 rounded-full bg-border"
                                                            style={
                                                                tx.category
                                                                    ?.color
                                                                    ? {
                                                                          background:
                                                                              tx
                                                                                  .category
                                                                                  .color,
                                                                      }
                                                                    : undefined
                                                            }
                                                        />
                                                        {tx.category?.name ??
                                                            TYPE_LABEL[
                                                                tx.type
                                                            ] ??
                                                            tx.type}
                                                    </span>
                                                </td>
                                                <td
                                                    className="py-3 pr-3 text-center"
                                                    onClick={(e) =>
                                                        e.stopPropagation()
                                                    }
                                                >
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger
                                                            asChild
                                                        >
                                                            <button
                                                                type="button"
                                                                aria-label={`Actions for ${tx.description}`}
                                                                className="flex h-7 w-7 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                                            >
                                                                <MoreVertical className="h-4 w-4" />
                                                            </button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent
                                                            align="end"
                                                            className="w-48"
                                                        >
                                                            <DropdownMenuItem
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={`/transactions/${tx.id}`}
                                                                    className="cursor-pointer"
                                                                >
                                                                    <Eye className="mr-2 h-4 w-4 text-muted-foreground" />
                                                                    View details
                                                                </Link>
                                                            </DropdownMenuItem>
                                                            {/* Transfers and adjustments can't be edited: the income/expense form would turn them into income or spending. */}
                                                            {tx.type !==
                                                                'adjustment' &&
                                                                tx.type !==
                                                                    'transfer' && (
                                                                    <DropdownMenuItem
                                                                        asChild
                                                                    >
                                                                        <Link
                                                                            href={`/transactions/${tx.id}/edit`}
                                                                            className="cursor-pointer"
                                                                        >
                                                                            <Pencil className="mr-2 h-4 w-4 text-muted-foreground" />
                                                                            Edit
                                                                        </Link>
                                                                    </DropdownMenuItem>
                                                                )}
                                                            <DropdownMenuItem
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={`/transactions/create?duplicate_id=${tx.id}`}
                                                                    className="cursor-pointer"
                                                                >
                                                                    <Copy className="mr-2 h-4 w-4 text-muted-foreground" />
                                                                    Duplicate
                                                                </Link>
                                                            </DropdownMenuItem>
                                                            {tx.type ===
                                                                'expense' &&
                                                                Number(
                                                                    tx.refunded_cents ??
                                                                        0,
                                                                ) <
                                                                    Math.round(
                                                                        tx.amount *
                                                                            100,
                                                                    ) && (
                                                                    <DropdownMenuItem
                                                                        asChild
                                                                    >
                                                                        <Link
                                                                            href={`/transactions/create?refund_of=${tx.id}`}
                                                                            className="cursor-pointer"
                                                                        >
                                                                            <Undo2 className="mr-2 h-4 w-4 text-muted-foreground" />
                                                                            Record
                                                                            refund
                                                                        </Link>
                                                                    </DropdownMenuItem>
                                                                )}
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem
                                                                onClick={async () => {
                                                                    const ok =
                                                                        await confirm(
                                                                            {
                                                                                title: 'Delete this transaction?',
                                                                                description: `“${tx.description}” will be removed and the account balance adjusted. This cannot be undone.`,
                                                                            },
                                                                        );
                                                                    if (ok)
                                                                        router.delete(
                                                                            `/transactions/${tx.id}`,
                                                                        );
                                                                }}
                                                                className="cursor-pointer text-rose-600 focus:text-rose-600 dark:text-rose-400"
                                                            >
                                                                <Trash2 className="mr-2 h-4 w-4" />
                                                                Delete
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                </td>
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="py-16 text-center text-muted-foreground"
                                        >
                                            <FileText className="mx-auto mb-2 h-8 w-8 text-muted-foreground/40" />
                                            <p className="text-sm font-medium text-foreground">
                                                {range === '28d' ||
                                                range === 'month' ||
                                                range === '3m'
                                                    ? `Nothing in ${RANGE_LABELS[range].toLowerCase()}`
                                                    : 'No transactions found'}
                                            </p>
                                            <p className="mt-0.5 text-sm">
                                                Try a different tab, search or
                                                filter.
                                            </p>
                                            {range !== 'all' && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    className="mt-3 h-8 rounded-lg"
                                                    onClick={() =>
                                                        selectRange('all')
                                                    }
                                                >
                                                    Show all time
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </InfiniteScroll>
            </div>
            {dialog}
        </AppLayout>
    );
}

function SortHeader({
    label,
    active,
    asc,
    onClick,
}: {
    label: string;
    active: boolean;
    asc: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={cn(
                'inline-flex items-center gap-1 transition-colors hover:text-foreground',
                active && 'text-foreground',
            )}
            aria-label={`Sort by ${label.toLowerCase()}`}
        >
            {label}
            <ArrowUpDown
                className={cn(
                    'h-3.5 w-3.5',
                    active ? 'opacity-100' : 'opacity-40',
                    active && asc && 'rotate-180',
                )}
            />
        </button>
    );
}
