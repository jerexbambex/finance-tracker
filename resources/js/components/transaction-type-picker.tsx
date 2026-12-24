import { Label } from '@/components/ui/label';

export type EntryType = 'expense' | 'income' | 'refund' | 'neutral';

/** A refund is money back on spending, so it is filed under a spending category. */
export const categoryTypeFor = (type: string): 'expense' | 'income' => (type === 'income' ? 'income' : 'expense');

const OPTIONS: { value: EntryType; label: string; active: string }[] = [
  { value: 'expense', label: 'Expense', active: 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/20' },
  { value: 'income', label: 'Income', active: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' },
  { value: 'refund', label: 'Refund', active: 'bg-sky-500/15 text-sky-600 dark:text-sky-400 border-sky-500/20' },
];

/** Only on a transaction that already is: money that is neither income nor spending. */
const NEUTRAL: (typeof OPTIONS)[number] = { value: 'neutral', label: 'Neither', active: 'bg-background text-foreground border-border' };

export function TransactionTypePicker({ value, onChange, allowNeutral = false }: { value: string; onChange: (type: EntryType) => void; allowNeutral?: boolean }) {
  const options = allowNeutral ? [...OPTIONS, NEUTRAL] : OPTIONS;
  return (
    <div>
      <Label className="text-xs font-medium text-muted-foreground mb-1.5 block">Transaction Type</Label>
      <div className={`grid ${allowNeutral ? 'grid-cols-4' : 'grid-cols-3'} gap-2 rounded-xl bg-muted/40 p-1 border border-border/60`} role="radiogroup" aria-label="Transaction type">
        {options.map((option) => (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={value === option.value}
            onClick={() => onChange(option.value)}
            className={`rounded-lg py-2 text-xs font-semibold transition-all ${
              value === option.value ? `${option.active} shadow-xs border` : 'text-muted-foreground hover:text-foreground'
            }`}
          >
            {option.label}
          </button>
        ))}
      </div>
      {value === 'neutral' && (
        <p className="mt-1.5 text-[11px] text-muted-foreground">
          Money that isn’t income or spending, like a loan paid back or money held for someone. It only changes the account’s balance.
        </p>
      )}
      {value === 'refund' && (
        <p className="mt-1.5 text-[11px] text-muted-foreground">
          Money back on a purchase. It adds to the account and comes off the category’s spending, not counted as income.
        </p>
      )}
    </div>
  );
}
