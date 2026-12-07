<?php

namespace App\Support\ActivityLog;

use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Logs create/update/delete on every model behind an admin panel resource,
 * under the "Resource" log. Hidden attributes (passwords, tokens, 2FA
 * secrets) are never written to the log.
 */
class ResourceActivityObserver
{
    public const LOG_NAME = 'Resource';

    public function created(Model $model): void
    {
        $this->log($model, 'Created', ['attributes' => $this->loggable($model, $model->getAttributes())]);
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();

        // A remember-token refresh on login isn't an edit anyone made.
        if (array_keys($changes) === ['remember_token']) {
            return;
        }

        $this->log($model, 'Updated', [
            // getOriginal() still holds the pre-save values during "updated".
            'old' => $this->loggable($model, array_intersect_key($model->getOriginal(), $changes)),
            'attributes' => $this->loggable($model, $changes),
        ]);
    }

    public function deleted(Model $model): void
    {
        $this->log($model, 'Deleted');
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
