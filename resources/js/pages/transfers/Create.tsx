import { Head, useForm, Link } from '@inertiajs/react';
import { ArrowRight, ArrowLeftRight, AlertCircle } from 'lucide-react';
import React from 'react';

import { FormFooter, FormShell } from '@/components/form-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';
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
  balance: number;
  currency: string;
}

interface Props {
  accounts: Account[];
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Accounts', href: '/accounts' },
  { title: 'Transfer Funds', href: '/transfers/create' },
];

export default function Create({ accounts }: Props) {
  const { data, setData, post, processing, errors } = useForm({
    // ?from_account_id= from an account page; ignored unless it's one of yours.
    from_account_id: prefillAccount(accounts, 'from_account_id') ?? '',
    to_account_id: '',
    amount: '',
    description: '',
    transfer_date: todayLocal(),
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/transfers');
  };

  const fromAccount = accounts.find((a) => a.id === data.from_account_id);
  const toAccount = accounts.find((a) => a.id === data.to_account_id);
  const currencyMismatch = !!fromAccount && !!toAccount && fromAccount.currency !== toAccount.currency;

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Transfer Funds" />

      <FormShell icon={ArrowLeftRight} title="Transfer Between Accounts" description="Move balances safely between your configured accounts with instant double-entry recording." backHref="/accounts" backLabel="Back to Accounts">
          <form onSubmit={handleSubmit} className="space-y-6">
            <div className="grid grid-cols-1 sm:grid-cols-[1fr,auto,1fr] gap-3 items-center">
              <div>
                <Label htmlFor="from_account_id" className="text-xs font-medium text-muted-foreground">
                  Source Account
                </Label>
                <Select value={data.from_account_id} onValueChange={(value) => setData('from_account_id', value)}>
                  <SelectTrigger className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.from_account_id ? 'border-destructive' : 'border-border/70'}`}>
                    <SelectValue placeholder="From account" />
                  </SelectTrigger>
                  <SelectContent>
                    {accounts.map((account) => (
                      <SelectItem key={account.id} value={account.id} className="text-xs">
                        {account.name} ({formatCurrency(account.balance, account.currency)})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {errors.from_account_id && <p className="text-destructive text-xs mt-1">{errors.from_account_id}</p>}
              </div>

              <div className="hidden sm:flex items-center justify-center pt-5">
                <div className="w-8 h-8 rounded-full bg-muted border border-border/60 flex items-center justify-center text-muted-foreground">
                  <ArrowRight className="h-4 w-4" />
                </div>
              </div>

              <div>
                <Label htmlFor="to_account_id" className="text-xs font-medium text-muted-foreground">
                  Destination Account
                </Label>
                <Select value={data.to_account_id} onValueChange={(value) => setData('to_account_id', value)}>
                  <SelectTrigger className={`mt-1.5 h-10 rounded-xl text-xs bg-background/80 ${errors.to_account_id ? 'border-destructive' : 'border-border/70'}`}>
                    <SelectValue placeholder="To account" />
                  </SelectTrigger>
                  <SelectContent>
                    {accounts.map((account) => (
                      <SelectItem key={account.id} value={account.id} className="text-xs">
                        {account.name} ({formatCurrency(account.balance, account.currency)})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {errors.to_account_id && <p className="text-destructive text-xs mt-1">{errors.to_account_id}</p>}
              </div>
            </div>

            {fromAccount && toAccount && fromAccount.id === toAccount.id && (
              <div className="bg-destructive/10 border border-destructive/20 rounded-xl p-3 flex items-center gap-2 text-destructive text-xs">
                <AlertCircle className="h-4 w-4 shrink-0" />
                <span>Cannot transfer funds to the exact same account.</span>
              </div>
            )}

            {currencyMismatch && (
              <div className="bg-destructive/10 border border-destructive/20 rounded-xl p-3 flex items-center gap-2 text-destructive text-xs">
                <AlertCircle className="h-4 w-4 shrink-0" />
                <span>
                  Both accounts must share the same currency ({fromAccount?.currency} → {toAccount?.currency} is not supported).
                </span>
              </div>
            )}

            <div>
              <Label htmlFor="amount" className="text-xs font-medium text-muted-foreground">
                Transfer Amount
              </Label>
              <div className="relative mt-1.5">
                <Input
                  id="amount"
                  type="number"
                  step="0.01"
                  value={data.amount}
                  onChange={(e) => setData('amount', e.target.value)}
                  placeholder="0.00"
                  className={`h-10 rounded-xl text-sm font-mono font-semibold bg-background/80 ${errors.amount ? 'border-destructive' : 'border-border/70'}`}
                />
                {fromAccount && (
                  <span className="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-mono text-muted-foreground pointer-events-none">
                    {fromAccount.currency}
                  </span>
                )}
              </div>
              {errors.amount && <p className="text-destructive text-xs mt-1">{errors.amount}</p>}
              {fromAccount && data.amount && parseFloat(data.amount) > fromAccount.balance && (
                <p className="text-amber-600 dark:text-amber-400 text-xs mt-1 flex items-center gap-1">
                  <AlertCircle className="h-3.5 w-3.5" />
                  Warning: Amount exceeds available balance ({formatCurrency(fromAccount.balance, fromAccount.currency)})
                </p>
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="transfer_date" className="text-xs font-medium text-muted-foreground">
                  Execution Date
                </Label>
                <Input
                  id="transfer_date"
                  type="date"
                  value={data.transfer_date}
                  onChange={(e) => setData('transfer_date', e.target.value)}
                  className={`mt-1.5 h-10 rounded-xl text-xs font-mono bg-background/80 ${errors.transfer_date ? 'border-destructive' : 'border-border/70'}`}
                />
                {errors.transfer_date && <p className="text-destructive text-xs mt-1">{errors.transfer_date}</p>}
              </div>

              <div>
                <Label htmlFor="description" className="text-xs font-medium text-muted-foreground">
                  Note / Reference (Optional)
                </Label>
                <Input
                  id="description"
                  value={data.description}
                  onChange={(e) => setData('description', e.target.value)}
                  placeholder="e.g., Monthly savings contribution"
                  className="mt-1.5 h-10 rounded-xl text-xs bg-background/80 border-border/70"
                />
              </div>
            </div>

            <FormFooter>
              <Button
                type="submit"
                disabled={processing || !data.from_account_id || !data.to_account_id || fromAccount?.id === toAccount?.id || currencyMismatch}
                className="rounded-xl text-xs px-5 font-semibold gap-1.5 shadow-xs"
              >
                <ArrowLeftRight className="h-3.5 w-3.5" />
                {processing ? 'Processing Transfer...' : 'Complete Transfer'}
              </Button>
              <Button type="button" variant="outline" asChild className="rounded-xl px-4 text-xs border-border/70">
                <Link href="/accounts">Cancel</Link>
              </Button>
            </FormFooter>
          </form>
        </FormShell>
    </AppLayout>
  );
}
