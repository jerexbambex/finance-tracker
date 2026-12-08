<?php

namespace App\Providers;

use App\Ai\Web\AssistantWebChat;
use App\Filament\Resources\ActivityLogs\ActivityResource;
use App\Models\GoalContribution;
use App\Models\Transaction;
use App\Observers\GoalContributionObserver;
use App\Observers\TransactionObserver;
use App\Support\ActivityLog\LoginActivityLogger;
use App\Support\ActivityLog\NotificationActivityLogger;
use App\Support\ActivityLog\ResourceActivityObserver;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\Events\Login;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Converse\Drivers\Web\WebChat;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Lets /chat/{thread} open a past chat (see AssistantController).
        $this->app->bind(WebChat::class, AssistantWebChat::class);
    }

    public function boot(): void
    {
        Transaction::observe(TransactionObserver::class);
        GoalContribution::observe(GoalContributionObserver::class);

        $this->registerActivityLogging();
    }

    /**
     * Admin audit trail shown on the Activity Log page: logins, notifications,
     * and changes to every model an admin panel resource manages.
     */
    private function registerActivityLogging(): void
    {
        Event::listen(Login::class, LoginActivityLogger::class);
        Event::listen(NotificationSent::class, NotificationActivityLogger::class);
        Event::listen(NotificationFailed::class, NotificationActivityLogger::class);
        // App\Listeners\RecordAgentUsage is auto-discovered: registering it here too would record every AI call twice.

        // Panels finish registering their resources during boot, so wait for it.
        $this->app->booted(function () {
            collect(Filament::getPanels())
                ->flatMap(fn (Panel $panel) => $panel->getResources())
                ->reject(fn (string $resource) => $resource === ActivityResource::class)
                ->map(fn (string $resource) => $resource::getModel())
                ->unique()
                // These log their own changes through LogsActivity; observing
                // them too would write every change twice.
                ->reject(fn (string $model) => in_array(LogsActivity::class, class_uses_recursive($model), true))
                ->each(fn (string $model) => $model::observe(ResourceActivityObserver::class));
        });
    }
}
