import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { AlertTriangle, ArrowLeft, Check, CheckCircle2, FileSpreadsheet, FileText, KeyRound, Loader2, Sparkles, Upload, XCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { KravioCard } from '@/components/dashboard/KravioCard';
import { PageTitle } from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';
import { type BreadcrumbItem } from '@/types';

interface Account {
  id: string;
  name: string;
  currency: string;
}

interface Props {
  accounts: Account[];
  importErrors: string[];
  selectedAccountId: string | null;
  pdfUsage: { plan: string; reads_used: number; reads_limit: number | null; max_pages: number | null };
}

type Field = 'date' | 'description' | 'amount' | 'debit' | 'credit' | 'type' | 'category';
type DateOrder = 'ymd' | 'dmy' | 'mdy';
type Mapping = Record<Field, number | null>;

interface Settings {
  has_header: boolean;
  mapping: Mapping;
  date_order: DateOrder;
  positive_is_expense: boolean;
}

type CategorySource = 'file' | 'history' | 'statement' | 'keyword';

const SUGGESTION_HINT: Record<Exclude<CategorySource, 'file'>, string> = {
  history: 'Suggested from how you filed this payee before',
  statement: 'Suggested while reading your statement',
  keyword: 'Suggested from the description',
};

type PreviewRow =
  | {
      line: number;
      ok: true;
      date: string;
      description: string;
      amount: number;
      type: 'income' | 'expense' | 'refund';
      category: string | null;
      /** Where the category comes from: the file's own column, or a suggestion. */
      category_source: CategorySource | null;
      /** Already in the account (or a skipped bill payment); only present when an account is selected. */
      duplicate?: boolean;
      /** Looks like a bill payment already recorded in the account (same amount, within 3 days). */
      bill_payment?: { description: string; date: string };
    }
  | { line: number; ok: false; error: string };

interface Preview {
  status: 'ready';
  source: 'csv' | 'spreadsheet' | 'pdf';
  /** PDFs only: whether the rows add up to the printed opening and closing balances (null if not printed). */
  reconciles: boolean | null;
  /** PDFs only: the currency the statement is in, if it says. */
  statement_currency: string | null;
  /**
   * PDFs only: the printed opening balance, dated the day before the first row. can_add: it can start the
   * chosen account. account_balance / difference: the account's balance that day, and the statement minus it.
   */
  opening_balance: {
    amount: number;
    date: string;
    can_add: boolean | null;
    account_balance: number | null;
    difference: number | null;
  } | null;
  /** Any file: the rows reach back before the account's opening balance, which can move back before them. */
  opening_shift: {
    date: string;
    amount: number;
    new_date: string;
    new_amount: number;
    rows: number;
    matches_statement: boolean | null;
  } | null;
  columns: string[];
  guess: { date_order_certain: boolean };
  settings: Settings;
  rows: PreviewRow[];
  summary: { total: number; valid: number; invalid: number; duplicates: number; bill_payments: number };
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Transactions', href: '/transactions' },
  { title: 'Import statement', href: '/import/transactions' },
];

const FIELDS: { key: Field; label: string; hint: string; required?: boolean }[] = [
  { key: 'date', label: 'Date', hint: 'When it happened', required: true },
  { key: 'description', label: 'Description', hint: 'Payee, narration or memo', required: true },
  { key: 'amount', label: 'Amount', hint: 'One column, negative = money out' },
  { key: 'debit', label: 'Debit / Money out', hint: 'If your bank splits amounts' },
  { key: 'credit', label: 'Credit / Money in', hint: 'If your bank splits amounts' },
  { key: 'type', label: 'Type', hint: 'e.g. "debit", "credit", "expense"' },
  { key: 'category', label: 'Category', hint: 'Optional — otherwise we suggest one' },
];

const DATE_ORDERS: { id: DateOrder; label: string }[] = [
  { id: 'dmy', label: 'Day first — 31/01/2026' },
  { id: 'mdy', label: 'Month first — 01/31/2026' },
  { id: 'ymd', label: 'Year first — 2026-01-31' },
];

const NONE = '__none__';

/** Same bank, same headers: a saved mapping is keyed by the header row. */
const storageKey = (columns: string[]) => `import-mapping:${columns.join('|').toLowerCase()}`;

function loadSaved(columns: string[]): Settings | null {
  try {
    const raw = localStorage.getItem(storageKey(columns));
    return raw ? (JSON.parse(raw) as Settings) : null;
  } catch {
    return null;
  }
}

function save(columns: string[], settings: Settings) {
  try {
    localStorage.setItem(storageKey(columns), JSON.stringify(settings));
  } catch {
    // Private mode / storage blocked: the user just maps again next time.
  }
}

/** How often to ask whether a PDF has been read yet. */
const POLL_MS = 2500;

const isPdf = (file: File | null) => !!file && file.name.toLowerCase().endsWith('.pdf');

function toFormData(
  file: File,
  accountId: string,
  settings: Settings | null,
  password: string,
  retry = false,
  addOpeningBalance = false,
  adjustBalance = false,
  moveOpening = false,
  importBillPayments = false,
): FormData {
  const form = new FormData();
  form.append('file', file);
  if (retry) form.append('retry', '1');
  if (addOpeningBalance) form.append('add_opening_balance', '1');
  if (adjustBalance) form.append('adjust_balance', '1');
  if (moveOpening) form.append('move_opening', '1');
  if (importBillPayments) form.append('import_bill_payments', '1');
  if (accountId) form.append('account_id', accountId);
  if (password) form.append('password', password);
  if (settings) {
    form.append('has_header', settings.has_header ? '1' : '0');
    form.append('date_order', settings.date_order);
    form.append('positive_is_expense', settings.positive_is_expense ? '1' : '0');
    (Object.keys(settings.mapping) as Field[]).forEach((field) => {
      form.append(`mapping[${field}]`, settings.mapping[field] === null ? '' : String(settings.mapping[field]));
    });
  }
  return form;
}

export default function Index({ accounts, importErrors, selectedAccountId, pdfUsage }: Props) {
  const [accountId, setAccountId] = useState(
    accounts.find((a) => a.id === selectedAccountId)?.id ?? accounts[0]?.id ?? '',
  );
  const [file, setFile] = useState<File | null>(null);
  const [settings, setSettings] = useState<Settings | null>(null);
  const [preview, setPreview] = useState<Preview | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [restored, setRestored] = useState(false);
  const [importing, setImporting] = useState(false);
  const [dragging, setDragging] = useState(false);
  /** A PDF is being read on the server; the preview is polled until it's ready. */
  const [reading, setReading] = useState(false);
  const [poll, setPoll] = useState(0);
  const [password, setPassword] = useState('');
  const [passwordDraft, setPasswordDraft] = useState('');
  const [needsPassword, setNeedsPassword] = useState(false);
  /** The last error was a plan limit, so offer the plans page. */
  const [hitPlanLimit, setHitPlanLimit] = useState(false);
  const [addOpeningBalance, setAddOpeningBalance] = useState(true);
  const [adjustBalance, setAdjustBalance] = useState(false);
  // On by default: left off, rows already counted in the opening balance are counted again.
  const [moveOpening, setMoveOpening] = useState(true);
  /** Rows that look like bills already recorded are skipped unless the user asks for them. */
  const [importBillPayments, setImportBillPayments] = useState(false);
  const requestId = useRef(0);
  const pollTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  /** Set by "Try again": the next preview asks the server to forget a failed PDF read. */
  const retryNext = useRef(false);

  const currency = accounts.find((a) => a.id === accountId)?.currency ?? 'USD';

  // Re-run the preview whenever the file, account or any mapping choice changes.
  useEffect(() => {
    if (!file) return;
    const id = ++requestId.current;
    const timer = setTimeout(() => {
      setLoading(true);
      const retry = retryNext.current;
      retryNext.current = false;
      axios
        .post<Preview | { status: 'processing' }>('/import/transactions/preview', toFormData(file, accountId, settings, password, retry, false, false, false, importBillPayments))
        .then(({ data }) => {
          if (id !== requestId.current) return;
          setError(null);
          setNeedsPassword(false);
          if (data.status === 'processing') {
            setReading(true);
            pollTimer.current = setTimeout(() => setPoll((n) => n + 1), POLL_MS);
            return;
          }
          setReading(false);
          setPreview(data);
          if (settings) return;

          // First look at this file: prefer a mapping saved for these exact headers,
          // then the server's guess. Ambiguous dates default to the browser's locale.
          // PDFs always come back with the same fixed columns, so there's nothing to restore.
          const saved = data.settings.has_header && data.source !== 'pdf' ? loadSaved(data.columns) : null;
          if (saved) {
            setRestored(true);
            setSettings(saved);
          } else {
            const order = !data.guess.date_order_certain && data.settings.date_order !== 'ymd' && navigator.language === 'en-US'
              ? 'mdy'
              : data.settings.date_order;
            setRestored(false);
            setSettings({ ...data.settings, date_order: order });
          }
        })
        .catch((err) => {
          if (id !== requestId.current) return;
          const errors = err?.response?.data?.errors as Record<string, string[]> | undefined;
          setReading(false);
          // The server names a PDF password problem separately so the page can ask for it.
          setNeedsPassword(!!errors?.password);
          setHitPlanLimit(!!errors?.plan);
          setError(errors?.file?.[0] ?? (errors ? Object.values(errors).flat()[0] : 'Could not read this file. Is it a bank statement?'));
        })
        .finally(() => id === requestId.current && setLoading(false));
    }, settings ? 300 : 0);

    return () => {
      clearTimeout(timer);
      if (pollTimer.current) clearTimeout(pollTimer.current);
    };
  }, [file, accountId, settings, password, poll, importBillPayments]);

  const chooseFile = (next: File | null) => {
    setFile(next);
    setSettings(null);
    setPreview(null);
    setError(null);
    setReading(false);
    setNeedsPassword(false);
    setHitPlanLimit(false);
    setPassword('');
    setPasswordDraft('');
    setAddOpeningBalance(true);
    setAdjustBalance(false);
    setMoveOpening(true);
    setImportBillPayments(false);
  };

  // The opening balance and gap differ per account: choices made for another account don't carry over.
  const chooseAccount = (next: string) => {
    setAccountId(next);
    setAddOpeningBalance(true);
    setAdjustBalance(false);
    setMoveOpening(true);
    setImportBillPayments(false);
  };

  const setMapping = (field: Field, value: string) =>
    settings && setSettings({ ...settings, mapping: { ...settings.mapping, [field]: value === NONE ? null : Number(value) } });

  const handleImport = () => {
    if (!file || !settings || !preview) return;
    if (settings.has_header && preview.source !== 'pdf') save(preview.columns, settings);
    router.post('/import/transactions', toFormData(file, accountId, settings, password, false, addingOpening, adjusting, movingOpening, importBillPayments), {
      forceFormData: true,
      onStart: () => setImporting(true),
      onFinish: () => setImporting(false),
      onSuccess: () => chooseFile(null),
    });
  };

  const mapping = settings?.mapping;
  const usesSignedAmount = mapping && mapping.amount !== null && mapping.type === null && mapping.debit === null && mapping.credit === null;
  const dateUncertain = preview && !preview.guess.date_order_certain && settings?.date_order !== 'ymd' && !restored;
  const toImport = preview?.summary.valid ?? 0;
  const fromPdf = preview?.source === 'pdf';
  const currencyMismatch = fromPdf && preview.statement_currency && preview.statement_currency !== currency;
  const opening = fromPdf && preview.opening_balance?.can_add ? preview.opening_balance : null;
  const addingOpening = !!opening && addOpeningBalance;
  const balanceCheck = fromPdf && preview.opening_balance?.account_balance != null ? preview.opening_balance : null;
  const gap = balanceCheck?.difference ? balanceCheck.difference : 0;
  const adjusting = gap !== 0 && adjustBalance;
  const shift = preview?.opening_shift ?? null;
  const movingOpening = !!shift && moveOpening;
  const canImport = toImport > 0 || addingOpening || adjusting;
  const dayLabel = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });

  const stepState = (done: boolean, current: boolean) => (done ? 'done' : current ? 'current' : 'todo') as 'done' | 'current' | 'todo';
  const steps = [
    { label: 'Choose file', state: stepState(!!preview, !preview) },
    fromPdf
      ? { label: 'Read statement', state: stepState(true, false) }
      : { label: 'Match columns', state: stepState(!!preview && toImport > 0, !!preview && toImport === 0) },
    { label: 'Review & import', state: stepState(false, !!preview && toImport > 0) },
  ];

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Import Transactions" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 p-4 sm:p-6 lg:px-8">
        <Link
          href="/transactions"
          className="inline-flex items-center gap-1.5 py-1 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
        >
          <ArrowLeft className="h-4 w-4" />
          Back to Transactions
        </Link>

        <div className="mt-3 border-b border-border pb-5">
          <PageTitle icon={Upload} title="Import transactions">
            Upload a statement from any bank: PDF, Excel or CSV. We read the transactions, and nothing is saved until you check the preview.
          </PageTitle>
        </div>

        <div className="mt-6 grid gap-6 lg:grid-cols-[220px_minmax(0,1fr)]">
          {/* Step rail, like AlignUI's transfer sequence */}
          <aside className="self-start rounded-2xl bg-muted/60 p-3 lg:sticky lg:top-20">
            <div className="px-2 pb-2 text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase">Import steps</div>
            <ol className="space-y-1">
              {steps.map((step, i) => (
                <li
                  key={step.label}
                  className={`flex h-9 items-center gap-2.5 rounded-lg px-2 text-sm ${
                    step.state === 'current' ? 'bg-card font-medium text-foreground shadow-xs' : step.state === 'done' ? 'text-foreground' : 'text-muted-foreground'
                  }`}
                >
                  <span
                    className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-medium ${
                      step.state === 'done'
                        ? 'bg-emerald-500 text-white'
                        : step.state === 'current'
                          ? 'bg-primary text-primary-foreground'
                          : 'border border-border bg-card text-muted-foreground'
                    }`}
                  >
                    {step.state === 'done' ? <Check className="h-3 w-3" /> : i + 1}
                  </span>
                  {step.label}
                </li>
              ))}
            </ol>
            <p className="mt-3 border-t border-border px-2 pt-3 text-xs text-muted-foreground">
              Rows already imported are spotted and skipped, so it&rsquo;s safe to upload an overlapping statement.
            </p>
          </aside>

          <div className="min-w-0 space-y-6">
        {importErrors.length > 0 && (
          <KravioCard innerClassName="p-4">
            <div className="flex items-start gap-2.5">
              <AlertTriangle className="h-4 w-4 text-amber-500 mt-0.5 shrink-0" />
              <div className="min-w-0">
                <p className="text-sm font-semibold">Some rows in your last import couldn&rsquo;t be read</p>
                <ul className="mt-1.5 space-y-0.5 text-xs text-muted-foreground font-mono">
                  {importErrors.map((e) => (
                    <li key={e} className="truncate">{e}</li>
                  ))}
                </ul>
              </div>
            </div>
          </KravioCard>
        )}

        {accounts.length === 0 && (
          <KravioCard innerClassName="p-5 text-sm">
            You need an account to import into.{' '}
            <Link href="/accounts/create" className="font-semibold text-primary hover:underline">
              Create one first
            </Link>
            .
          </KravioCard>
        )}

        {/* Step 1 — account and file */}
        <KravioCard innerClassName="p-5 sm:p-6">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <Label className="text-xs font-medium text-muted-foreground">Import into account</Label>
              <Select value={accountId} onValueChange={chooseAccount}>
                <SelectTrigger className="mt-1.5 h-10 rounded-xl text-xs bg-background/80 border-border/70">
                  <SelectValue placeholder="Select account" />
                </SelectTrigger>
                <SelectContent>
                  {accounts.map((account) => (
                    <SelectItem key={account.id} value={account.id} className="text-xs">
                      {account.name} ({account.currency})
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div>
              <Label htmlFor="file" className="text-xs font-medium text-muted-foreground">Statement file</Label>
              <label
                htmlFor="file"
                onDragOver={(e) => {
                  e.preventDefault();
                  setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={(e) => {
                  e.preventDefault();
                  setDragging(false);
                  chooseFile(e.dataTransfer.files?.[0] ?? null);
                }}
                className={`mt-1.5 flex h-10 cursor-pointer items-center gap-2 rounded-[10px] border border-dashed px-3 text-sm transition-colors ${
                  dragging ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/50'
                }`}
              >
                {isPdf(file) ? <FileText className="h-4 w-4 shrink-0 text-primary" /> : <FileSpreadsheet className="h-4 w-4 shrink-0 text-primary" />}
                <span className="truncate text-muted-foreground">
                  {file ? `${file.name} (${(file.size / 1024).toFixed(1)} KB)` : dragging ? 'Drop it here' : 'Choose or drop a PDF, Excel or CSV file…'}
                </span>
              </label>
              <input
                id="file"
                type="file"
                accept=".pdf,.xlsx,.xls,.ods,.csv,.tsv,.txt,application/pdf,text/csv"
                className="sr-only"
                onChange={(e) => {
                  chooseFile(e.target.files?.[0] ?? null);
                  e.target.value = ''; // so picking the same file again still triggers a change
                }}
              />
            </div>
          </div>
          {isPdf(file) && (
            <p className="mt-3 text-[11px] text-muted-foreground">
              PDF statements are read by our AI provider, Anthropic, to pull out the transactions. The file is deleted from our
              servers once it has been read; the transactions read from it are kept, encrypted, for 30 days so uploading it
              again is instant.
              {pdfUsage.reads_limit !== null && (
                <>
                  {' '}
                  <span className="font-medium text-foreground">
                    {Math.max(0, pdfUsage.reads_limit - pdfUsage.reads_used)} of {pdfUsage.reads_limit} PDF statements left this month
                  </span>{' '}
                  on the {pdfUsage.plan} plan
                  {pdfUsage.max_pages !== null && <> (up to {pdfUsage.max_pages} pages each)</>}.{' '}
                  <Link href="/settings/billing" className="text-primary hover:underline">
                    Plans
                  </Link>
                </>
              )}
            </p>
          )}
          {error && (
            <p className="mt-3 flex flex-wrap items-center gap-1.5 text-xs text-destructive">
              <XCircle className="h-3.5 w-3.5" /> {error}
              {hitPlanLimit && (
                <Link href="/settings/billing" className="ml-1 font-semibold text-primary hover:underline">
                  See plans
                </Link>
              )}
              {isPdf(file) && !needsPassword && !hitPlanLimit && (
                <button
                  type="button"
                  disabled={loading}
                  onClick={() => {
                    retryNext.current = true;
                    setError(null);
                    setPoll((n) => n + 1);
                  }}
                  className="ml-1 font-semibold text-primary hover:underline disabled:opacity-50"
                >
                  Try again
                </button>
              )}
            </p>
          )}
          {needsPassword && (
            <form
              className="mt-3 flex flex-wrap items-center gap-2"
              onSubmit={(e) => {
                e.preventDefault();
                setPassword(passwordDraft);
                // Same password again (e.g. after a typo fix that wasn't) still retries.
                setPoll((n) => n + 1);
              }}
            >
              <KeyRound className="h-4 w-4 text-muted-foreground" />
              <Input
                type="password"
                autoComplete="off"
                value={passwordDraft}
                onChange={(e) => setPasswordDraft(e.target.value)}
                placeholder="PDF password"
                className="h-9 w-56 rounded-lg text-xs"
                autoFocus
              />
              <Button type="submit" size="sm" variant="outline" className="rounded-lg text-xs" disabled={!passwordDraft || loading}>
                Unlock
              </Button>
              <span className="w-full text-[11px] text-muted-foreground">
                Banks often use part of your account number or date of birth. It&rsquo;s only used to open the file and is never stored.
              </span>
            </form>
          )}
        </KravioCard>

        {reading && (
          <KravioCard innerClassName="flex items-start gap-3 p-5 sm:p-6">
            <Loader2 className="mt-0.5 h-4 w-4 shrink-0 animate-spin text-primary" />
            <div>
              <p className="text-sm font-semibold">Reading your statement…</p>
              <p className="mt-0.5 text-xs text-muted-foreground">
                This usually takes under a minute; long statements can take a few. You can leave this page open, and the
                preview appears here when it&rsquo;s done.
              </p>
            </div>
          </KravioCard>
        )}

        {fromPdf && (
          <KravioCard innerClassName="p-4">
            <div className="flex items-start gap-2.5">
              {preview.reconciles === false || currencyMismatch || gap !== 0 ? (
                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
              ) : (
                <Sparkles className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
              )}
              <div className="min-w-0 space-y-1 text-xs">
                <p className="text-sm font-semibold">Read from your PDF</p>
                {preview.reconciles === true && (
                  <p className="text-muted-foreground">
                    The transactions add up to the opening and closing balances on the statement, so none look missing. Still,
                    give the rows a quick look before importing.
                  </p>
                )}
                {preview.reconciles === false && (
                  <p className="text-amber-700 dark:text-amber-400">
                    These transactions don&rsquo;t add up to the statement&rsquo;s opening and closing balances, so some may be
                    missing or misread. Compare them with your statement before importing.
                  </p>
                )}
                {preview.reconciles === null && (
                  <p className="text-muted-foreground">Check the rows against your statement before importing.</p>
                )}
                {currencyMismatch && (
                  <p className="text-amber-700 dark:text-amber-400">
                    This statement is in {preview.statement_currency}, but the account you&rsquo;re importing into uses {currency}.
                  </p>
                )}
                {balanceCheck && gap === 0 && (
                  <p className="text-muted-foreground">
                    The statement&rsquo;s opening balance matches this account&rsquo;s balance on {dayLabel(balanceCheck.date)}.
                  </p>
                )}
                {balanceCheck && gap !== 0 && (
                  <>
                    <p className="text-amber-700 dark:text-amber-400">
                      On {dayLabel(balanceCheck.date)} this account shows {formatCurrency(balanceCheck.account_balance ?? 0, currency)}, but the
                      statement says {formatCurrency(balanceCheck.amount, currency)}: {formatCurrency(Math.abs(gap), currency)}{' '}
                      {gap > 0 ? 'short' : 'over'}. A statement that wasn&rsquo;t imported, or a transaction entered by hand and imported
                      again, usually explains it.
                    </p>
                    <label className="flex items-start gap-2 pt-2">
                      <Switch checked={adjustBalance} onCheckedChange={setAdjustBalance} />
                      <span>
                        <span className="font-medium text-foreground">
                          Add a balance adjustment of {gap > 0 ? '+' : '−'}
                          {formatCurrency(Math.abs(gap), currency)}
                        </span>
                        <span className="block text-muted-foreground">
                          Booked as uncategorized {gap > 0 ? 'income' : 'spending'} on {dayLabel(balanceCheck.date)}, so the balance
                          matches your bank.
                        </span>
                      </span>
                    </label>
                  </>
                )}
                {opening && (
                  <label className="flex items-start gap-2 pt-2">
                    <Switch checked={addOpeningBalance} onCheckedChange={setAddOpeningBalance} />
                    <span>
                      <span className="font-medium text-foreground">Start the account from the opening balance ({formatCurrency(opening.amount, currency)})</span>
                      <span className="block text-muted-foreground">
                        This account has nothing before this statement, so without it the balance would miss what the account held on day one.
                      </span>
                    </span>
                  </label>
                )}
              </div>
            </div>
          </KravioCard>
        )}

        {shift && (
          <KravioCard innerClassName="p-4">
            <div className="flex items-start gap-2.5">
              <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
              <div className="min-w-0 space-y-1 text-xs">
                <p className="text-sm font-semibold">
                  {shift.rows} row{shift.rows === 1 ? ' is' : 's are'} from before this account&rsquo;s opening balance
                </p>
                <p className="text-muted-foreground">
                  The account was opened with {formatCurrency(shift.amount, currency)} on {dayLabel(shift.date)}, which already
                  includes everything before that day. Added on top, these rows would be counted twice.
                </p>
                <label className="flex items-start gap-2 pt-2">
                  <Switch checked={moveOpening} onCheckedChange={setMoveOpening} />
                  <span>
                    <span className="font-medium text-foreground">
                      Move the opening balance to {dayLabel(shift.new_date)} as {formatCurrency(shift.new_amount, currency)}
                    </span>
                    <span className="block text-muted-foreground">
                      Your balance on {dayLabel(shift.date)}, and today, stays the same.
                      {shift.matches_statement === true && ' This matches the statement’s opening balance.'}
                      {shift.matches_statement === false &&
                        ' This differs from the statement’s opening balance: transactions between this statement and the opening balance haven’t been imported yet.'}
                    </span>
                  </span>
                </label>
              </div>
            </div>
          </KravioCard>
        )}

        {/* Step 2 — mapping */}
        {preview && settings && mapping && !fromPdf && (
          <KravioCard innerClassName="p-5 sm:p-6 space-y-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h2 className="text-sm font-semibold tracking-tight">Match your columns</h2>
                <p className="text-xs text-muted-foreground mt-0.5">
                  {restored
                    ? 'Using the mapping you saved last time for this bank’s format.'
                    : 'We guessed from the headers. Adjust anything that looks wrong — the preview updates as you go.'}
                </p>
              </div>
              <label className="flex items-center gap-2 text-xs">
                <Switch
                  checked={settings.has_header}
                  onCheckedChange={(v) => setSettings({ ...settings, has_header: v })}
                />
                First row is headers
              </label>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
              {FIELDS.map((field) => (
                <div key={field.key}>
                  <Label className="text-xs font-medium">
                    {field.label}
                    {field.required && <span className="text-destructive"> *</span>}
                  </Label>
                  <Select value={mapping[field.key] === null ? NONE : String(mapping[field.key])} onValueChange={(v) => setMapping(field.key, v)}>
                    <SelectTrigger className="mt-1 h-9 rounded-lg text-xs bg-background/80 border-border/70">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={NONE} className="text-xs text-muted-foreground">— Not in file —</SelectItem>
                      {preview.columns.map((col, i) => (
                        <SelectItem key={i} value={String(i)} className="text-xs">
                          {col || `Column ${i + 1}`}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <p className="text-[11px] text-muted-foreground mt-0.5">{field.hint}</p>
                </div>
              ))}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 border-t border-border/40 pt-4">
              <div>
                <Label className="text-xs font-medium flex items-center gap-1.5">
                  Date format
                  {dateUncertain && (
                    <span className="inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-amber-600 dark:text-amber-400">
                      <AlertTriangle className="h-3 w-3" /> Please confirm
                    </span>
                  )}
                </Label>
                <Select value={settings.date_order} onValueChange={(v) => setSettings({ ...settings, date_order: v as DateOrder })}>
                  <SelectTrigger className="mt-1 h-9 rounded-lg text-xs bg-background/80 border-border/70">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {DATE_ORDERS.map((o) => (
                      <SelectItem key={o.id} value={o.id} className="text-xs">{o.label}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {dateUncertain && (
                  <p className="text-[11px] text-muted-foreground mt-0.5">
                    Every date in this file works either way (e.g. 03/04 could be 3 April or March 4). Check the preview.
                  </p>
                )}
              </div>
              {usesSignedAmount && (
                <label className="flex items-start gap-2 text-xs self-center">
                  <Switch
                    checked={settings.positive_is_expense}
                    onCheckedChange={(v) => setSettings({ ...settings, positive_is_expense: v })}
                  />
                  <span>
                    Positive amounts are spending
                    <span className="block text-[11px] text-muted-foreground">Common on credit card statements</span>
                  </span>
                </label>
              )}
            </div>
          </KravioCard>
        )}

        {/* Step 3 — preview and import */}
        {preview && (
          <KravioCard innerClassName="p-0 overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/50 px-5 py-4">
              <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                <span className="flex items-center gap-1.5 font-semibold text-foreground">
                  {loading ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <CheckCircle2 className="h-3.5 w-3.5 text-emerald-500" />}
                  {toImport} to import
                </span>
                {preview.summary.duplicates > 0 && (
                  <span className="text-muted-foreground">{preview.summary.duplicates} already imported (skipped)</span>
                )}
                {preview.summary.bill_payments > 0 && (
                  <span className="text-muted-foreground">
                    {preview.summary.bill_payments} already recorded as {preview.summary.bill_payments === 1 ? 'a bill' : 'bills'}{' '}
                    {importBillPayments ? '(importing)' : '(skipped)'}
                    {' · '}
                    <button
                      type="button"
                      onClick={() => setImportBillPayments((v) => !v)}
                      className="font-medium text-primary hover:underline"
                    >
                      {importBillPayments ? 'Skip them' : 'Import them anyway'}
                    </button>
                  </span>
                )}
                {preview.summary.invalid > 0 && (
                  <span className="text-amber-600 dark:text-amber-400">{preview.summary.invalid} can&rsquo;t be read</span>
                )}
              </div>
              <Button
                onClick={handleImport}
                disabled={importing || loading || !canImport || !accountId}
                className="rounded-xl text-xs px-5 font-semibold gap-1.5"
              >
                {importing ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Upload className="h-3.5 w-3.5" />}
                {importing
                  ? 'Importing…'
                  : toImport === 0 && addingOpening
                    ? 'Add opening balance'
                    : toImport === 0 && adjusting
                      ? 'Add balance adjustment'
                    : `Import ${toImport} transaction${toImport === 1 ? '' : 's'}`}
              </Button>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-xs">
                <thead className="bg-muted/40 text-muted-foreground">
                  <tr>
                    <th className="px-4 py-2 text-left font-medium w-12">Row</th>
                    <th className="px-4 py-2 text-left font-medium">Date</th>
                    <th className="px-4 py-2 text-left font-medium">Description</th>
                    <th className="px-4 py-2 text-left font-medium">Category</th>
                    <th className="px-4 py-2 text-right font-medium">Amount</th>
                  </tr>
                </thead>
                <tbody className={loading ? 'opacity-60 transition-opacity' : 'transition-opacity'}>
                  {preview.rows.map((row) =>
                    row.ok ? (
                      <tr key={row.line} className={`border-t border-border/40 ${row.duplicate ? 'text-muted-foreground opacity-60' : ''}`}>
                        <td className="px-4 py-2 text-muted-foreground font-mono">{row.line}</td>
                        <td className="px-4 py-2 font-mono whitespace-nowrap">
                          {new Date(`${row.date}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })}
                        </td>
                        <td className="px-4 py-2 max-w-[18rem] truncate">
                          {row.description}
                          {row.duplicate && !row.bill_payment && (
                            <span className="ml-2 rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium">Already imported</span>
                          )}
                          {row.bill_payment && (
                            <span
                              className="ml-2 rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium"
                              title={`Recorded as ${row.bill_payment.description} on ${new Date(`${row.bill_payment.date}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })}`}
                            >
                              Bill already recorded
                            </span>
                          )}
                        </td>
                        <td className="px-4 py-2">
                          {row.category ? (
                            <span
                              className="inline-flex items-center gap-1"
                              title={row.category_source && row.category_source !== 'file' ? SUGGESTION_HINT[row.category_source] : undefined}
                            >
                              {row.category}
                              {row.category_source && row.category_source !== 'file' && (
                                <Sparkles className="h-3 w-3 text-primary/70" aria-label="Suggested" />
                              )}
                            </span>
                          ) : (
                            <span className="text-muted-foreground">Uncategorized</span>
                          )}
                        </td>
                        <td
                          className={`px-4 py-2 text-right font-mono tabular-nums whitespace-nowrap ${
                            row.type === 'expense' ? 'text-foreground' : 'text-emerald-600 dark:text-emerald-400'
                          }`}
                          title={row.type === 'refund' ? 'Refund: comes off this category’s spending' : undefined}
                        >
                          {row.type === 'expense' ? '−' : '+'}
                          {formatCurrency(row.amount, currency)}
                        </td>
                      </tr>
                    ) : (
                      <tr key={row.line} className="border-t border-border/40 bg-destructive/5">
                        <td className="px-4 py-2 text-muted-foreground font-mono">{row.line}</td>
                        <td colSpan={4} className="px-4 py-2 text-destructive">
                          <span className="inline-flex items-center gap-1.5">
                            <XCircle className="h-3.5 w-3.5" /> {row.error} — this row will be skipped
                          </span>
                        </td>
                      </tr>
                    ),
                  )}
                </tbody>
              </table>
            </div>
            {preview.summary.total > preview.rows.length && (
              <p className="border-t border-border/40 px-5 py-2.5 text-[11px] text-muted-foreground">
                Showing the first {preview.rows.length} of {preview.summary.total} rows.
              </p>
            )}
          </KravioCard>
        )}
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
