import { CATEGORY_ICONS } from '@/components/category-icons';
import { cn } from '@/lib/utils';

export interface CategoryLook {
    name: string;
    color?: string | null;
    icon?: string | null;
}

/**
 * The category's colour, mixed toward the text colour so dark colours stay
 * visible in dark mode and light ones in light mode.
 */
function inkFor(color?: string | null): string {
    return color
        ? `color-mix(in oklab, ${color} 78%, var(--color-foreground))`
        : 'var(--color-muted-foreground)';
}

/**
 * A category's icon in its colour, or a dot of its colour when it has no
 * icon. Decorative: the category's name is always shown next to it.
 */
export function CategoryIcon({
    icon,
    color,
    className,
}: Readonly<{
    icon?: string | null;
    color?: string | null;
    className?: string;
}>) {
    const drawing = icon ? CATEGORY_ICONS[icon] : undefined;

    if (!drawing) {
        return (
            <span
                aria-hidden
                className={cn(
                    'inline-flex size-4 shrink-0 items-center justify-center',
                    className,
                )}
            >
                <span
                    className="size-2.5 rounded-full"
                    style={{ backgroundColor: color || 'var(--color-primary)' }}
                />
            </span>
        );
    }

    return (
        <svg
            aria-hidden
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={1.5}
            strokeLinecap="round"
            strokeLinejoin="round"
            className={cn('size-4 shrink-0', className)}
            style={{ color: inkFor(color) }}
        >
            {drawing}
        </svg>
    );
}

/** The icon in a round tile tinted with the category's colour. */
export function CategoryBadge({
    icon,
    color,
    className,
}: Readonly<{
    icon?: string | null;
    color?: string | null;
    className?: string;
}>) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex size-8 shrink-0 items-center justify-center rounded-full border border-border bg-card',
                className,
            )}
            style={
                icon && color
                    ? {
                          backgroundColor: `color-mix(in oklab, ${color} 12%, transparent)`,
                          borderColor: 'transparent',
                      }
                    : undefined
            }
        >
            <CategoryIcon icon={icon} color={color} />
        </span>
    );
}

/** A category's icon and name, for select options. */
export function CategoryOption({
    category,
}: Readonly<{ category: CategoryLook }>) {
    return (
        <span className="flex min-w-0 items-center gap-2">
            <CategoryIcon
                icon={category.icon}
                color={category.color}
                className="size-3.5"
            />
            <span className="truncate">{category.name}</span>
        </span>
    );
}
