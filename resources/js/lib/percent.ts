/**
 * A share (0–1) as a whole percentage for display. Some usage never shows
 * as 0% (it's "<1%"), and anything short of the whole never shows as 100%.
 */
export function formatShare(ratio: number): string {
    if (ratio > 0 && ratio < 0.01) {
        return '<1%';
    }
    if (ratio < 1 && ratio > 0.99) {
        return '99%';
    }

    return `${Math.round(ratio * 100)}%`;
}

/** Bar width, with a sliver for any usage at all so the bar isn't empty. */
export function barWidth(ratio: number): string {
    return `${ratio > 0 ? Math.max(2, Math.min(100, ratio * 100)) : 0}%`;
}
