import { Label } from '@/components/ui/label';

export type EntryType = 'expense' | 'income' | 'refund';

/** A refund is money back on spending, so it is filed under a spending category. */
export const categoryTypeFor = (type: string): 'expense' | 'income' => (type === 'income' ? 'income' : 'expense');

const OPTIONS: { value: EntryType; label: string; active: string }[] = [
  { value: 'expense', label: 'Expense', active: 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/20' },
  { value: 'income', label: 'Income', active: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' },
  { value: 'refund', label: 'Refund', active: 'bg-sky-500/15 text-sky-600 dark:text-sky-400 border-sky-500/20' },
];

export function TransactionTypePicker({ value, onChange }: { value: string; onChange: (type: EntryType) => void }) {
  return (
    <div>
      <Label className="text-xs font-medium text-muted-foreground mb-1.5 block">Transaction Type</Label>
      <div className="grid grid-cols-3 gap-2 rounded-xl bg-muted/40 p-1 border border-border/60" role="radiogroup" aria-label="Transaction type">
        {OPTIONS.map((option) => (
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
      {value === 'refund' && (
        <p className="mt-1.5 text-[11px] text-muted-foreground">
          Money back on a purchase. It adds to the account and comes off the category’s spending, not counted as income.
        </p>
      )}
    </div>
  );
}
