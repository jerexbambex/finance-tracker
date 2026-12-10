import { Head, router, useForm } from '@inertiajs/react';
import { Target, TrendingUp, Calendar, Plus, Check, Sparkles, MoreHorizontal, History, Pencil, Trash2, ArrowDownLeft, ArrowUpRight } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

import { KravioCard } from '@/components/dashboard/KravioCard';
import { KravioKPICard } from '@/components/dashboard/KravioKPICard';
import { PageTitle } from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';
import { todayLocal } from '@/lib/utils';

/** One deposit (positive amount) or withdrawal (negative amount) on a goal. */
interface GoalEntry {
  id: string;
  amount: number;
  contribution_date: string;
  note: string | null;
}

interface Goal {
  id: string;
  name: string;
  description?: string;
  target_amount: number;
  current_amount: number;
  currency: string;
  target_date?: string;
  category?: string;
  is_completed: boolean;
  percentage: number;
  /** Monthly saving needed to hit the target by its date; null without a future date. */
  suggested_monthly: number | null;
  /** Newest first. */
  contributions: GoalEntry[];
}

/** What the money dialog records: a deposit, a withdrawal, or a correction to an existing entry. */
type EntryMode = 'deposit' | 'withdraw' | 'edit';

interface CurrencyOption {
  value: string;
  label: string;
}

interface Props {
  goals: Goal[];
  currencies: CurrencyOption[];
}

export default function Index({ goals, currencies }: Props) {
  const [createOpen, setCreateOpen] = useState(false);
  const [editOpen, setEditOpen] = useState(false);
  const [editingGoal, setEditingGoal] = useState<Goal | null>(null);
  const [contributeOpen, setContributeOpen] = useState(false);
  const [contributingGoal, setContributingGoal] = useState<Goal | null>(null);
  const [entryMode, setEntryMode] = useState<EntryMode>('deposit');
  const [editingEntry, setEditingEntry] = useState<GoalEntry | null>(null);
  // Kept as an id so the dialog shows fresh entries after each change reloads the page props.
  const [historyGoalId, setHistoryGoalId] = useState<string | null>(null);
  const historyGoal = goals.find((g) => g.id === historyGoalId) ?? null;
  const { confirm, dialog: confirmDialog } = useConfirm();

  const defaultCurrency = currencies[0]?.value ?? 'USD';

  const createForm = useForm({
    name: '',
    description: '',
    target_amount: '',
    current_amount: '0',
    currency: defaultCurrency,
    target_date: '',
    category: '',
  });

  const editForm = useForm({
    name: '',
    description: '',
    target_amount: '',
    currency: defaultCurrency,
    target_date: '',
    category: '',
  });

  const contributeForm = useForm({
    amount: '',
    note: '',
    contribution_date: todayLocal(),
  });

  const handleCreate = (e: React.FormEvent) => {
    e.preventDefault();
    createForm.post('/goals', {
      onSuccess: () => {
        setCreateOpen(false);
        createForm.reset();
      },
    });
  };

  const handleEdit = (e: React.FormEvent) => {
    e.preventDefault();
    if (editingGoal) {
      editForm.put(`/goals/${editingGoal.id}`, {
        onSuccess: () => {
          setEditOpen(false);
          setEditingGoal(null);
          editForm.reset();
        },
      });
    }
  };

  const handleContribute = (e: React.FormEvent) => {
    e.preventDefault();
    if (!contributingGoal) return;

    const options = {
      preserveScroll: true,
      onSuccess: () => {
        setContributeOpen(false);
        setContributingGoal(null);
        setEditingEntry(null);
        contributeForm.reset();
      },
    };

    if (entryMode === 'edit' && editingEntry) {
      contributeForm.put(`/goals/${contributingGoal.id}/contributions/${editingEntry.id}`, options);
    } else if (entryMode === 'withdraw') {
      contributeForm.post(`/goals/${contributingGoal.id}/withdraw`, options);
    } else {
      contributeForm.post(`/goals/${contributingGoal.id}/contribute`, options);
    }
  };

  const handleDeleteGoal = async (goal: Goal) => {
    const ok = await confirm({
      title: `Delete "${goal.name}"?`,
      description: 'The goal and its whole history of deposits and withdrawals will be permanently removed. This cannot be undone.',
      confirmLabel: 'Delete goal',
      destructive: true,
    });
    if (ok) router.delete(`/goals/${goal.id}`, { preserveScroll: true });
  };

  const handleDeleteEntry = async (goal: Goal, entry: GoalEntry) => {
    const ok = await confirm({
      title: entry.amount < 0 ? 'Delete this withdrawal?' : 'Delete this deposit?',
      description: `${formatCurrency(Math.abs(entry.amount), goal.currency)} on ${formatDate(entry.contribution_date)} will be removed and the goal's saved amount adjusted.`,
      confirmLabel: 'Delete',
      destructive: true,
    });
    if (!ok) return;
    router.delete(`/goals/${goal.id}/contributions/${entry.id}`, {
      preserveScroll: true,
      onError: (errors) => toast.error(errors.contribution ?? 'Could not delete this entry.'),
    });
  };

  const openEditModal = (goal: Goal) => {
    setEditingGoal(goal);
    editForm.setData({
      name: goal.name,
      description: goal.description || '',
      target_amount: goal.target_amount.toString(),
      currency: goal.currency,
      target_date: goal.target_date || '',
      category: goal.category || '',
    });
    setEditOpen(true);
  };

  const openContributeModal = (goal: Goal, mode: EntryMode = 'deposit') => {
    setContributingGoal(goal);
    setEntryMode(mode);
    setEditingEntry(null);
    contributeForm.reset();
    contributeForm.clearErrors();
    setContributeOpen(true);
  };

  const openEditEntryModal = (goal: Goal, entry: GoalEntry) => {
    setContributingGoal(goal);
    setEntryMode('edit');
    setEditingEntry(entry);
    contributeForm.clearErrors();
    contributeForm.setData({
      amount: Math.abs(entry.amount).toString(),
      note: entry.note ?? '',
      contribution_date: entry.contribution_date,
    });
    setContributeOpen(true);
  };

  const goalMenu = (goal: Goal, { includeEdit }: { includeEdit: boolean }) => (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="outline" size="sm" className="h-8 w-8 shrink-0 rounded-lg p-0" aria-label={`More actions for ${goal.name}`}>
          <MoreHorizontal className="h-4 w-4" />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuItem onSelect={() => setHistoryGoalId(goal.id)}>
          <History /> History
        </DropdownMenuItem>
        {includeEdit && (
          <>
            <DropdownMenuItem onSelect={() => openContributeModal(goal, 'withdraw')} disabled={goal.current_amount <= 0}>
              <ArrowUpRight /> Withdraw
            </DropdownMenuItem>
            <DropdownMenuItem onSelect={() => openEditModal(goal)}>
              <Pencil /> Edit goal
            </DropdownMenuItem>
          </>
        )}
        <DropdownMenuSeparator />
        <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => handleDeleteGoal(goal)}>
          <Trash2 className="text-destructive" /> Delete goal
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );

  const formatDate = (date?: string) => {
    if (!date) return null;
    // Parse as a local calendar day: `new Date('2026-11-01')` is UTC midnight, the day before west of UTC.
    return new Date(`${date.slice(0, 10)}T00:00:00`).toLocaleDateString('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
    });
  };

  const activeGoals = goals.filter(g => !g.is_completed);
  const completedGoals = goals.filter(g => g.is_completed);

  const groupByCurrency = (amounts: { currency: string; value: number }[]) =>
    amounts.reduce<Record<string, number>>((acc, { currency, value }) => ({
      ...acc,
      [currency]: (acc[currency] ?? 0) + value,
    }), {});

  const totalTargetByCurrency = groupByCurrency(goals.map(g => ({ currency: g.currency, value: g.target_amount })));
  const totalSavedByCurrency = groupByCurrency(goals.map(g => ({ currency: g.currency, value: g.current_amount })));

  const currenciesInPlay = Object.keys(totalTargetByCurrency);
  const [activeGoalCurrency, setActiveGoalCurrency] = useState<string>(currenciesInPlay[0] || 'USD');

  const selectedTarget = totalTargetByCurrency[activeGoalCurrency] ?? 0;
  const selectedSaved = totalSavedByCurrency[activeGoalCurrency] ?? 0;
  const selectedPercentage = selectedTarget > 0 ? (selectedSaved / selectedTarget) * 100 : 0;
  const goalsInActiveCurrency = goals.filter((g) => g.currency === activeGoalCurrency);
  const completedInActiveCurrency = goalsInActiveCurrency.filter((g) => g.percentage >= 100);

  return (
    <AppLayout>
      <Head title="Goals" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        {/* ── Kravio Header ────────────────────────────────────────────── */}
        <div className="flex flex-col sm:flex-row justify-between sm:items-center gap-4 animate-rise">
          <div>
            <PageTitle icon={Target} title="Savings Goals">
              Set milestones, allocate savings targets, and track long-term progress.
            </PageTitle>
          </div>

          <Dialog open={createOpen} onOpenChange={setCreateOpen}>
            <DialogTrigger asChild>
              <Button size="sm" className="h-8 text-xs font-semibold">
                <Plus className="mr-1.5 h-3.5 w-3.5" />
                Create Goal
              </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-[480px]">
              <DialogHeader>
                <DialogTitle>Create Savings Goal</DialogTitle>
              </DialogHeader>
              <form onSubmit={handleCreate} className="space-y-4 pt-2">
                <div className="space-y-1.5">
                  <Label htmlFor="create-name" className="text-xs font-semibold">Goal Name</Label>
                  <Input
                    id="create-name"
                    value={createForm.data.name}
                    onChange={(e) => createForm.setData('name', e.target.value)}
                    placeholder="e.g., Emergency Fund"
                    className="h-9 text-xs"
                  />
                  {createForm.errors.name && <p className="text-destructive text-xs">{createForm.errors.name}</p>}
                </div>
                <div className="grid grid-cols-2 gap-3">
                  <div className="space-y-1.5">
                    <Label htmlFor="create-target" className="text-xs font-semibold">Target Amount</Label>
                    <Input
                      id="create-target"
                      type="number"
                      step="0.01"
                      value={createForm.data.target_amount}
                      onChange={(e) => createForm.setData('target_amount', e.target.value)}
                      placeholder="0.00"
                      className="h-9 text-xs font-mono"
                    />
                    {createForm.errors.target_amount && <p className="text-destructive text-xs">{createForm.errors.target_amount}</p>}
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="create-currency" className="text-xs font-semibold">Currency</Label>
                    <Select value={createForm.data.currency} onValueChange={(value) => createForm.setData('currency', value)}>
                      <SelectTrigger id="create-currency" className="h-9 text-xs">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {currencies.map((c) => (
                          <SelectItem key={c.value} value={c.value} className="text-xs">{c.label}</SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                </div>
                <div className="grid grid-cols-2 gap-3">
                  <div className="space-y-1.5">
                    <Label htmlFor="create-current" className="text-xs font-semibold">Starting Amount</Label>
                    <Input
                      id="create-current"
                      type="number"
                      step="0.01"
                      value={createForm.data.current_amount}
                      onChange={(e) => createForm.setData('current_amount', e.target.value)}
                      placeholder="0.00"
                      className="h-9 text-xs font-mono"
                    />
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="create-date" className="text-xs font-semibold">Target Date</Label>
                    <Input
                      id="create-date"
                      type="date"
                      value={createForm.data.target_date}
                      onChange={(e) => createForm.setData('target_date', e.target.value)}
                      className="h-9 text-xs"
                    />
                  </div>
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="create-category" className="text-xs font-semibold">Category (Optional)</Label>
                  <Input
                    id="create-category"
                    value={createForm.data.category}
                    onChange={(e) => createForm.setData('category', e.target.value)}
                    placeholder="e.g., Emergency, Travel, Investment"
                    className="h-9 text-xs"
                  />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="create-description" className="text-xs font-semibold">Description (Optional)</Label>
                  <Textarea
                    id="create-description"
                    value={createForm.data.description}
                    onChange={(e) => createForm.setData('description', e.target.value)}
                    placeholder="Notes or reasons for this goal"
                    rows={2}
                    className="text-xs"
                  />
                </div>
                <div className="flex gap-2 justify-end pt-2">
                  <Button type="button" variant="outline" size="sm" onClick={() => setCreateOpen(false)}>
                    Cancel
                  </Button>
                  <Button type="submit" size="sm" disabled={createForm.processing}>
                    {createForm.processing ? 'Creating...' : 'Create Goal'}
                  </Button>
                </div>
              </form>
            </DialogContent>
          </Dialog>
        </div>

        {/* ── Kravio KPI Metric Strip ──────────────────────────────────── */}
        {goals.length > 0 && (
          <div className="grid gap-3 grid-cols-1 sm:grid-cols-3">
            <KravioKPICard
              title={`Target Amount (${activeGoalCurrency})`}
              value={formatCurrency(selectedTarget, activeGoalCurrency)}
              icon={Target}
              iconColorClass="bg-primary/10 text-primary"
              headerRight={
                currenciesInPlay.length > 1 ? (
                  <Select value={activeGoalCurrency} onValueChange={setActiveGoalCurrency}>
                    <SelectTrigger className="h-6 px-2 text-[11px] rounded-md font-mono bg-background/80 border-border/70">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent align="end" className="text-xs">
                      {currenciesInPlay.map((c) => (
                        <SelectItem key={c} value={c} className="text-xs font-mono">
                          {c} ({formatCurrency(totalTargetByCurrency[c] ?? 0, c)})
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                ) : undefined
              }
              subtitle={`${goalsInActiveCurrency.length} milestone${goalsInActiveCurrency.length !== 1 ? 's' : ''} in ${activeGoalCurrency}`}
            />
            <KravioKPICard
              title={`Total Accumulated (${activeGoalCurrency})`}
              value={formatCurrency(selectedSaved, activeGoalCurrency)}
              icon={TrendingUp}
              iconColorClass="bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-400"
              delta={{
                value: `${selectedPercentage.toFixed(0)}%`,
                isPositive: selectedPercentage >= 50,
                label: 'overall funding rate',
              }}
            />
            <KravioKPICard
              title={`Milestones (${activeGoalCurrency})`}
              value={`${completedInActiveCurrency.length} of ${goalsInActiveCurrency.length}`}
              icon={Calendar}
              iconColorClass="bg-purple-500/10 text-purple-600"
              subtitle={
                completedInActiveCurrency.length === goalsInActiveCurrency.length && goalsInActiveCurrency.length > 0
                  ? 'All goals funded 🎉'
                  : `${goalsInActiveCurrency.length - completedInActiveCurrency.length} in progress`
              }
            />
          </div>
        )}

        {/* ── Active Goals Cards ───────────────────────────────────────── */}
        {activeGoals.length > 0 && (
          <div className="space-y-3">
            <div className="flex items-center gap-3">
              <h2 className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Active Goals</h2>
              <span className="text-xs text-muted-foreground">({activeGoals.length})</span>
              <div className="h-px flex-1 bg-border/40" />
            </div>

            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
              {activeGoals.map((goal, idx) => {
                const pct = Math.min(goal.percentage, 100);
                const left = Math.max(goal.target_amount - goal.current_amount, 0);
                const overdue = !!goal.target_date && goal.suggested_monthly === null && pct < 100 && new Date(goal.target_date) < new Date();
                const R = 26;
                const C = 2 * Math.PI * R;
                return (
                  <div
                    key={goal.id}
                    className="animate-rise flex flex-col rounded-2xl border border-border bg-card p-4 shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] sm:p-5"
                    style={{ animationDelay: `${80 + idx * 40}ms` }}
                  >
                    <div className="flex items-start gap-4">
                      {/* Progress ring */}
                      <div className="relative h-16 w-16 shrink-0">
                        <svg viewBox="0 0 64 64" className="h-16 w-16 -rotate-90" aria-hidden>
                          <circle cx="32" cy="32" r={R} fill="none" stroke="var(--color-muted)" strokeWidth="6" />
                          <circle
                            cx="32"
                            cy="32"
                            r={R}
                            fill="none"
                            stroke="var(--color-primary)"
                            strokeWidth="6"
                            strokeLinecap="round"
                            strokeDasharray={C}
                            strokeDashoffset={C * (1 - pct / 100)}
                            className="transition-[stroke-dashoffset] duration-700"
                          />
                        </svg>
                        <span className="absolute inset-0 flex items-center justify-center text-xs font-medium text-foreground tabular-nums">
                          {pct.toFixed(0)}%
                        </span>
                      </div>

                      <div className="min-w-0 flex-1">
                        <h3 className="truncate text-sm font-medium text-foreground">{goal.name}</h3>
                        {goal.category && <p className="truncate text-xs text-muted-foreground">{goal.category}</p>}
                        <div className="mt-2 text-xl font-medium tracking-tight text-foreground tabular-nums">
                          {formatCurrency(goal.current_amount, goal.currency)}
                        </div>
                        <div className="text-xs text-muted-foreground tabular-nums">
                          of {formatCurrency(goal.target_amount, goal.currency)}
                        </div>
                      </div>
                    </div>

                    {goal.description && <p className="mt-3 line-clamp-2 text-xs text-muted-foreground">{goal.description}</p>}

                    <dl className="mt-4 mb-4 space-y-2 text-sm">
                      <div className="flex justify-between gap-3">
                        <dt className="text-muted-foreground">Left to save</dt>
                        <dd className="font-medium text-foreground tabular-nums">{formatCurrency(left, goal.currency)}</dd>
                      </div>
                      <div className="flex justify-between gap-3">
                        <dt className="flex items-center gap-1.5 text-muted-foreground">
                          <Calendar className="h-3.5 w-3.5" />
                          Target date
                        </dt>
                        <dd className={`font-medium ${overdue ? 'text-amber-600 dark:text-amber-400' : 'text-foreground'}`}>
                          {goal.target_date ? formatDate(goal.target_date) : '—'}
                          {overdue && ' · passed'}
                        </dd>
                      </div>
                      {goal.suggested_monthly !== null && (
                        <div className="flex justify-between gap-3">
                          <dt className="text-muted-foreground">On track at</dt>
                          <dd className="font-medium text-primary tabular-nums">
                            {formatCurrency(goal.suggested_monthly, goal.currency)}/mo
                          </dd>
                        </div>
                      )}
                    </dl>

                    <div className="mt-auto flex gap-2 border-t border-border pt-3">
                      <Button size="sm" className="h-8 flex-1 rounded-lg text-xs" onClick={() => openContributeModal(goal)}>
                        Add funds
                      </Button>
                      <Button
                        variant="outline"
                        size="sm"
                        className="h-8 flex-1 rounded-lg text-xs"
                        onClick={() => openContributeModal(goal, 'withdraw')}
                        disabled={goal.current_amount <= 0}
                      >
                        Withdraw
                      </Button>
                      <Button variant="outline" size="sm" className="h-8 flex-1 rounded-lg text-xs" onClick={() => openEditModal(goal)}>
                        Edit
                      </Button>
                      {goalMenu(goal, { includeEdit: false })}
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        )}

        {/* ── Completed Goals ──────────────────────────────────────────── */}
        {completedGoals.length > 0 && (
          <div className="space-y-3 pt-4">
            <div className="flex items-center gap-3">
              <h2 className="text-xs font-semibold text-emerald-600 uppercase tracking-wider flex items-center gap-1.5">
                <Sparkles className="h-3.5 w-3.5" />
                Completed Goals ({completedGoals.length})
              </h2>
              <div className="h-px flex-1 bg-border/40" />
            </div>

            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
              {completedGoals.map((goal) => (
                <div key={goal.id} className="flex items-center gap-3 rounded-2xl border border-border bg-card p-4">
                  <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-600">
                    <Check className="h-4 w-4" />
                  </span>
                  <div className="min-w-0 flex-1">
                    <h3 className="truncate text-sm font-medium text-foreground">{goal.name}</h3>
                    <p className="text-xs text-muted-foreground tabular-nums">
                      {formatCurrency(goal.target_amount, goal.currency)} reached
                    </p>
                  </div>
                  <span className="rounded-md border border-emerald-500/30 px-1.5 py-0.5 text-[11px] font-medium text-emerald-600">
                    Completed
                  </span>
                  {goalMenu(goal, { includeEdit: true })}
                </div>
              ))}
            </div>
          </div>
        )}

        {goals.length === 0 && (
          <KravioCard innerClassName="items-center text-center py-12">
            <Target className="h-12 w-12 mx-auto text-muted-foreground/60 mb-3" />
            <h3 className="text-sm font-semibold text-foreground">No savings goals yet</h3>
            <p className="text-xs text-muted-foreground mt-1 max-w-sm mx-auto">
              Create your first target to start saving toward emergencies, investments, vacations, or major purchases.
            </p>
            <div className="mt-4">
              <Button size="sm" onClick={() => setCreateOpen(true)}>
                <Plus className="mr-1.5 h-3.5 w-3.5" />
                Create First Goal
              </Button>
            </div>
          </KravioCard>
        )}
      </div>

      {/* Contribute Modal */}
      <Dialog open={contributeOpen} onOpenChange={setContributeOpen}>
        <DialogContent className="sm:max-w-[420px]">
          <DialogHeader>
            <DialogTitle>
              {entryMode === 'withdraw'
                ? `Withdraw from ${contributingGoal?.name ?? ''}`
                : entryMode === 'edit'
                  ? `Edit ${editingEntry && editingEntry.amount < 0 ? 'withdrawal' : 'deposit'}`
                  : `Add Contribution to ${contributingGoal?.name ?? ''}`}
            </DialogTitle>
            {entryMode === 'withdraw' && contributingGoal && (
              <DialogDescription className="text-xs">
                Available: {formatCurrency(contributingGoal.current_amount, contributingGoal.currency)}
              </DialogDescription>
            )}
          </DialogHeader>
          <form onSubmit={handleContribute} className="space-y-4 pt-2">
            <div className="space-y-1.5">
              <Label htmlFor="contribute-amount" className="text-xs font-semibold">{entryMode === 'withdraw' ? 'Withdrawal' : 'Amount'} ({contributingGoal?.currency})</Label>
              <Input
                id="contribute-amount"
                type="number"
                step="0.01"
                value={contributeForm.data.amount}
                onChange={(e) => contributeForm.setData('amount', e.target.value)}
                placeholder="0.00"
                className="h-9 text-xs font-mono"
                autoFocus
              />
              {contributeForm.errors.amount && <p className="text-destructive text-xs">{contributeForm.errors.amount}</p>}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="contribute-date" className="text-xs font-semibold">Date</Label>
              <Input
                id="contribute-date"
                type="date"
                value={contributeForm.data.contribution_date}
                onChange={(e) => contributeForm.setData('contribution_date', e.target.value)}
                className="h-9 text-xs"
              />
              {contributeForm.errors.contribution_date && <p className="text-destructive text-xs">{contributeForm.errors.contribution_date}</p>}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="contribute-note" className="text-xs font-semibold">Note (Optional)</Label>
              <Input
                id="contribute-note"
                value={contributeForm.data.note}
                onChange={(e) => contributeForm.setData('note', e.target.value)}
                placeholder={entryMode === 'withdraw' || (editingEntry && editingEntry.amount < 0) ? 'e.g., Car repair' : 'e.g., Monthly bonus savings'}
                className="h-9 text-xs"
              />
            </div>

            <div className="flex gap-2 justify-end pt-2">
              <Button type="button" variant="outline" size="sm" onClick={() => setContributeOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" size="sm" disabled={contributeForm.processing}>
                {contributeForm.processing
                  ? 'Saving...'
                  : entryMode === 'withdraw'
                    ? 'Withdraw'
                    : entryMode === 'edit'
                      ? 'Save Changes'
                      : 'Add Funds'}
              </Button>
            </div>
          </form>
        </DialogContent>
      </Dialog>

      {/* History Modal */}
      <Dialog open={historyGoal !== null} onOpenChange={(open) => !open && setHistoryGoalId(null)}>
        <DialogContent className="sm:max-w-[520px]">
          <DialogHeader>
            <DialogTitle>{historyGoal?.name} history</DialogTitle>
            {historyGoal && (
              <DialogDescription className="text-xs">
                Saved {formatCurrency(historyGoal.current_amount, historyGoal.currency)} of{' '}
                {formatCurrency(historyGoal.target_amount, historyGoal.currency)}
              </DialogDescription>
            )}
          </DialogHeader>
          {historyGoal && historyGoal.contributions.length === 0 && (
            <p className="py-6 text-center text-xs text-muted-foreground">No deposits or withdrawals yet.</p>
          )}
          {historyGoal && historyGoal.contributions.length > 0 && (
            <ul className="-mx-2 max-h-[60vh] divide-y divide-border overflow-y-auto">
              {historyGoal.contributions.map((entry) => {
                const isWithdrawal = entry.amount < 0;
                return (
                  <li key={entry.id} className="flex items-center gap-3 px-2 py-2.5">
                    <span
                      className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${
                        isWithdrawal ? 'bg-amber-500/10 text-amber-600' : 'bg-emerald-500/10 text-emerald-600'
                      }`}
                    >
                      {isWithdrawal ? <ArrowUpRight className="h-4 w-4" /> : <ArrowDownLeft className="h-4 w-4" />}
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="truncate text-sm text-foreground">{entry.note || (isWithdrawal ? 'Withdrawal' : 'Deposit')}</p>
                      <p className="text-xs text-muted-foreground">{formatDate(entry.contribution_date)}</p>
                    </div>
                    <span className={`text-sm font-medium tabular-nums ${isWithdrawal ? 'text-amber-600 dark:text-amber-400' : 'text-foreground'}`}>
                      {isWithdrawal ? '−' : '+'}
                      {formatCurrency(Math.abs(entry.amount), historyGoal.currency)}
                    </span>
                    <Button
                      variant="ghost"
                      size="sm"
                      className="h-7 w-7 p-0"
                      aria-label="Edit entry"
                      onClick={() => openEditEntryModal(historyGoal, entry)}
                    >
                      <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                      variant="ghost"
                      size="sm"
                      className="h-7 w-7 p-0 text-destructive hover:text-destructive"
                      aria-label="Delete entry"
                      onClick={() => handleDeleteEntry(historyGoal, entry)}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </li>
                );
              })}
            </ul>
          )}
        </DialogContent>
      </Dialog>

      {confirmDialog}

      {/* Edit Modal */}
      <Dialog open={editOpen} onOpenChange={setEditOpen}>
        <DialogContent className="sm:max-w-[480px]">
          <DialogHeader>
            <DialogTitle>Edit Goal</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleEdit} className="space-y-4 pt-2">
            <div className="space-y-1.5">
              <Label htmlFor="edit-name" className="text-xs font-semibold">Goal Name</Label>
              <Input
                id="edit-name"
                value={editForm.data.name}
                onChange={(e) => editForm.setData('name', e.target.value)}
                className="h-9 text-xs"
              />
              {editForm.errors.name && <p className="text-destructive text-xs">{editForm.errors.name}</p>}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="edit-target" className="text-xs font-semibold">Target Amount</Label>
              <Input
                id="edit-target"
                type="number"
                step="0.01"
                value={editForm.data.target_amount}
                onChange={(e) => editForm.setData('target_amount', e.target.value)}
                className="h-9 text-xs font-mono"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label htmlFor="edit-date" className="text-xs font-semibold">Target Date</Label>
                <Input
                  id="edit-date"
                  type="date"
                  value={editForm.data.target_date}
                  onChange={(e) => editForm.setData('target_date', e.target.value)}
                  className="h-9 text-xs"
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="edit-category" className="text-xs font-semibold">Category</Label>
                <Input
                  id="edit-category"
                  value={editForm.data.category}
                  onChange={(e) => editForm.setData('category', e.target.value)}
                  className="h-9 text-xs"
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="edit-description" className="text-xs font-semibold">Description</Label>
              <Textarea
                id="edit-description"
                value={editForm.data.description}
                onChange={(e) => editForm.setData('description', e.target.value)}
                rows={2}
                className="text-xs"
              />
            </div>

            <div className="flex gap-2 justify-end pt-2">
              <Button type="button" variant="outline" size="sm" onClick={() => setEditOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" size="sm" disabled={editForm.processing}>
                {editForm.processing ? 'Saving...' : 'Save Changes'}
              </Button>
            </div>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
