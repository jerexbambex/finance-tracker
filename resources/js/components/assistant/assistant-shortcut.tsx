import { router } from '@inertiajs/react';
import { useEffect } from 'react';

const isMac =
    typeof navigator !== 'undefined' &&
    /Mac|iPod|iPhone|iPad/.test(navigator.platform);

/** What the header shows: ⌘J on a Mac, Ctrl J elsewhere. */
export const assistantShortcutLabel = isMac ? '⌘J' : 'Ctrl J';

/** Fired to put the cursor in the chat box when already on /chat. */
export const FOCUS_COMPOSER_EVENT = 'focus-chat-composer';

/**
 * Opens the assistant, optionally with a question typed into the box (not
 * sent: sending spends the plan's message allowance, so the user decides).
 */
export function openAssistant(prompt?: string): void {
    const text = prompt?.trim();

    if (!text && window.location.pathname.startsWith('/chat')) {
        window.dispatchEvent(new CustomEvent(FOCUS_COMPOSER_EVENT));
        return;
    }

    router.visit(text ? `/chat?prompt=${encodeURIComponent(text)}` : '/chat');
}

/** Cmd/Ctrl+J from any page opens the assistant. */
export function AssistantShortcut() {
    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (
                (event.metaKey || event.ctrlKey) &&
                !event.shiftKey &&
                !event.altKey &&
                event.key.toLowerCase() === 'j'
            ) {
                event.preventDefault();
                openAssistant();
            }
        };

        document.addEventListener('keydown', onKeyDown);
        return () => document.removeEventListener('keydown', onKeyDown);
    }, []);

    return null;
}
