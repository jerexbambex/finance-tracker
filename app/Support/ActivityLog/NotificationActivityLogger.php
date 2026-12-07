<?php

namespace App\Support\ActivityLog;

use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Str;

/**
 * Logs every notification sent or failed, with its recipient, under the
 * "Notification" log.
 */
class NotificationActivityLogger
{
    public const LOG_NAME = 'Notification';

    public function handle(NotificationSent|NotificationFailed $event): void
    {
        $description = class_basename($event->notification).' Notification '
            .($event instanceof NotificationSent ? 'sent' : 'failed');

        $recipient = method_exists($event->notifiable, 'routeNotificationFor')
            ? $event->notifiable->routeNotificationFor($event->channel)
            : null;

        if (is_string($recipient)) {
            $description .= ' to '.$recipient;
        }

        activity(self::LOG_NAME)
            ->causedByAnonymous()
            ->event(Str::of(class_basename($event))->headline()->toString())
            ->log($description);
    }
}
