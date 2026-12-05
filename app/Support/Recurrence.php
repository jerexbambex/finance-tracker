<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Steps a schedule forward by one period.
 *
 * Month-based steps land on the anchor day, clamped to the length of the
 * month: a schedule anchored on the 31st runs Jan 31, Feb 28, Mar 31.
 * Plain addMonth() overflows instead (Jan 31 + 1 month = Mar 3), which
 * skipped February and then left the schedule on the 3rd for good.
 */
class Recurrence
{
    /**
     * @param  int|null  $anchorDay  Day of month the schedule is meant to fall on;
     *                               defaults to the day of $date.
     */
    public static function next(CarbonInterface $date, ?string $frequency, ?int $anchorDay = null): CarbonInterface
    {
        $months = match ($frequency) {
            'daily', 'weekly', 'biweekly' => null,
            'quarterly' => 3,
            'yearly' => 12,
            default => 1,
        };

        if ($months === null) {
            return match ($frequency) {
                'daily' => $date->copy()->addDay(),
                'weekly' => $date->copy()->addWeek(),
                default => $date->copy()->addWeeks(2),
            };
        }

        $target = $date->copy()->startOfMonth()->addMonths($months);

        return $target->setDay(min($anchorDay ?? $date->day, $target->daysInMonth));
    }
}
