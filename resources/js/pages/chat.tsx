import {
    Form,
    Head,
    InfiniteScroll,
    Link,
    router,
    usePage,
} from '@inertiajs/react';
import { Chat, type ChatPayload } from '@laravel/converse-react';
import {
    CalendarDays,
    History,
    PieChart,
    Plus,
    Search,
    Target,
    Wallet,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

import { FOCUS_COMPOSER_EVENT } from '@/components/assistant/assistant-shortcut';
import { ChatComposer } from '@/components/converse/chat-composer';
import { ChatMessage } from '@/components/converse/chat-message';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';

/** From here on, suggest a new chat: every message re-sends the recent history. */
const LONG_CHAT_MESSAGES = 20;

/** Kept in step with EnsureAssistantAllowance::MAX_MESSAGE_LENGTH. */
const MAX_MESSAGE_LENGTH = 2000;

const SUGGESTIONS = [
    {
        label: 'Spending',
        icon: PieChart,
        prompt: 'How much did I spend last month, by category?',
    },
    {
        label: 'Budgets',
        icon: Target,
        prompt: 'Which budgets am I close to going over?',
    },
    {
        label: 'Add expense',
        icon: Wallet,
        prompt: 'Add ₦4,500 at Shoprite to my main account',
    },
    {
        label: 'This week',
        icon: CalendarDays,
        prompt: 'What were my biggest expenses this week?',
    },
];

type PastChat = { id: string; title: string; last_at: string };

type Allowance = {
    plan: string;
    free: boolean;
    used: number;
    limit: number | null;
};

type Props = { chat: ChatPayload; chats: PastChat[]; allowance: Allowance };

export default function ChatPage({ chat, chats, allowance }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Assistant', href: '/chat' }]}>
            <Head title="Assistant" />

            <div className="flex h-[calc(100svh-7rem)] min-h-[24rem] gap-4 p-2 md:p-4">
                <aside className="hidden w-64 shrink-0 md:flex">
                    <ChatHistory chats={chats} current={chat.threadId} />
                </aside>

                <section className="flex min-w-0 flex-1 flex-col">
                    <Chat key={chat.threadId} chat={chat}>
                        {({
                            messages,
                            queued,
                            streaming,
                            error,
                            can,
                            approve,
                            reject,
                            decisions,
                            cancel,
                            retry,
                            clearError,
                            composer,
                            infiniteScrollProps,
                            waitingSeconds,
                            errorCode,
                        }) => {
                            const empty = messages.length === 0;
                            const composerBox = (
                                <ChatComposer
                                    composer={composer}
                                    streaming={streaming}
                                    onCancel={() => cancel()}
                                    maxLength={MAX_MESSAGE_LENGTH}
                                    footer={
                                        <AllowanceNote allowance={allowance} />
                                    }
                                />
                            );

                            return (
                                <>
                                    <RefreshHistoryWhenDone
                                        streaming={streaming}
                                    />
                                    <PrefillFromUrl
                                        setDraft={composer.setDraft}
                                    />

                                    <header className="flex h-10 shrink-0 items-center gap-2 md:hidden">
                                        <Sheet>
                                            <SheetTrigger className="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-sm text-muted-foreground hover:bg-muted hover:text-foreground">
                                                <History className="size-4" />
                                                Chats
                                            </SheetTrigger>
                                            <SheetContent
                                                side="left"
                                                className="w-72 p-3"
                                            >
                                                <SheetTitle className="sr-only">
                                                    Your chats
                                                </SheetTitle>
                                                <ChatHistory
                                                    chats={chats}
                                                    current={chat.threadId}
                                                />
                                            </SheetContent>
                                        </Sheet>
                                    </header>

                                    <div
                                        ref={composer.container}
                                        role="log"
                                        className="min-h-0 flex-1 scroll-pt-6 [scrollbar-gutter:stable_both-edges] overflow-y-auto"
                                    >
                                        <div className="mx-auto flex min-h-full w-full max-w-3xl flex-col gap-6 px-2 pt-2 pb-6 sm:px-4">
                                            {empty && (
                                                <div className="my-auto flex flex-col gap-5">
                                                    <Greeting />
                                                    {composerBox}
                                                    <div className="flex flex-wrap gap-2">
                                                        {SUGGESTIONS.map(
                                                            ({
                                                                label,
                                                                icon: Icon,
                                                                prompt,
                                                            }) => (
                                                                <button
                                                                    key={label}
                                                                    type="button"
                                                                    title={
                                                                        prompt
                                                                    }
                                                                    onClick={() =>
                                                                        composer.setDraft(
                                                                            prompt,
                                                                        )
                                                                    }
                                                                    className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1.5 text-sm text-foreground transition-colors hover:bg-muted"
                                                                >
                                                                    <Icon className="size-3.5 text-muted-foreground" />
                                                                    {label}
                                                                </button>
                                                            ),
                                                        )}
                                                    </div>
                                                </div>
                                            )}

                                            <div>
                                                <InfiniteScroll
                                                    {...infiniteScrollProps!}
                                                    className="flex flex-col gap-6"
                                                    loading={
                                                        <div className="pointer-events-none sticky top-0 flex h-0 justify-center">
                                                            <p className="mt-1 h-fit rounded-full border border-border bg-card px-3 py-1 text-xs text-muted-foreground shadow-xs">
                                                                Loading older
                                                                messages…
                                                            </p>
                                                        </div>
                                                    }
                                                >
                                                    {messages.map(
                                                        (message, index) => (
                                                            <ChatMessage
                                                                key={
                                                                    message.key
                                                                }
                                                                message={
                                                                    message
                                                                }
                                                                isQueued={queued.some(
                                                                    ({ id }) =>
                                                                        id ===
                                                                        message.id,
                                                                )}
                                                                canApprove={
                                                                    can.approve
                                                                }
                                                                decisions={
                                                                    decisions
                                                                }
                                                                streaming={
                                                                    streaming
                                                                }
                                                                canRetry={
                                                                    can.retry &&
                                                                    waitingSeconds ===
                                                                        null &&
                                                                    index ===
                                                                        messages.length -
                                                                            1
                                                                }
                                                                onApprove={
                                                                    approve
                                                                }
                                                                onReject={
                                                                    reject
                                                                }
                                                                onRetry={() =>
                                                                    retry()
                                                                }
                                                            />
                                                        ),
                                                    )}
                                                </InfiniteScroll>
                                            </div>

                                            <div style={composer.spacerStyle} />
                                        </div>
                                    </div>

                                    <footer className="mx-auto w-full max-w-3xl shrink-0 px-2 pb-1 sm:px-4">
                                        {error &&
                                            errorCode !== 'rate_limited' &&
                                            !messages[messages.length - 1]
                                                ?.error && (
                                                <div
                                                    role="alert"
                                                    className="mb-2 flex items-center gap-3 px-1 text-xs text-muted-foreground"
                                                >
                                                    <span className="text-red-600 dark:text-red-400">
                                                        {error}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        className="rounded-sm font-medium underline underline-offset-2 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                        onClick={() =>
                                                            clearError()
                                                        }
                                                    >
                                                        Dismiss
                                                    </button>
                                                </div>
                                            )}

                                        {waitingSeconds !== null && (
                                            <p className="mb-2 px-1 text-xs text-muted-foreground tabular-nums">
                                                Too many messages. Sending again
                                                in {waitingSeconds}s.
                                            </p>
                                        )}

                                        {messages.length >=
                                            LONG_CHAT_MESSAGES && (
                                            <Form
                                                action="/chat/new"
                                                method="post"
                                                className="mb-2 flex items-center justify-between gap-3 rounded-lg bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
                                            >
                                                <span>
                                                    This chat is getting long. A
                                                    new one keeps answers quick
                                                    and focused.
                                                </span>
                                                <button
                                                    type="submit"
                                                    className="shrink-0 font-medium text-primary hover:underline"
                                                >
                                                    Start a new chat
                                                </button>
                                            </Form>
                                        )}

                                        {!empty && composerBox}
                                        <p className="mt-2 px-1 text-center text-[11px] text-muted-foreground">
                                            The assistant can make mistakes.
                                            Check figures that matter in
                                            Reports.
                                        </p>
                                    </footer>
                                </>
                            );
                        }}
                    </Chat>
                </section>
            </div>
        </AppLayout>
    );
}

function Greeting() {
    const { auth } = usePage<SharedData>().props;
    const firstName = auth.user?.name?.split(' ')[0];
    const hour = new Date().getHours();
    const part = hour < 12 ? 'morning' : hour < 17 ? 'afternoon' : 'evening';

    return (
        <div className="space-y-1 text-center">
            <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                Good {part}
                {firstName ? `, ${firstName}` : ''}
            </h1>
            <p className="text-2xl font-semibold tracking-tight sm:text-3xl">
                How can I help with your{' '}
                <span className="text-primary">money</span> today?
            </p>
            <p className="pt-2 text-sm text-muted-foreground">
                I answer from your accounts, transactions and budgets, and can
                add transactions or budgets once you approve them.
            </p>
        </div>
    );
}

function AllowanceNote({ allowance }: { allowance: Allowance }) {
    const { plan, free, used, limit } = allowance;
    const left = limit === null ? null : Math.max(0, limit - used);
    const low =
        left !== null && limit !== null && left <= Math.max(3, limit * 0.1);

    return (
        <>
            <span>{plan} plan</span>
            <span aria-hidden="true">•</span>
            <span className={cn(low && 'text-amber-700 dark:text-amber-400')}>
                {left === null
                    ? 'Unlimited messages'
                    : `${left} of ${limit} messages left this month`}
            </span>
            {(free || low) && (
                <>
                    <span aria-hidden="true">•</span>
                    <Link
                        href="/settings/billing"
                        className="font-medium text-foreground hover:underline"
                    >
                        Upgrade
                    </Link>
                </>
            )}
        </>
    );
}

function ChatHistory({
    chats,
    current,
}: {
    chats: PastChat[];
    current: string | null;
}) {
    const [query, setQuery] = useState('');
    const groups = useMemo(
        () =>
            groupByDay(
                chats.filter((c) =>
                    c.title.toLowerCase().includes(query.trim().toLowerCase()),
                ),
            ),
        [chats, query],
    );

    return (
        <div className="flex min-h-0 w-full flex-col rounded-xl bg-muted/50 p-3">
            <label className="relative mb-3 block">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <span className="sr-only">Search chats</span>
                <input
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Search chats…"
                    className="h-9 w-full rounded-full border border-border bg-background pr-3 pl-9 text-sm outline-none placeholder:text-muted-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
            </label>

            <nav
                aria-label="Your chats"
                className="-mx-1 min-h-0 flex-1 overflow-y-auto px-1"
            >
                {chats.length === 0 && (
                    <p className="px-2 py-4 text-sm text-muted-foreground">
                        Your chats will show here.
                    </p>
                )}
                {chats.length > 0 && groups.length === 0 && (
                    <p className="px-2 py-4 text-sm text-muted-foreground">
                        No chats match “{query}”.
                    </p>
                )}
                {groups.map(([label, items]) => (
                    <div key={label} className="mb-4">
                        <p className="px-2 pb-1 text-xs font-medium text-muted-foreground">
                            {label}
                        </p>
                        <ul>
                            {items.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={`/chat/${item.id}`}
                                        title={item.title}
                                        aria-current={
                                            item.id === current
                                                ? 'page'
                                                : undefined
                                        }
                                        className={cn(
                                            'block truncate rounded-md px-2 py-1.5 text-sm text-foreground/80 hover:bg-background hover:text-foreground',
                                            item.id === current &&
                                                'bg-background font-medium text-foreground shadow-xs',
                                        )}
                                    >
                                        {item.title}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </nav>

            <Form action="/chat/new" method="post" className="pt-3">
                <button
                    type="submit"
                    className="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-full bg-foreground text-sm font-medium text-background outline-none hover:bg-foreground/90 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <Plus className="size-4" />
                    New chat
                </button>
            </Form>
        </div>
    );
}

/**
 * Puts a question asked from the search palette (/chat?prompt=…) into the
 * box, unsent, then drops it from the URL so a reload doesn't bring it back.
 */
function PrefillFromUrl({
    setDraft,
}: {
    setDraft: (value: string) => void;
}): ReactNode {
    const done = useRef(false);

    useEffect(() => {
        if (done.current) return;
        done.current = true;

        const url = new URL(window.location.href);
        const prompt = url.searchParams.get('prompt')?.trim();
        if (!prompt) return;

        setDraft(prompt.slice(0, MAX_MESSAGE_LENGTH));
        url.searchParams.delete('prompt');
        window.history.replaceState(window.history.state, '', url);
        window.dispatchEvent(new CustomEvent(FOCUS_COMPOSER_EVENT));
    }, [setDraft]);

    return null;
}

/** Refreshes the chat list once a reply finishes, so a new chat appears in it. */
function RefreshHistoryWhenDone({
    streaming,
}: {
    streaming: boolean;
}): ReactNode {
    const wasStreaming = useRef(streaming);

    useEffect(() => {
        if (wasStreaming.current && !streaming) {
            router.reload({ only: ['chats', 'allowance', 'aiUsage'] });
        }
        wasStreaming.current = streaming;
    }, [streaming]);

    return null;
}

function groupByDay(chats: PastChat[]): [string, PastChat[]][] {
    const startOfToday = new Date();
    startOfToday.setHours(0, 0, 0, 0);
    const day = 86_400_000;
    const groups = new Map<string, PastChat[]>();

    for (const chat of chats) {
        // Stored in UTC ("2026-12-08 00:17:06").
        const at = new Date(chat.last_at.replace(' ', 'T') + 'Z').getTime();
        const label =
            at >= startOfToday.getTime()
                ? 'Today'
                : at >= startOfToday.getTime() - day
                  ? 'Yesterday'
                  : at >= startOfToday.getTime() - 7 * day
                    ? 'Previous 7 days'
                    : 'Older';
        groups.set(label, [...(groups.get(label) ?? []), chat]);
    }

    return [...groups.entries()];
}
