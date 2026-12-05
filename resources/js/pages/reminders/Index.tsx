import { Head, Link, router } from '@inertiajs/react';
import { Bell, CalendarClock, Check, MoreVertical, Pencil, Plus, Repeat, Trash2 } from 'lucide-react';

import { PageTitle } from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';

interface Reminder {
  id: string;
  title: string;
  description?: string;
  amount?: number;
  currency?: string;
  due_date: string;
  is_recurring: boolean;
  frequency?: string;
  is_completed: boolean;
  category?: { id: string; name: string; color?: string };
}

type Status = 'overdue' | 'today' | 'soon' | 'upcoming' | 'completed';

interface Props {
  reminders: {
    overdue?: Reminder[];
    today?: Reminder[];
    soon?: Reminder[];
    upcoming?: Reminder[];
    completed?: Reminder[];
  };
}

export default function Index({ reminders }: Props) {
  const { confirm, dialog } = useConfirm();
  const handleComplete = (id: string) => {
    router.post(`/reminders/${id}/complete`);
  };

  const handleDelete = async (id: string) => {
    if (await confirm({ title: 'Delete this reminder?' })) {
      router.delete(`/reminders/${id}`);
    }
  };

  const totalRemindersCount = Object.values(reminders).reduce((sum, list) => sum + (list?.length ?? 0), 0);
  const openCount = totalRemindersCount - (reminders.completed?.length ?? 0);

  // Amount due across overdue + today + this week, per currency.
  const dueSoonTotals = [...(reminders.overdue ?? []), ...(reminders.today ?? []), ...(reminders.soon ?? [])].reduce<Record<string, number>>(
    (acc, r) => {
      if (r.amount) acc[r.currency ?? 'USD'] = (acc[r.currency ?? 'USD'] ?? 0) + Number(r.amount);
      return acc;
    },
    {},
  );

  const groups: Array<{ key: Status; label: string; items: Reminder[] }> = [
    { key: 'overdue', label: 'Overdue', items: reminders.overdue ?? [] },
    { key: 'today', label: 'Due today', items: reminders.today ?? [] },
    { key: 'soon', label: 'Next 7 days', items: reminders.soon ?? [] },
    { key: 'upcoming', label: 'Later', items: reminders.upcoming ?? [] },
    { key: 'completed', label: 'Paid', items: (reminders.completed ?? []).slice(-5).reverse() },
  ];

  return (
    <AppLayout>
      <Head title="Reminders" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        <div className="flex flex-col justify-between gap-4 border-b border-border pb-5 sm:flex-row sm:items-center">
          <PageTitle icon={CalendarClock} title="Bill Reminders">
            One-off and repeating bills, so nothing slips past its due date.
          </PageTitle>
          <Button asChild className="h-9 gap-1.5 rounded-[10px]">
            <Link href="/reminders/create">
              <Plus className="h-4 w-4" />
              New reminder
            </Link>
          </Button>
        </div>

        {totalRemindersCount === 0 ? (
          <div className="flex flex-col items-center rounded-2xl border border-dashed border-border px-6 py-16 text-center">
            <span className="flex h-12 w-12 items-center justify-center rounded-full border border-border text-muted-foreground">
              <Bell className="h-6 w-6" />
            </span>
            <h3 className="mt-3 text-sm font-medium text-foreground">No reminders yet</h3>
            <p className="mt-1 max-w-sm text-sm text-muted-foreground">Add rent, card statements or anything else with a due date.</p>
            <Button asChild className="mt-4 h-9 rounded-[10px]">
              <Link href="/reminders/create">
                <Plus className="h-4 w-4" />
                Add a reminder
              </Link>
            </Button>
          </div>
        ) : (
          <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <section className="self-start overflow-hidden rounded-2xl border border-border bg-card">
              {groups
                .filter((g) => g.items.length > 0)
                .map((g) => (
                  <div key={g.key}>
                    <div
                      className={`flex items-center justify-between bg-muted px-4 py-1.5 text-[11px] font-medium tracking-[0.06em] uppercase sm:px-5 ${
                        g.key === 'overdue' ? 'text-rose-600' : g.key === 'today' ? 'text-amber-600' : 'text-muted-foreground'
                      }`}
                    >
                      <span>{g.label}</span>
                      <span className="tabular-nums">{g.items.length}</span>
                    </div>
                    <ul className="divide-y divide-border">
                      {g.items.map((r) => (
                        <ReminderRow key={r.id} reminder={r} status={g.key} onComplete={handleComplete} onDelete={handleDelete} />
                      ))}
                    </ul>
                  </div>
                ))}
            </section>

            <aside className="space-y-3 self-start lg:sticky lg:top-20">
              <div className="rounded-2xl border border-border bg-card p-4">
                <div className="text-sm text-muted-foreground">Due in the next 7 days</div>
                <div className="mt-2 space-y-0.5 text-2xl font-medium tracking-tight text-foreground tabular-nums">
                  {Object.keys(dueSoonTotals).length === 0
                    ? formatCurrency(0)
                    : Object.entries(dueSoonTotals).map(([c, v]) => <div key={c}>{formatCurrency(v, c)}</div>)}
                </div>
                <div className="mt-1 text-xs text-muted-foreground">Including anything overdue</div>
              </div>
              <div className="rounded-2xl border border-border bg-card p-4 text-sm">
                <dl className="space-y-2">
                  <div className="flex justify-between">
                    <dt className="text-muted-foreground">Open</dt>
                    <dd className="font-medium text-foreground tabular-nums">{openCount}</dd>
                  </div>
                  <div className="flex justify-between">
                    <dt className="text-muted-foreground">Overdue</dt>
                    <dd className={`font-medium tabular-nums ${(reminders.overdue?.length ?? 0) > 0 ? 'text-rose-600' : 'text-foreground'}`}>
                      {reminders.overdue?.length ?? 0}
                    </dd>
                  </div>
                  <div className="flex justify-between">
                    <dt className="text-muted-foreground">Paid</dt>
                    <dd className="font-medium text-foreground tabular-nums">{reminders.completed?.length ?? 0}</dd>
                  </div>
                </dl>
              </div>
            </aside>
          </div>
        )}
      </div>
      {dialog}
    </AppLayout>
  );
}

function ReminderRow({
  reminder,
  status,
  onComplete,
  onDelete,
}: {
  reminder: Reminder;
  status: Status;
  onComplete: (id: string) => void;
  onDelete: (id: string) => void;
}) {
  const due = new Date(reminder.due_date.slice(0, 10) + 'T00:00:00');
  const done = status === 'completed';

  return (
    <li className="group flex items-center gap-3 px-4 py-3 sm:px-5">
      {/* Calendar tile */}
      <span
        className={`flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-[10px] border leading-none ${
          status === 'overdue' ? 'border-rose-500/30 text-rose-600' : status === 'today' ? 'border-amber-500/40 text-amber-600' : 'border-border text-foreground'
        } ${done ? 'opacity-50' : ''}`}
      >
        <span className="text-[10px] font-medium uppercase">{due.toLocaleDateString(undefined, { month: 'short' })}</span>
        <span className="mt-0.5 text-base font-medium tabular-nums">{due.getDate()}</span>
      </span>

      <div className="min-w-0 flex-1">
        <div className="flex min-w-0 items-center gap-2">
          <span className={`truncate text-sm font-medium ${done ? 'text-muted-foreground line-through' : 'text-foreground'}`}>{reminder.title}</span>
          {reminder.is_recurring && reminder.frequency && (
            <span className="inline-flex shrink-0 items-center gap-1 rounded-md border border-border px-1.5 py-0.5 text-[11px] text-muted-foreground capitalize">
              <Repeat className="h-3 w-3" />
              {reminder.frequency}
            </span>
          )}
        </div>
        <div className="mt-0.5 flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground">
          {reminder.category && (
            <>
              <span className="h-1.5 w-1.5 shrink-0 rounded-full" style={{ backgroundColor: reminder.category.color || 'var(--color-muted-foreground)' }} />
              <span className="truncate">{reminder.category.name}</span>
            </>
          )}
          {reminder.category && reminder.description && <span>·</span>}
          {reminder.description && <span className="truncate">{reminder.description}</span>}
        </div>
      </div>

      {reminder.amount ? (
        <span className={`shrink-0 text-sm font-medium tabular-nums ${done ? 'text-muted-foreground' : 'text-foreground'}`}>
          {formatCurrency(Number(reminder.amount), reminder.currency)}
        </span>
      ) : null}

      <div className="flex shrink-0 items-center gap-1">
        {!done && (
          <Button size="sm" variant="outline" className="h-8 rounded-lg px-2.5 text-xs" onClick={() => onComplete(reminder.id)}>
            <Check className="h-3.5 w-3.5" />
            Paid
          </Button>
        )}
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="ghost" size="icon" className="h-8 w-8" aria-label={`Actions for ${reminder.title}`}>
              <MoreVertical className="h-4 w-4" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuItem asChild>
              <Link href={`/reminders/${reminder.id}/edit`}>
                <Pencil className="h-4 w-4" />
                Edit
              </Link>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => onDelete(reminder.id)}>
              <Trash2 className="h-4 w-4" />
              Delete
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </li>
  );
}
