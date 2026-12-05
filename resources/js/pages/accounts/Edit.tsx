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
  currencies?: Array<{ value: string; label: string; symbol: string }>;
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Accounts', href: '/accounts' },
  { title: 'Edit Account', href: '#' },
];

export default function Edit({ account, currencies = [] }: Props) {
  const { data, setData, put, processing, errors } = useForm({
    name: account.name,
    type: account.type,
    balance: account.balance.toString(),
    currency: account.currency,
    description: account.description || '',
  });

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
                <Label htmlFor="balance" className="text-xs font-medium text-muted-foreground">
                  Balance
                </Label>
                <Input
                  id="balance"
                  type="number"
                  step="0.01"
                  value={data.balance}
                  onChange={(e) => setData('balance', e.target.value)}
                  className={`mt-1.5 h-10 font-mono text-sm rounded-xl bg-background/80 ${errors.balance ? 'border-destructive' : 'border-border/70'}`}
                />
                {errors.balance && <p className="text-destructive text-xs mt-1">{errors.balance}</p>}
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
        </FormShell>
    </AppLayout>
  );
}
