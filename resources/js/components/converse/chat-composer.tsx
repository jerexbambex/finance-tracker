import type { ChatComposerBindings } from '@laravel/converse-react';
import {
    useEffect,
    useRef,
    type ChangeEvent,
    type ClipboardEvent,
    type KeyboardEvent,
    type ReactNode,
} from 'react';

import { FOCUS_COMPOSER_EVENT } from '@/components/assistant/assistant-shortcut';

type ChatComposerProps = {
    composer: ChatComposerBindings;
    streaming: boolean;
    onCancel: () => void;
    /** Off unless the server accepts attachments (config/converse.php). */
    allowFiles?: boolean;
    maxLength?: number;
    placeholder?: string;
    /** A strip under the box, such as the plan's message allowance. */
    footer?: ReactNode;
};

export function ChatComposer({
    composer,
    streaming,
    onCancel,
    allowFiles = false,
    maxLength,
    placeholder = 'Ask about your money…',
    footer,
}: ChatComposerProps) {
    const textarea = useRef<HTMLTextAreaElement>(null);

    // Focus on arrival (the shortcut brings people here to type) and when
    // the shortcut is pressed while already on the page.
    useEffect(() => {
        const focus = () => {
            const box = textarea.current;
            if (!box) return;
            box.focus();
            box.setSelectionRange(box.value.length, box.value.length);
        };

        focus();
        window.addEventListener(FOCUS_COMPOSER_EVENT, focus);
        return () => window.removeEventListener(FOCUS_COMPOSER_EVENT, focus);
    }, []);

    function submitOnEnter(event: KeyboardEvent<HTMLTextAreaElement>): void {
        if (
            event.key !== 'Enter' ||
            event.shiftKey ||
            event.nativeEvent.isComposing
        ) {
            return;
        }

        event.preventDefault();
        composer.submit();
    }

    function attachPicked(event: ChangeEvent<HTMLInputElement>): void {
        composer.addFiles(Array.from(event.target.files ?? []));

        event.target.value = '';
        textarea.current?.focus();
    }

    function attachPasted(event: ClipboardEvent<HTMLTextAreaElement>): void {
        if (!allowFiles) {
            return;
        }

        const { files } = event.clipboardData;

        // A copied file also carries its name as text.
        if (files.length > 0) {
            event.preventDefault();
            composer.addFiles(files);
        }
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                composer.submit();
            }}
        >
            {composer.rejectedFiles.length > 0 && (
                <ul className="mb-2 space-y-1 px-1 text-xs text-red-600 dark:text-red-400">
                    {composer.rejectedFiles.map(({ file, reason }, index) => (
                        <li key={`${file.name}-${index}`}>
                            {file.name}: {reason}
                        </li>
                    ))}
                </ul>
            )}

            <div className="rounded-2xl bg-muted/70 p-1">
                <div className="rounded-xl border border-border bg-card shadow-xs focus-within:border-ring">
                    {composer.files.length > 0 && (
                        <ul className="flex flex-wrap gap-2 px-3 pt-3">
                            {composer.files.map((file, index) => (
                                <li
                                    key={`${file.name}-${index}`}
                                    className="flex items-center gap-1 rounded-md border border-border bg-muted/50 py-1 pr-1 pl-2.5 text-xs"
                                >
                                    <span className="max-w-48 truncate">
                                        {file.name}
                                    </span>
                                    <button
                                        type="button"
                                        aria-label={`Remove ${file.name}`}
                                        className="rounded p-0.5 text-muted-foreground outline-none hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        onClick={() =>
                                            composer.removeFile(file)
                                        }
                                    >
                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            className="size-3.5"
                                            aria-hidden="true"
                                        >
                                            <path d="M18 6 6 18" />
                                            <path d="m6 6 12 12" />
                                        </svg>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}

                    <textarea
                        ref={textarea}
                        value={composer.draft}
                        maxLength={maxLength}
                        onChange={(event) =>
                            composer.setDraft(event.target.value)
                        }
                        onKeyDown={submitOnEnter}
                        onPaste={attachPasted}
                        rows={2}
                        aria-label="Message"
                        placeholder={placeholder}
                        className="block [field-sizing:content] max-h-48 min-h-14 w-full resize-none bg-transparent px-4 pt-3 text-base outline-none placeholder:text-muted-foreground sm:text-sm"
                    />

                    <div className="flex items-end gap-2 p-2">
                        {allowFiles && (
                            <label
                                title="Attach files"
                                className="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground focus-within:bg-muted hover:bg-muted hover:text-foreground has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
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
                                    <path d="m16 6-8.414 8.586a2 2 0 0 0 2.829 2.829l8.414-8.586a4 4 0 1 0-5.657-5.657l-8.379 8.551a6 6 0 1 0 8.485 8.485l8.379-8.551" />
                                </svg>
                                <span className="sr-only">Attach files</span>
                                <input
                                    type="file"
                                    multiple
                                    accept={composer.accept}
                                    className="sr-only"
                                    onChange={attachPicked}
                                />
                            </label>
                        )}

                        <span className="flex-1" />

                        {streaming ? (
                            <button
                                type="button"
                                aria-label="Stop"
                                className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground outline-none hover:bg-primary/90 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                onClick={onCancel}
                            >
                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    viewBox="0 0 24 24"
                                    fill="currentColor"
                                    className="size-3.5"
                                    aria-hidden="true"
                                >
                                    <rect
                                        x="4"
                                        y="4"
                                        width="16"
                                        height="16"
                                        rx="3"
                                    />
                                </svg>
                            </button>
                        ) : (
                            <button
                                type="submit"
                                aria-label="Send"
                                className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground outline-none hover:bg-primary/90 focus-visible:ring-[3px] focus-visible:ring-ring/50"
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
                                    <path d="m5 12 7-7 7 7" />
                                    <path d="M12 19V5" />
                                </svg>
                            </button>
                        )}
                    </div>
                </div>
                {footer && (
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 pt-1.5 pb-1 text-xs text-muted-foreground">
                        {footer}
                    </div>
                )}
            </div>
        </form>
    );
}
