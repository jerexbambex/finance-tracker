<?php

namespace App\Support\ActivityLog;

use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;

/**
 * Logs every successful login, with IP and user agent, under the "Access" log.
 */
class LoginActivityLogger
{
    public const LOG_NAME = 'Access';

    public function handle(Login $event): void
    {
        $logger = activity(self::LOG_NAME)
            ->event('Login')
            ->withProperties(['ip' => request()->ip(), 'user_agent' => request()->userAgent()]);

        if ($event->user instanceof Model) {
            $logger->performedOn($event->user);
        }

        $logger->log(ResourceActivityObserver::userName($event->user).' logged in');
    }
}
