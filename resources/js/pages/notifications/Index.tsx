import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Bell, CalendarClock, Check, CheckCheck, ChevronLeft, ChevronRight, PartyPopper, Target, type LucideIcon } from 'lucide-react';
import { useState } from 'react';

import { PageTitle } from '@/components/page-title';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';

interface Notification {
  id: string;
  type: string;
  data: {
    message: string;
    category?: string;
    percentage?: number;
    level?: 'pace' | 'warning' | 'exceeded';
    milestone?: number;
    name?: string;
    budget_id?: string;
    goal_id?: string;
    reminder_id?: string;
  };
  read_at: string | null;
  created_at: string;
}

interface Props {
  notifications: {
    data: Notification[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
  };
  unreadCount: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notifications', href: '/notifications' }];

interface Kind {
  icon: LucideIcon;
  tone: string;
  tag?: { label: string; tone: string };
  link?: { href: string; label: string };
}

/** Icon, colour, tag and destination for each notification class. */
function describe(n: Notification): Kind {
  const { type, data } = n;
  if (type.includes('Budget')) {
    // Older notifications have no level; fall back to the percentage.
    const level = data.level ?? ((data.percentage ?? 0) >= 100 ? 'exceeded' : 'warning');
    const tag =
      level === 'exceeded'
        ? { label: 'Over budget', tone: 'border-rose-500/30 text-rose-600' }
        : level === 'pace'
          ? { label: 'On pace to overspend', tone: 'border-sky-500/30 text-sky-600' }
          : { label: 'Warning', tone: 'border-amber-500/30 text-amber-600' };
    return { icon: AlertTriangle, tone: 'bg-rose-500/10 text-rose-600', tag, link: { href: '/budgets', label: 'View budget' } };
  }
  if (type.includes('GoalMilestone')) {
    return {
      icon: Target,
      tone: 'bg-primary/10 text-primary',
      tag: { label: `${data.milestone}% reached`, tone: 'border-primary/30 text-primary' },
      link: { href: '/goals', label: 'View goal' },
    };
  }
  if (type.includes('Goal')) {
    return {
      icon: PartyPopper,
      tone: 'bg-emerald-500/10 text-emerald-600',
      tag: { label: 'Achieved', tone: 'border-emerald-500/30 text-emerald-600' },
      link: { href: '/goals', label: 'View goal' },
    };
  }
  if (type.includes('BillReminder')) {
    return { icon: CalendarClock, tone: 'bg-amber-500/10 text-amber-600', link: { href: '/reminders', label: 'View bills' } };
  }
  return { icon: Bell, tone: 'bg-muted text-muted-foreground' };
}

function dayLabel(date: Date) {
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const d = new Date(date);
  d.setHours(0, 0, 0, 0);
  const diff = Math.round((today.getTime() - d.getTime()) / 86_400_000);
  if (diff === 0) return 'Today';
  if (diff === 1) return 'Yesterday';
  return date.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
}

export default function Index({ notifications, unreadCount }: Props) {
  const [tab, setTab] = useState<'all' | 'unread'>('all');

  const markAsRead = (id: string) => router.post(`/notifications/${id}/read`, {}, { preserveScroll: true });
  const markAllAsRead = () => router.post('/notifications/mark-all-read', {}, { preserveScroll: true });

  const visible = notifications.data.filter((n) => tab === 'all' || !n.read_at);

  // Group into days, keeping the server's newest-first order.
  const groups: Array<{ label: string; items: Notification[] }> = [];
  for (const n of visible) {
    const label = dayLabel(new Date(n.created_at));
    const last = groups[groups.length - 1];
    if (last && last.label === label) last.items.push(n);
    else groups.push({ label, items: [n] });
  }

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Notifications" />

      <div className="mx-auto w-full max-w-[880px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        <div className="flex flex-col justify-between gap-4 border-b border-border pb-5 sm:flex-row sm:items-center">
          <PageTitle icon={Bell} title="Notifications">
            {unreadCount > 0 ? `${unreadCount} unread` : 'You’re all caught up.'}
          </PageTitle>
          {unreadCount > 0 && (
            <Button onClick={markAllAsRead} variant="outline" className="h-9 gap-1.5 rounded-[10px]">
              <CheckCheck className="h-4 w-4" />
              Mark all as read
            </Button>
          )}
        </div>

        {notifications.data.length === 0 ? (
          <div className="flex flex-col items-center rounded-2xl border border-dashed border-border px-6 py-16 text-center">
            <span className="flex h-12 w-12 items-center justify-center rounded-full border border-border text-muted-foreground">
              <Bell className="h-6 w-6" />
            </span>
            <h3 className="mt-3 text-sm font-medium text-foreground">No notifications yet</h3>
            <p className="mt-1 max-w-sm text-sm text-muted-foreground">Budget alerts, goal milestones and bill reminders will show up here.</p>
          </div>
        ) : (
          <>
            <div className="inline-flex rounded-[10px] bg-muted p-1" role="tablist">
              {(
                [
                  ['all', 'All', notifications.total],
                  ['unread', 'Unread', unreadCount],
                ] as const
              ).map(([value, label, count]) => (
                <button
                  key={value}
                  type="button"
                  role="tab"
                  aria-selected={tab === value}
                  onClick={() => setTab(value)}
                  className={`flex h-7 items-center gap-1.5 rounded-md px-3 text-sm font-medium transition-colors ${
                    tab === value ? 'bg-card text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'
                  }`}
                >
                  {label}
                  <span className="text-xs text-muted-foreground tabular-nums">{count}</span>
                </button>
              ))}
            </div>

            {visible.length === 0 ? (
              <p className="py-12 text-center text-sm text-muted-foreground">Nothing unread on this page.</p>
            ) : (
              <section className="overflow-hidden rounded-2xl border border-border bg-card">
                {groups.map((g) => (
                  <div key={g.label}>
                    <div className="bg-muted px-4 py-1.5 text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase sm:px-5">{g.label}</div>
                    <ul className="divide-y divide-border">
                      {g.items.map((n) => {
                        const kind = describe(n);
                        const Icon = kind.icon;
                        const unread = !n.read_at;
                        return (
                          <li key={n.id} className="flex items-start gap-3 px-4 py-3.5 sm:px-5">
                            <span className={`mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full ${kind.tone}`}>
                              <Icon className="h-4 w-4" />
                            </span>
                            <div className="min-w-0 flex-1">
                              <p className={`text-sm ${unread ? 'font-medium text-foreground' : 'text-muted-foreground'}`}>{n.data.message}</p>
                              <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <span>{new Date(n.created_at).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })}</span>
                                {kind.tag && <span className={`rounded-md border px-1.5 py-0.5 text-[11px] font-medium ${kind.tag.tone}`}>{kind.tag.label}</span>}
                                {kind.link && (
                                  <Link href={kind.link.href} className="font-medium text-primary hover:underline">
                                    {kind.link.label}
                                  </Link>
                                )}
                              </div>
                            </div>
                            {unread ? (
                              <div className="flex shrink-0 items-center gap-2">
                                <span className="h-2 w-2 rounded-full bg-primary" aria-label="Unread" />
                                <Button variant="ghost" size="icon" className="h-8 w-8" onClick={() => markAsRead(n.id)} title="Mark as read" aria-label="Mark as read">
                                  <Check className="h-4 w-4" />
                                </Button>
                              </div>
                            ) : null}
                          </li>
                        );
                      })}
                    </ul>
                  </div>
                ))}
              </section>
            )}

            {notifications.last_page > 1 && (
              <div className="flex items-center justify-between text-sm text-muted-foreground">
                <span>
                  Page {notifications.current_page} of {notifications.last_page}
                </span>
                <div className="flex gap-2">
                  <Button asChild={!!notifications.prev_page_url} variant="outline" size="sm" className="h-8 rounded-lg" disabled={!notifications.prev_page_url}>
                    {notifications.prev_page_url ? (
                      <Link href={notifications.prev_page_url} preserveScroll>
                        <ChevronLeft className="h-4 w-4" />
                        Newer
                      </Link>
                    ) : (
                      <span>
                        <ChevronLeft className="h-4 w-4" />
                        Newer
                      </span>
                    )}
                  </Button>
                  <Button asChild={!!notifications.next_page_url} variant="outline" size="sm" className="h-8 rounded-lg" disabled={!notifications.next_page_url}>
                    {notifications.next_page_url ? (
                      <Link href={notifications.next_page_url} preserveScroll>
                        Older
                        <ChevronRight className="h-4 w-4" />
                      </Link>
                    ) : (
                      <span>
                        Older
                        <ChevronRight className="h-4 w-4" />
                      </span>
                    )}
                  </Button>
                </div>
              </div>
            )}
          </>
        )}
      </div>
    </AppLayout>
  );
}
