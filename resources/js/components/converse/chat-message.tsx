import {
    foldToolCalls,
    isAwaitingNextPart,
    promptAttribute,
    type ApprovalDecision,
    type ChatMessage as Message,
} from '@laravel/converse-react';
import { Check, Copy } from 'lucide-react';
import { useState } from 'react';

import { ApprovalCard } from './approval-card';
import { MessagePart } from './message-part';

type ChatMessageProps = {
    message: Message;
    isQueued: boolean;
    canApprove: boolean;
    decisions: Record<string, ApprovalDecision>;
    streaming: boolean;
    canRetry: boolean;
    onApprove: (id: string) => void;
    onReject: (id: string) => void;
    onRetry: () => void;
};

export function ChatMessage({
    message,
    isQueued,
    canApprove,
    decisions,
    streaming,
    canRetry,
    onApprove,
    onReject,
    onRetry,
}: ChatMessageProps) {
    if (message.role === 'user') {
        return (
            <article className="flex justify-end">
                <div
                    {...{ [promptAttribute]: '' }}
                    className="flex max-w-[85%] flex-col items-end gap-1"
                >
                    <div
                        className={`flex flex-col items-end gap-2 ${isQueued ? 'opacity-60' : ''}`}
                    >
                        {message.parts.map((part, index) =>
                            part.type === 'text' ? (
                                <div
                                    key={index}
                                    className="rounded-2xl rounded-br-md bg-foreground px-4 py-2.5 text-sm break-words whitespace-pre-wrap text-background"
                                >
                                    {part.text}
                                </div>
                            ) : (
                                <MessagePart
                                    key={index}
                                    part={part}
                                    calls={[part]}
                                    streaming={false}
                                />
                            ),
                        )}
                    </div>
                    {isQueued && (
                        <span className="px-1 text-xs text-muted-foreground">
                            Queued
                        </span>
                    )}
                    {canRetry && (
                        <button
                            type="button"
                            className="rounded-sm px-1 text-xs font-medium text-muted-foreground underline underline-offset-2 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            onClick={onRetry}
                        >
                            Retry
                        </button>
                    )}
                </div>
            </article>
        );
    }

    const groups = foldToolCalls(message.parts);
    const text = message.parts
        .flatMap((part) => (part.type === 'text' ? [part.text] : []))
        .join('\n\n')
        .trim();
    const done = message.status !== 'streaming' && text !== '';

    return (
        <article className="group flex min-w-0 flex-col gap-2 text-sm">
            <div className="flex w-fit max-w-full min-w-0 flex-col gap-3 rounded-2xl rounded-tl-md bg-muted/60 px-4 py-3 empty:hidden">
                {groups.map((group, index) => (
                    <MessagePart
                        key={index}
                        part={group.part}
                        calls={group.parts}
                        streaming={
                            message.status === 'streaming' &&
                            index === groups.length - 1
                        }
                    />
                ))}
            </div>

            {done && <CopyButton text={text} />}

            {message.citations.length > 0 && (
                <div className="flex flex-wrap gap-1.5">
                    {message.citations.map((citation, index) => (
                        <a
                            key={citation.url}
                            href={citation.url}
                            title={citation.title ?? citation.url}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex max-w-56 items-center gap-1.5 rounded-full border border-border px-2.5 py-1 text-xs text-muted-foreground outline-none hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            <span className="text-muted-foreground">
                                {index + 1}
                            </span>
                            <span className="truncate">{citation.host}</span>
                        </a>
                    ))}
                </div>
            )}

            {isAwaitingNextPart(message) && (
                <p className="text-muted-foreground motion-safe:animate-pulse">
                    Thinking…
                </p>
            )}

            {canApprove && message.approvals.length > 0 && (
                <div className="space-y-4 rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/60 dark:bg-amber-950/40">
                    {message.approvals.map((approval) => (
                        <ApprovalCard
                            key={approval.id}
                            approval={approval}
                            decision={decisions[approval.id]}
                            disabled={streaming}
                            onApprove={() => onApprove(approval.id)}
                            onReject={() => onReject(approval.id)}
                        />
                    ))}
                </div>
            )}

            {(message.error || message.status === 'cancelled' || canRetry) && (
                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                    {message.error ? (
                        <span className="text-red-600 dark:text-red-400">
                            {message.error}
                        </span>
                    ) : (
                        message.status === 'cancelled' && <span>Stopped</span>
                    )}
                    {canRetry && (
                        <button
                            type="button"
                            className="rounded-sm font-medium underline underline-offset-2 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            onClick={onRetry}
                        >
                            Retry
                        </button>
                    )}
                </div>
            )}
        </article>
    );
}

function CopyButton({ text }: { text: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <button
            type="button"
            aria-label={copied ? 'Copied' : 'Copy reply'}
            title={copied ? 'Copied' : 'Copy'}
            onClick={() => {
                void navigator.clipboard.writeText(text).then(() => {
                    setCopied(true);
                    setTimeout(() => setCopied(false), 1500);
                });
            }}
            className="flex size-7 items-center justify-center rounded-md text-muted-foreground opacity-70 outline-none group-hover:opacity-100 hover:bg-muted hover:text-foreground focus-visible:opacity-100 focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            {copied ? (
                <Check className="size-3.5" />
            ) : (
                <Copy className="size-3.5" />
            )}
        </button>
    );
}
