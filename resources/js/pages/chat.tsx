import { Form, Head, InfiniteScroll } from '@inertiajs/react';
import { Chat, type ChatPayload } from '@laravel/converse-react';

import { ChatComposer } from '@/components/converse/chat-composer';
import { ChatMessage } from '@/components/converse/chat-message';
import AppLayout from '@/layouts/app-layout';

/** Kept in step with EnsureAssistantAllowance::MAX_MESSAGE_LENGTH. */
const MAX_MESSAGE_LENGTH = 2000;

const SUGGESTIONS = [
    'How much did I spend last month, by category?',
    'Which budgets am I close to going over?',
    'Add ₦4,500 at Shoprite to my main account',
    'What were my biggest expenses this week?',
];

export default function ChatPage({ chat }: { chat: ChatPayload }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Assistant', href: '/chat' }]}>
            <Head title="Assistant" />

            <Chat chat={chat}>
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
                }) => (
                    <div className="flex h-[calc(100svh-7rem)] min-h-[24rem] flex-col">
                        <header className="mx-auto flex h-12 w-full max-w-3xl shrink-0 items-center justify-end px-4 text-sm text-muted-foreground">
                            {messages.length > 0 && (
                                <Form
                                    action="/chat/new"
                                    method="post"
                                    options={{
                                        only: ['chat'],
                                        reset: ['chat.messages'],
                                    }}
                                >
                                    <button
                                        type="submit"
                                        className="inline-flex items-center gap-1.5 rounded-md px-2 py-1 font-medium outline-none hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    >
                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            className="size-4"
                                            aria-hidden="true"
                                        >
                                            <path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                                            <path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z" />
                                        </svg>
                                        New chat
                                    </button>
                                </Form>
                            )}
                        </header>

                        <div
                            ref={composer.container}
                            role="log"
                            className="min-h-0 flex-1 scroll-pt-6 [scrollbar-gutter:stable_both-edges] overflow-y-auto"
                        >
                            <div className="mx-auto flex min-h-full w-full max-w-3xl flex-col gap-6 px-4 pt-2 pb-6">
                                {messages.length === 0 && (
                                    <div className="my-auto flex flex-col items-center gap-4 text-center">
                                        <div className="space-y-1">
                                            <h2 className="text-lg font-medium text-foreground">
                                                Ask about your money
                                            </h2>
                                            <p className="text-sm text-muted-foreground">
                                                I answer from your accounts, transactions and budgets, and can add
                                                transactions or budgets once you approve them.
                                            </p>
                                        </div>
                                        <div className="grid w-full max-w-lg gap-2 sm:grid-cols-2">
                                            {SUGGESTIONS.map((suggestion) => (
                                                <button
                                                    key={suggestion}
                                                    type="button"
                                                    onClick={() => composer.setDraft(suggestion)}
                                                    className="rounded-xl border border-border bg-card px-3 py-2.5 text-left text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                                >
                                                    {suggestion}
                                                </button>
                                            ))}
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
                                                    Loading older messages…
                                                </p>
                                            </div>
                                        }
                                    >
                                        {messages.map((message, index) => (
                                            <ChatMessage
                                                key={message.key}
                                                message={message}
                                                isQueued={queued.some(
                                                    ({ id }) =>
                                                        id === message.id,
                                                )}
                                                canApprove={can.approve}
                                                decisions={decisions}
                                                streaming={streaming}
                                                canRetry={
                                                    can.retry &&
                                                    waitingSeconds === null &&
                                                    index ===
                                                        messages.length - 1
                                                }
                                                onApprove={approve}
                                                onReject={reject}
                                                onRetry={() => retry()}
                                            />
                                        ))}
                                    </InfiniteScroll>
                                </div>

                                <div style={composer.spacerStyle} />
                            </div>
                        </div>

                        <footer className="mx-auto w-full max-w-3xl shrink-0 px-4 pb-4">
                            {error &&
                                errorCode !== 'rate_limited' &&
                                !messages[messages.length - 1]?.error && (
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
                                            onClick={() => clearError()}
                                        >
                                            Dismiss
                                        </button>
                                    </div>
                                )}

                            {waitingSeconds !== null && (
                                <p className="mb-2 px-1 text-xs text-muted-foreground tabular-nums">
                                    Too many messages. Sending again in{' '}
                                    {waitingSeconds}s.
                                </p>
                            )}

                            <ChatComposer
                                composer={composer}
                                streaming={streaming}
                                onCancel={() => cancel()}
                                maxLength={MAX_MESSAGE_LENGTH}
                            />
                            <p className="mt-2 px-1 text-center text-[11px] text-muted-foreground">
                                The assistant can make mistakes. Check figures that matter in Reports.
                            </p>
                        </footer>
                    </div>
                )}
            </Chat>
        </AppLayout>
    );
}
