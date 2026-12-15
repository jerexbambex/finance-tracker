import { Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Camera,
    Loader2,
    Paperclip,
    Sparkles,
    Upload,
} from 'lucide-react';
import { useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { prefersWebcam, WebcamCapture } from '@/components/webcam-capture';
import { formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

/** What a scanned receipt says, in the transaction's own fields; any may be missing. */
export interface ReceiptDraft {
    type: 'expense' | 'refund';
    description: string | null;
    amount: number | null;
    currency: string | null;
    date: string | null;
    category_id: string | null;
    /** "history": how the user filed this shop before; "receipt": what was bought. */
    category_source: 'history' | 'receipt' | null;
    /** The account it was most likely paid from, or null to keep the user's choice. */
    account_id: string | null;
    /** The items, tax and payment, ready for the notes field. */
    notes: string | null;
    items: Array<{ name: string; amount: number }>;
    tax: number | null;
    payment_method: string | null;
    /** False when the total may be misread: the user should check it. */
    legible: boolean;
    /** Purchases already recorded with the same amount and about the same date. */
    matches: Array<{
        id: string;
        description: string;
        amount: number;
        currency: string;
        date: string;
        account_name: string | null;
        has_receipt: boolean;
    }>;
}

type State =
    | { status: 'idle' }
    | { status: 'scanning' }
    | { status: 'done'; draft: ReceiptDraft; file: File }
    | { status: 'error'; message: string; plan: boolean };

/** Phone photos are 3–8 MB; this is plenty to read a receipt and keeps uploads quick on mobile data. */
const MAX_EDGE = 2000;

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Turns a photo upright and shrinks it to a JPEG before upload. Falls back to
 * the original when the browser can't decode it (HEIC on desktop Chrome, a PDF).
 */
async function shrink(file: File): Promise<File> {
    if (!file.type.startsWith('image/')) return file;

    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(
            1,
            MAX_EDGE / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas
            .getContext('2d')
            ?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', 0.85),
        );
        if (!blob) return file;
        // Already small and in a format the server takes: keep the original.
        if (blob.size >= file.size && /^image\/(jpeg|png)$/.test(file.type))
            return file;

        const name = file.name.replace(/\.[^.]+$/, '') || 'receipt';
        return new File([blob], `${name}.jpg`, { type: 'image/jpeg' });
    } catch {
        return file;
    }
}

/**
 * "Take photo" / "Upload": sends the receipt to be read, then hands the draft
 * and the file to the form, which fills itself in for the user to check. If
 * the purchase looks already recorded (a statement import, say), offers to
 * put the receipt on that one instead.
 */
export function ReceiptScanner({
    onDraft,
    compact = false,
}: {
    onDraft: (draft: ReceiptDraft, file: File) => void;
    /** Tighter layout for the quick-add sheet. */
    compact?: boolean;
}) {
    const camera = useRef<HTMLInputElement>(null);
    const upload = useRef<HTMLInputElement>(null);
    const [state, setState] = useState<State>({ status: 'idle' });
    const [attaching, setAttaching] = useState<string | null>(null);
    const [webcam, setWebcam] = useState(false);

    // Computers: the in-page webcam. Phones: their own camera app.
    const takePhoto = () => {
        if (prefersWebcam()) setWebcam(true);
        else camera.current?.click();
    };

    const scan = async (picked: File) => {
        setState({ status: 'scanning' });
        const file = await shrink(picked);
        const body = new FormData();
        body.append('receipt', file);

        try {
            const response = await fetch('/receipts/scan', {
                method: 'POST',
                body,
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
            });
            const json = await response.json().catch(() => null);

            if (!response.ok) {
                const errors = json?.errors ?? {};
                setState({
                    status: 'error',
                    message:
                        errors.receipt?.[0] ??
                        json?.message ??
                        'The receipt could not be read. Try again.',
                    plan: Boolean(errors.plan),
                });
                return;
            }

            setState({ status: 'done', draft: json.draft, file });
            onDraft(json.draft, file);
        } catch {
            setState({
                status: 'error',
                message:
                    'The receipt could not be sent. Check your connection and try again.',
                plan: false,
            });
        }
    };

    const picked = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (file) void scan(file);
    };

    const attach = (id: string, file: File) => {
        setAttaching(id);
        router.post(
            `/transactions/${id}/receipt`,
            { receipt: file },
            { forceFormData: true, onFinish: () => setAttaching(null) },
        );
    };

    const busy = state.status === 'scanning';
    const done = state.status === 'done' ? state : null;

    return (
        <div
            className={cn(
                'rounded-xl border border-dashed border-border/80 bg-muted/30',
                compact ? 'p-2.5' : 'p-3',
            )}
        >
            <WebcamCapture
                open={webcam}
                onOpenChange={setWebcam}
                onCapture={(file) => void scan(file)}
            />
            {/* capture opens the camera straight away on phones; computers use the webcam dialog above. */}
            <input
                ref={camera}
                type="file"
                accept="image/*"
                capture="environment"
                className="hidden"
                onChange={picked}
            />
            <input
                ref={upload}
                type="file"
                accept="image/jpeg,image/png,.pdf"
                className="hidden"
                onChange={picked}
            />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex min-w-0 items-center gap-2 text-xs text-muted-foreground">
                    {busy ? (
                        <Loader2 className="h-3.5 w-3.5 shrink-0 animate-spin text-primary" />
                    ) : (
                        <Sparkles className="h-3.5 w-3.5 shrink-0 text-primary" />
                    )}
                    <span>
                        {busy
                            ? 'Reading your receipt…'
                            : done
                              ? 'Filled in from your receipt. Check it before saving.'
                              : 'Snap a receipt and we’ll fill this in.'}
                    </span>
                </div>
                <div className="flex gap-1.5">
                    <Button
                        type="button"
                        size="sm"
                        className="h-8 rounded-lg text-xs"
                        disabled={busy}
                        onClick={takePhoto}
                    >
                        <Camera className="mr-1.5 h-3.5 w-3.5" />
                        {done ? 'Retake' : 'Take photo'}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-8 rounded-lg text-xs"
                        disabled={busy}
                        onClick={() => upload.current?.click()}
                        aria-label="Upload a receipt"
                    >
                        <Upload className="h-3.5 w-3.5 sm:mr-1.5" />
                        <span className="hidden sm:inline">Upload</span>
                    </Button>
                </div>
            </div>

            {state.status === 'error' && (
                <p className="mt-2 text-xs text-destructive">
                    {state.message}{' '}
                    {state.plan && (
                        <Link
                            href="/settings/billing"
                            className="font-medium underline"
                        >
                            See plans
                        </Link>
                    )}
                </p>
            )}

            {done && (
                <p className="mt-2 text-[11px] text-muted-foreground">
                    {[
                        done.draft.items.length > 0 &&
                            `${done.draft.items.length} item${done.draft.items.length === 1 ? '' : 's'} read`,
                        done.draft.category_source === 'history' &&
                            'category from how you filed this shop before',
                        done.draft.type === 'refund' && 'recorded as a refund',
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            )}

            {done && !done.draft.legible && (
                <p className="mt-2 flex items-center gap-1.5 text-xs text-amber-600 dark:text-amber-400">
                    <AlertTriangle className="h-3.5 w-3.5 shrink-0" />
                    Part of the receipt was hard to read. Check the amount.
                </p>
            )}

            {done && done.draft.matches.length > 0 && (
                <div className="mt-3 space-y-2">
                    <p className="text-xs font-medium">
                        Already recorded? This may be one of these:
                    </p>
                    {done.draft.matches.map((match) => (
                        <div
                            key={match.id}
                            className="flex items-center justify-between gap-2 rounded-lg border border-border/70 bg-background/80 px-3 py-2"
                        >
                            <div className="min-w-0 text-xs">
                                <p className="truncate font-medium">
                                    {match.description}
                                </p>
                                <p className="text-muted-foreground">
                                    {formatCurrency(
                                        match.amount,
                                        match.currency,
                                    )}{' '}
                                    · {match.date}
                                    {match.account_name
                                        ? ` · ${match.account_name}`
                                        : ''}
                                    {match.has_receipt
                                        ? ' · has a receipt'
                                        : ''}
                                </p>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                className="h-7 shrink-0 rounded-lg text-[11px]"
                                disabled={attaching !== null}
                                onClick={() => attach(match.id, done.file)}
                            >
                                <Paperclip className="mr-1 h-3 w-3" />
                                {attaching === match.id
                                    ? 'Attaching…'
                                    : match.has_receipt
                                      ? 'Replace its receipt'
                                      : 'Attach receipt'}
                            </Button>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
