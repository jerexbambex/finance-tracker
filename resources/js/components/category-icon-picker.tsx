import { CategoryIcon } from '@/components/category-icon';
import {
    CATEGORY_ICON_KEYS,
    categoryIconLabel,
} from '@/components/category-icons';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

/**
 * Picks a category's icon from Margin's set. Choosing the selected icon
 * again clears it (the category then shows a dot of its colour).
 */
export function CategoryIconPicker({
    labelId,
    value,
    color,
    onChange,
    invalid,
}: {
    /** The id of the field's visible label. */
    labelId?: string;
    value: string;
    color?: string | null;
    onChange: (icon: string) => void;
    invalid?: boolean;
}) {
    return (
        <ToggleGroup
            type="single"
            value={value}
            onValueChange={onChange}
            aria-labelledby={labelId}
            aria-label={labelId ? undefined : 'Icon'}
            className={`mt-1.5 grid max-h-52 grid-cols-[repeat(auto-fill,minmax(2.75rem,1fr))] gap-1 overflow-y-auto rounded-xl border bg-background/80 p-1.5 ${invalid ? 'border-destructive' : 'border-border/70'}`}
        >
            {CATEGORY_ICON_KEYS.map((key) => (
                <ToggleGroupItem
                    key={key}
                    value={key}
                    aria-label={categoryIconLabel(key)}
                    title={categoryIconLabel(key)}
                    className="h-11 w-full rounded-lg data-[state=on]:bg-muted data-[state=on]:ring-1 data-[state=on]:ring-primary"
                >
                    <CategoryIcon
                        icon={key}
                        color={value === key ? color : null}
                        className="size-5"
                    />
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}
