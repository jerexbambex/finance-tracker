<?php

namespace App\Support\ActivityLog;

use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Logs create/update/delete made through the admin panel on models behind a
 * panel resource, under the "Resource" log. Writes from the user-facing app,
 * the scheduler and queue jobs are not admin actions and are skipped. Hidden
 * attributes (passwords, tokens, 2FA secrets) are never written to the log.
 *
 * All values are raw database values, so Old and New compare like for like.
 */
class ResourceActivityObserver
{
    public const LOG_NAME = 'Resource';

    public function created(Model $model): void
    {
        if (! Filament::isServing()) {
            return;
        }

        $this->log($model, 'Created', ['attributes' => $this->loggable($model, $model->getAttributes())]);
    }

    public function updated(Model $model): void
    {
        if (! Filament::isServing()) {
            return;
        }

        $changes = $model->getChanges();

        $this->log($model, 'Updated', [
            // The original still holds the pre-save values during "updated".
            'old' => $this->loggable($model, array_intersect_key($model->getRawOriginal(), $changes)),
            'attributes' => $this->loggable($model, $changes),
        ]);
    }

    public function deleted(Model $model): void
    {
        if (! Filament::isServing()) {
            return;
        }

        // Keep what was deleted: the subject id alone no longer resolves.
        $this->log($model, 'Deleted', ['old' => $this->loggable($model, $model->getRawOriginal())]);
    }

    /**
     * @param  array{old?: array<string, mixed>, attributes?: array<string, mixed>}  $changes
     */
    private function log(Model $model, string $event, array $changes = []): void
    {
        $description = Str::of(class_basename($model))->headline().' '.$event;

        if ($user = auth()->user()) {
            $description .= ' by '.self::userName($user);
        }

        activity(self::LOG_NAME)
            ->event($event)
            ->performedOn($model)
            ->withChanges(array_filter($changes))
            ->log($description);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function loggable(Model $model, array $values): array
    {
        if ($model->getVisible() !== []) {
            $values = array_intersect_key($values, array_flip($model->getVisible()));
        }

        return array_diff_key($values, array_flip($model->getHidden()));
    }

    public static function userName(Authenticatable $user): string
    {
        return $user instanceof Model ? Filament::getUserName($user) : 'Anonymous';
    }
}
