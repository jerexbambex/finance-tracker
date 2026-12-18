<?php

namespace App\Support\ActivityLog;

use Illuminate\Database\Eloquent\Model;
use STS\FilamentImpersonate\Events\EnterImpersonation;
use STS\FilamentImpersonate\Events\LeaveImpersonation;

/**
 * Logs when an admin starts and stops impersonating someone, under the
 * "Access" log, caused by the admin. Changes made while impersonating are
 * logged as the impersonated user, so this is what ties them to the admin.
 */
class ImpersonationActivityLogger
{
    public function handle(EnterImpersonation|LeaveImpersonation $event): void
    {
        $entering = $event instanceof EnterImpersonation;

        $logger = activity(LoginActivityLogger::LOG_NAME)
            ->event($entering ? 'Impersonation started' : 'Impersonation ended')
            ->withProperties(['ip' => request()->ip(), 'user_agent' => request()->userAgent()]);

        if ($event->impersonator instanceof Model) {
            $logger->causedBy($event->impersonator);
        }
        if ($event->impersonated instanceof Model) {
            $logger->performedOn($event->impersonated);
        }

        $logger->log(sprintf(
            '%s %s impersonating %s',
            ResourceActivityObserver::userName($event->impersonator),
            $entering ? 'started' : 'stopped',
            $event->impersonated ? ResourceActivityObserver::userName($event->impersonated) : 'a user',
        ));
    }
}
