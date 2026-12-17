import { Head, useForm, Link } from '@inertiajs/react';
import { Split as SplitIcon, Receipt } from 'lucide-react';
import React, { useState } from 'react';

import { CategoryOption } from '@/components/category-icon';
import { CategorySuggestionHint } from '@/components/category-suggestion-hint';
import { FormFooter, FormShell } from '@/components/form-shell';
import { type ReceiptDraft, ReceiptScanner } from '@/components/receipt-scanner';
import { type RefundPurchase, useRefundLink } from '@/components/refund-of-notice';
import { TransactionTypePicker, categoryTypeFor, type EntryType } from '@/components/transaction-type-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCategorySuggestion } from '@/hooks/use-category-suggestion';
import AppLayout from '@/layouts/app-layout';
import { todayLocal } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';

function prefillAccount(accounts: Array<{ id: string | number }>, param: string): string | undefined {
  if (typeof window === 'undefined') return undefined;
  const wanted = new URLSearchParams(window.location.search).get(param);
  const match = accounts.find((a) => String(a.id) === wanted);
  return match ? String(match.id) : undefined;
}

interface Account {
  id: string;
  name: string;
  currency: string;
}

interface Category {
  id: string;
  name: string;
  type: string;
}

interface Duplicate {
  account_id: string;
  category_id: string | null;
  type: EntryType;
  amount: number;
  description: string;
  notes: string | null;
  tags: string;
  splits: Array<{ category_id: string; amount: number; description: string }>;
}

interface Props {
  accounts: Account[];
  categories: Category[];
  /** Set when opened from "Duplicate": the source transaction's fields. */
  duplicate?: Duplicate | null;
  /** Set when opened from a purchase's "Record refund". */
  refundOf?: RefundPurchase | null;
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Transactions', href: '/transactions' },
  { title: 'Add Transaction', href: '/transactions/create' },
];

export default function Create({ accounts, categories, duplicate = null, refundOf: purchase = null }: Props) {
  const dupAccount = duplicate && accounts.some((a) => a.id === duplicate.account_id) ? duplicate.account_id : undefined;
  // A refund goes back to the purchase's account, or another in its currency.
  const purchaseAccount = purchase
    ? (accounts.find((a) => a.id === purchase.account_id) ?? accounts.find((a) => a.currency === purchase.currency))?.id
    : undefined;
  const { data, setData, post, processing, errors } = useForm({
    // ?account_id= from an account page; ignored unless it's one of yours.
    // A refund of a purchase never falls back to an account in another currency.
    account_id: purchase ? (purchaseAccount ?? '') : (dupAccount ?? prefillAccount(accounts, 'account_id') ?? accounts[0]?.id ?? ''),
    category_id: purchase ? (purchase.category_id ?? '') : (duplicate?.category_id ?? ''),
    type: (purchase ? 'refund' : (duplicate?.type ?? 'expense')) as EntryType,
    amount: purchase ? String(purchase.left) : duplicate ? String(duplicate.amount) : '',
    description: purchase ? `Refund: ${purchase.description}` : (duplicate?.description ?? ''),
    refund_of_id: purchase?.id ?? '',
    transaction_date: todayLocal(),
    notes: duplicate?.notes ?? '',
    receipt: null as File | null,
    tags: duplicate?.tags ?? '',
    is_split: (duplicate?.splits.length ?? 0) > 0,
    splits: (duplicate?.splits ?? []).map((sp) => ({ category_id: sp.category_id, amount: String(sp.amount), description: sp.description })) as Array<{
      category_id: string;
      amount: string;
      description: string;
    }>,
  });
  const { setType, accountOptions, notice: refundNotice } = useRefundLink(purchase, accounts, data, setData, errors.refund_of_id);

  const selectedAccount = accounts.find((a) => a.id === data.account_id) ?? accounts[0] ?? null;
  const currencySymbol = selectedAccount
    ? new Intl.NumberFormat('en-US', { style: 'currency', currency: selectedAccount.currency, minimumFractionDigits: 0 })
        .formatToParts(0)
        .find((p) => p.type === 'currency')?.value ?? selectedAccount.currency
    : '$';

  // The currency printed on a scanned receipt, to warn when the account is in another.
  const [receiptCurrency, setReceiptCurrency] = useState<string | null>(null);

  const applyReceipt = (draft: ReceiptDraft, file: File) => {
    setReceiptCurrency(draft.currency);
    setData((prev) => {
      const current = accounts.find((a) => a.id === prev.account_id);
      // The account it was paid from when the receipt tells; otherwise move to
      // an account in the receipt's currency when the chosen one isn't.
      const paidFrom = draft.account_id ? accounts.find((a) => a.id === draft.account_id) : undefined;
      const sameCurrency =
        draft.currency && current?.currency !== draft.currency ? accounts.find((a) => a.currency === draft.currency) : undefined;
      const category = draft.category_id && categories.some((c) => c.id === draft.category_id) ? draft.category_id : null;

      return {
        ...prev,
        account_id: paidFrom?.id ?? sameCurrency?.id ?? prev.account_id,
        type: draft.type,
        // Refunds and purchases both take spending categories.
        category_id: category ?? (prev.type === 'income' ? '' : prev.category_id),
        description: draft.description ?? prev.description,
        amount: draft.amount !== null ? String(draft.amount) : prev.amount,
        transaction_date: draft.date ?? prev.transaction_date,
        notes: draft.notes ?? prev.notes,
        receipt: file,
      };
    });
  };

  const filteredCategories = categories.filter((cat) => cat.type === categoryTypeFor(data.type));
  const suggestedFrom = useCategorySuggestion({
    description: data.description,
    type: categoryTypeFor(data.type),
    categoryId: data.category_id,
    categories: filteredCategories,
    setCategoryId: (id) => setData('category_id', id),
  });


  const addSplit = () => {
    setData('splits', [...data.splits, { category_id: '', amount: '', description: '' }]);
  };

  const removeSplit = (index: number) => {
    setData('splits', data.splits.filter((_, i) => i !== index));
  };

  const updateSplit = (index: number, field: string, value: string) => {
    const newSplits = [...data.splits];
    newSplits[index] = { ...newSplits[index], [field]: value };
    setData('splits', newSplits);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/transactions');
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Add Transaction" />

      <FormShell icon={Receipt} title={duplicate ? 'Duplicate transaction' : 'Add Transaction'} description={duplicate ? `Copy of “${duplicate.description}”, dated today. Change anything before saving.` : 'Record a new income, expense, or category split in your ledger.'} backHref="/transactions" backLabel="Back to Transactions">
          <form onSubmit={handleSubmit} className="space-y-6">
            {/* A refund of a purchase is already filled in from the purchase. */}
            {!purchase && <ReceiptScanner onDraft={applyReceipt} />}

            {receiptCurrency && selectedAccount && receiptCurrency !== selectedAccount.currency && (
              <p className="text-xs text-amber-600 dark:text-amber-400">
                The receipt is in {receiptCurrency}, but {selectedAccount.name} is in {selectedAccount.currency}. Choose a {receiptCurrency} account, or
                change the amount to what was charged in {selectedAccount.currency}.
              </p>
            )}

            <TransactionTypePicker value={data.type} onChange={setType} />

            {refundNotice}

            {/* Account and Category row */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="account_id" className="text-xs font-medium text-muted-foreground">
                  Account
                </Label>
                <Select value={data.account_id} onValueChange={(value) => setData('account_id', value)}>
                  <SelectTrigger className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.account_id ? 'border-destructive' : 'border-border/70'}`}>
                    <SelectValue placeholder="Select account" />
                  </SelectTrigger>
                  <SelectContent>
                    {accountOptions.map((account) => (
                      <SelectItem key={account.id} value={account.id} className="text-xs">
                        {account.name} <span className="text-muted-foreground font-mono">({account.currency})</span>
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {errors.account_id && <p className="text-destructive text-xs mt-1">{errors.account_id}</p>}
              </div>

              {!data.is_split && (
                <div>
                  <Label htmlFor="category_id" className="text-xs font-medium text-muted-foreground">
                    Category
                  </Label>
                  <Select value={data.category_id} onValueChange={(value) => setData('category_id', value)}>
                    <SelectTrigger className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.category_id ? 'border-destructive' : 'border-border/70'}`}>
                      <SelectValue placeholder="Select category" />
                    </SelectTrigger>
                    <SelectContent>
                      {filteredCategories.map((category) => (
                        <SelectItem key={category.id} value={category.id} className="text-xs">
                          <CategoryOption category={category} />
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  {errors.category_id && <p className="text-destructive text-xs mt-1">{errors.category_id}</p>}
                  <CategorySuggestionHint matched={suggestedFrom} />
                </div>
              )}
            </div>

            {/* Amount and Date */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="amount" className="text-xs font-medium text-muted-foreground">
                  Amount
                </Label>
                <div className="relative mt-1.5">
                  <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-muted-foreground font-mono text-sm pointer-events-none">
                    {currencySymbol}
                  </span>
                  <Input
                    id="amount"
                    type="number"
                    step="0.01"
                    value={data.amount}
                    onChange={(e) => setData('amount', e.target.value)}
                    placeholder="0.00"
                    style={{ paddingLeft: `calc(0.875rem + ${currencySymbol.length}ch + 0.375rem)` }}
                    className={`h-10 font-mono text-sm rounded-xl bg-background/80 ${errors.amount ? 'border-destructive' : 'border-border/70'}`}
                  />
                </div>
                {errors.amount && <p className="text-destructive text-xs mt-1">{errors.amount}</p>}
              </div>

              <div>
                <Label htmlFor="transaction_date" className="text-xs font-medium text-muted-foreground">
                  Date
                </Label>
                <Input
                  id="transaction_date"
                  type="date"
                  value={data.transaction_date}
                  onChange={(e) => setData('transaction_date', e.target.value)}
                  className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.transaction_date ? 'border-destructive' : 'border-border/70'}`}
                />
                {errors.transaction_date && <p className="text-destructive text-xs mt-1">{errors.transaction_date}</p>}
              </div>
            </div>

            {/* Description */}
            <div>
              <Label htmlFor="description" className="text-xs font-medium text-muted-foreground">
                Description
              </Label>
              <Input
                id="description"
                value={data.description}
                onChange={(e) => setData('description', e.target.value)}
                placeholder="e.g., Grocery store, Monthly rent, Client invoice"
                className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.description ? 'border-destructive' : 'border-border/70'}`}
              />
              {errors.description && <p className="text-destructive text-xs mt-1">{errors.description}</p>}
            </div>

            {/* Split Transactions Section (a refund goes back to one category) */}
            {data.type !== 'refund' && (
            <div className="pt-2">
              <div className="flex items-center justify-between mb-2">
                <Label className="text-xs font-medium text-muted-foreground flex items-center gap-1.5">
                  <SplitIcon className="h-3.5 w-3.5" />
                  Split Across Multiple Categories
                </Label>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-7 text-xs rounded-lg border-border/70"
                  onClick={() => {
                    setData('is_split', !data.is_split);
                    if (!data.is_split && data.splits.length === 0) {
                      addSplit();
                    }
                  }}
                >
                  {data.is_split ? 'Remove Split' : '+ Split Category'}
                </Button>
              </div>

              {data.is_split && (
                <div className="space-y-2.5 rounded-xl border border-border/60 bg-muted/20 p-3.5">
                  {data.splits.map((split, index) => (
                    <div key={index} className="flex gap-2 items-center">
                      <div className="flex-1">
                        <Select
                          value={split.category_id}
                          onValueChange={(value) => updateSplit(index, 'category_id', value)}
                        >
                          <SelectTrigger className="h-9 rounded-lg text-xs bg-background">
                            <SelectValue placeholder="Category" />
                          </SelectTrigger>
                          <SelectContent>
                            {filteredCategories.map((category) => (
                              <SelectItem key={category.id} value={category.id} className="text-xs">
                                <CategoryOption category={category} />
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      </div>
                      <div className="relative w-32">
                        <span className="absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground font-mono text-xs pointer-events-none">
                          {currencySymbol}
                        </span>
                        <Input
                          type="number"
                          step="0.01"
                          placeholder="0.00"
                          value={split.amount}
                          onChange={(e) => updateSplit(index, 'amount', e.target.value)}
                          style={{ paddingLeft: `calc(0.625rem + ${currencySymbol.length}ch + 0.25rem)` }}
                          className="h-9 font-mono text-xs rounded-lg bg-background"
                        />
                      </div>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="h-9 w-9 text-muted-foreground hover:text-destructive shrink-0"
                        onClick={() => removeSplit(index)}
                      >
                        ×
                      </Button>
                    </div>
                  ))}
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="h-7 text-[11px] rounded-lg border-dashed border-border/80"
                    onClick={addSplit}
                  >
                    + Add Category Split
                  </Button>
                </div>
              )}
            </div>
            )}

            {/* Notes & Tags */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="tags" className="text-xs font-medium text-muted-foreground">
                  Tags (Optional)
                </Label>
                <Input
                  id="tags"
                  value={data.tags}
                  onChange={(e) => setData('tags', e.target.value)}
                  placeholder="e.g., tax, subscription, travel"
                  className="mt-1.5 h-10 rounded-xl text-xs bg-background/80 border-border/70"
                />
                <p className="text-[11px] text-muted-foreground mt-1">Comma-separated tags</p>
              </div>

              <div>
                <Label htmlFor="receipt" className="text-xs font-medium text-muted-foreground">
                  Receipt / Invoice (Optional)
                </Label>
                <Input
                  id="receipt"
                  type="file"
                  accept="image/*,.pdf"
                  onChange={(e) => setData('receipt', e.target.files?.[0] || null)}
                  className="mt-1.5 h-10 rounded-xl text-xs bg-background/80 border-border/70 cursor-pointer file:text-xs file:font-medium"
                />
                <p className="text-[11px] text-muted-foreground mt-1">
                  {data.receipt ? `Attached: ${data.receipt.name}` : 'PNG, JPG or PDF up to 5MB'}
                </p>
                {errors.receipt && <p className="text-destructive text-xs mt-1">{errors.receipt}</p>}
              </div>
            </div>

            <div>
              <Label htmlFor="notes" className="text-xs font-medium text-muted-foreground">
                Notes (Optional)
              </Label>
              <Textarea
                id="notes"
                value={data.notes}
                onChange={(e) => setData('notes', e.target.value)}
                placeholder="Additional notes about this transaction"
                rows={2}
                className="mt-1.5 rounded-xl text-xs bg-background/80 border-border/70"
              />
            </div>

            {/* Submit Actions */}
            <FormFooter>
              <Button type="submit" disabled={processing} className="rounded-xl px-5 text-xs font-semibold shadow-xs">
                {processing ? 'Adding Transaction...' : 'Add Transaction'}
              </Button>
              <Button type="button" variant="outline" asChild className="rounded-xl px-4 text-xs border-border/70">
                <Link href="/transactions">Cancel</Link>
              </Button>
            </FormFooter>
          </form>
        </FormShell>
    </AppLayout>
  );
}
