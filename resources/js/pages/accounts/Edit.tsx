import { Head, useForm, Link } from '@inertiajs/react';
import { Wallet } from 'lucide-react';
import React from 'react';

import { FormFooter, FormShell } from '@/components/form-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';
import { type BreadcrumbItem } from '@/types';

interface Account {
  id: number;
  name: string;
  type: string;
  balance: number;
  currency: string;
  description: string | null;
}

interface Props {
  account: Account;
  /** Signed: below zero is an overdraft or money owed. The balance at the end of `date`. */
  openingBalance: { amount: number; date: string } | null;
  /** The opening balance can't be dated after this. */
  firstTransactionDate: string | null;
  currencies?: Array<{ value: string; label: string; symbol: string }>;
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Accounts', href: '/accounts' },
  { title: 'Edit Account', href: '#' },
];

/** A day as YYYY-MM-DD in the user's own time zone (toISOString would give the UTC day). */
function localDay(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Where a new opening balance goes: the day before the first transaction, or today. */
function defaultOpeningDate(firstTransactionDate: string | null): string {
  if (!firstTransactionDate) return localDay(new Date());
  const day = new Date(`${firstTransactionDate}T00:00:00`);
  day.setDate(day.getDate() - 1);
  return localDay(day);
}

export default function Edit({ account, openingBalance, firstTransactionDate, currencies = [] }: Props) {
  const { data, setData, put, processing, errors } = useForm({
    name: account.name,
    type: account.type,
    currency: account.currency,
    description: account.description || '',
  });

  // Saved on its own: the balance follows from it and the transactions.
  const opening = useForm({
    amount: openingBalance ? openingBalance.amount.toString() : '',
    date: openingBalance?.date ?? defaultOpeningDate(firstTransactionDate),
  });
  const saveOpening = (e: React.FormEvent) => {
    e.preventDefault();
    opening.put(`/accounts/${account.id}/opening-balance`, { preserveScroll: true });
  };

  const accountTypes = [
    { value: 'checking', label: 'Checking Account' },
    { value: 'savings', label: 'Savings Account' },
    { value: 'credit_card', label: 'Credit Card' },
    { value: 'investment', label: 'Investment Account' },
    { value: 'cash', label: 'Cash' },
  ];

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    put(`/accounts/${account.id}`);
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Edit Account" />

      <FormShell icon={Wallet} title="Edit Account" description="Update account details, classification, and preferences." backHref="/accounts" backLabel="Back to Accounts">
          <form onSubmit={handleSubmit} className="space-y-6">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="name" className="text-xs font-medium text-muted-foreground">
                  Account Name
                </Label>
                <Input
                  id="name"
                  value={data.name}
                  onChange={(e) => setData('name', e.target.value)}
                  className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.name ? 'border-destructive' : 'border-border/70'}`}
                />
                {errors.name && <p className="text-destructive text-xs mt-1">{errors.name}</p>}
              </div>

              <div>
                <Label htmlFor="type" className="text-xs font-medium text-muted-foreground">
                  Account Type
                </Label>
                <Select value={data.type} onValueChange={(value) => setData('type', value)}>
                  <SelectTrigger className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.type ? 'border-destructive' : 'border-border/70'}`}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {accountTypes.map((type) => (
                      <SelectItem key={type.value} value={type.value} className="text-xs">
                        {type.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {errors.type && <p className="text-destructive text-xs mt-1">{errors.type}</p>}
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label className="text-xs font-medium text-muted-foreground">Balance</Label>
                <p className="mt-1.5 flex h-10 items-center font-mono text-sm">{formatCurrency(account.balance, account.currency)}</p>
                <p className="text-[11px] text-muted-foreground">Follows from the opening balance below and the transactions.</p>
              </div>

              <div>
                <Label htmlFor="currency" className="text-xs font-medium text-muted-foreground">
                  Currency
                </Label>
                <Select value={data.currency} onValueChange={(value) => setData('currency', value)}>
                  <SelectTrigger className="mt-1.5 h-10 rounded-xl text-xs bg-background/80 border-border/70">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {currencies.map((currency) => (
                      <SelectItem key={currency.value} value={currency.value} className="text-xs font-mono">
                        {currency.symbol} {currency.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>

            <div>
              <Label htmlFor="description" className="text-xs font-medium text-muted-foreground">
                Description (Optional)
              </Label>
              <Textarea
                id="description"
                value={data.description}
                onChange={(e) => setData('description', e.target.value)}
                rows={3}
                className="mt-1.5 rounded-xl text-xs bg-background/80 border-border/70"
              />
            </div>

            <FormFooter>
              <Button type="submit" disabled={processing} className="rounded-xl px-5 text-xs font-semibold shadow-xs">
                {processing ? 'Saving...' : 'Update Account'}
              </Button>
              <Button type="button" variant="outline" asChild className="rounded-xl px-4 text-xs border-border/70">
                <Link href="/accounts">Cancel</Link>
              </Button>
            </FormFooter>
          </form>

          <form onSubmit={saveOpening} className="mt-8 space-y-4 border-t border-border pt-6">
            <div>
              <h2 className="text-sm font-semibold tracking-tight">Opening balance</h2>
              <p className="mt-0.5 text-xs text-muted-foreground">
                What the account held before its first transaction; every transaction adds to or takes from it. Use a minus for
                an overdraft or what you owe on a card, and 0 to remove it.
              </p>
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <Label htmlFor="opening_amount" className="text-xs font-medium text-muted-foreground">
                  Amount
                </Label>
                <Input
                  id="opening_amount"
                  type="number"
                  step="0.01"
                  value={opening.data.amount}
                  onChange={(e) => opening.setData('amount', e.target.value)}
                  placeholder="0.00"
                  className={`mt-1.5 h-10 rounded-xl bg-background/80 font-mono text-sm ${opening.errors.amount ? 'border-destructive' : 'border-border/70'}`}
                />
                {opening.errors.amount && <p className="mt-1 text-xs text-destructive">{opening.errors.amount}</p>}
              </div>
              <div>
                <Label htmlFor="opening_date" className="text-xs font-medium text-muted-foreground">
                  Date
                </Label>
                <Input
                  id="opening_date"
                  type="date"
                  value={opening.data.date}
                  max={firstTransactionDate ?? undefined}
                  onChange={(e) => opening.setData('date', e.target.value)}
                  className={`mt-1.5 h-10 rounded-xl bg-background/80 text-xs ${opening.errors.date ? 'border-destructive' : 'border-border/70'}`}
                />
                {opening.errors.date && <p className="mt-1 text-xs text-destructive">{opening.errors.date}</p>}
              </div>
            </div>
            <Button type="submit" variant="outline" disabled={opening.processing || opening.data.amount === ''} className="rounded-xl px-5 text-xs font-semibold">
              {opening.processing ? 'Saving...' : 'Save opening balance'}
            </Button>
          </form>
        </FormShell>
    </AppLayout>
  );
}
