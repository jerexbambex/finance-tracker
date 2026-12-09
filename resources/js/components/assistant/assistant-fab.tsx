import { usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';

import {
    assistantShortcutLabel,
    openAssistant,
} from '@/components/assistant/assistant-shortcut';

/**
 * Floating "Ask AI" button on every app page except the chat itself. Sits
 * above the phone tab bar; on phones it is an icon only, so it covers less
 * of the list underneath.
 */
export function AssistantFab() {
    const { url } = usePage();

    if (url.startsWith('/chat')) {
        return null;
    }

    return (
        <button
            type="button"
            onClick={() => openAssistant()}
            aria-label="Ask the assistant"
            title={`Ask the assistant (${assistantShortcutLabel})`}
            className="group fixed right-4 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-40 flex h-14 w-14 items-center justify-center gap-2 rounded-full bg-gradient-to-br from-primary to-emerald-700 text-primary-foreground shadow-lg ring-4 shadow-primary/30 ring-background transition-all hover:scale-105 hover:shadow-xl hover:shadow-primary/40 focus-visible:ring-primary/40 focus-visible:outline-none active:scale-95 md:right-6 md:bottom-6 md:w-auto md:px-5"
        >
            <span
                aria-hidden="true"
                className="absolute inset-0 -z-10 animate-ping rounded-full bg-primary/40 [animation-duration:2.5s] [animation-iteration-count:3] motion-reduce:hidden"
            />
            <Sparkles className="h-6 w-6 transition-transform group-hover:rotate-12 md:h-5 md:w-5" />
            <span className="hidden text-sm font-semibold md:inline">
                Ask AI
            </span>
            <kbd className="hidden h-5 items-center rounded bg-white/20 px-1.5 font-mono text-[10px] font-semibold md:inline-flex">
                {assistantShortcutLabel}
            </kbd>
        </button>
    );
}
