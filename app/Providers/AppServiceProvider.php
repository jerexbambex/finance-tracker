<?php

namespace App\Providers;

use App\Ai\Web\AssistantWebChat;
use App\Filament\Resources\ActivityLogs\ActivityResource;
use App\Models\GoalContribution;
use App\Models\Transaction;
use App\Observers\GoalContributionObserver;
use App\Observers\TransactionObserver;
use App\Services\Sms\LogSms;
use App\Services\Sms\NoSms;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TermiiSms;
use App\Support\ActivityLog\ImpersonationActivityLogger;
use App\Support\ActivityLog\LoginActivityLogger;
use App\Support\ActivityLog\NotificationActivityLogger;
use App\Support\ActivityLog\ResourceActivityObserver;
use App\Support\PhoneNumbers;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Converse\Drivers\Web\WebChat;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use STS\FilamentImpersonate\Events\EnterImpersonation;
use STS\FilamentImpersonate\Events\LeaveImpersonation;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Lets /chat/{thread} open a past chat (see AssistantController).
        $this->app->bind(WebChat::class, AssistantWebChat::class);

        // Texts (phone number codes): Termii in production, the log locally, none when unset.
        $this->app->bind(SmsSender::class, fn () => match (config('services.sms.driver')) {
            'termii' => new TermiiSms((array) config('services.termii')),
            'log' => new LogSms,
            default => new NoSms,
        });
    }

    public function boot(): void
    {
        Transaction::observe(TransactionObserver::class);
        GoalContribution::observe(GoalContributionObserver::class);

        $this->registerActivityLogging();
        $this->registerApiResponses();
        $this->registerApiRateLimits();
        $this->registerPasswordResetLinks();
    }

    /**
     * Reset links are built from APP_URL, never from the request's host: a
     * request that sets Host (or X-Forwarded-Host, straight to the origin)
     * must not be able to send a victim a link to another site.
     */
    private function registerPasswordResetLinks(): void
    {
        ResetPassword::createUrlUsing(fn (object $notifiable, string $token) => rtrim((string) config('app.url'), '/').route('password.reset', [
            'token' => $token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));
    }

    /**
     * The mobile API's envelope: { success, data, message?, pagination? } on
     * success, { success: false, message, errors?, data? } on failure.
     */
    private function registerApiResponses(): void
    {
        ResponseFactory::macro('apiSuccess', function (mixed $data = null, ?string $message = null, int $status = 200, ?array $pagination = null): JsonResponse {
            /** @var ResponseFactory $this */
            return $this->json(array_filter([
                'success' => true,
                'data' => $data,
                'message' => $message,
                'pagination' => $pagination,
            ], fn ($value, $key) => $key === 'data' || $value !== null, ARRAY_FILTER_USE_BOTH), $status);
        });

        ResponseFactory::macro('apiError', function (string $message, int $status = 400, ?array $errors = null, mixed $data = null): JsonResponse {
            /** @var ResponseFactory $this */
            return $this->json(array_filter([
                'success' => false,
                'message' => $message,
                'errors' => $errors,
                'data' => $data,
            ], fn ($value) => $value !== null), $status);
        });
    }

    private function registerApiRateLimits(): void
    {
        // Password, two-factor and refresh attempts: per email, phone number (in any
        // form it's typed) or token and IP, so one attacker can't lock everyone out
        // and one account can't be guessed at.
        RateLimiter::for('api-auth', function (Request $request) {
            $login = $request->input('email') ?: $request->input('phone');
            $who = is_string($login) && $login !== ''
                ? PhoneNumbers::loginKey($login)
                : substr((string) $request->input('challengeToken', $request->input('refreshToken')), 0, 40);

            return [
                Limit::perMinute(5)->by('api-auth:'.$who.'|'.$request->ip()),
                Limit::perMinute(30)->by('api-auth-ip:'.$request->ip()),
                // The IP comes from X-Forwarded-For, which a client can change on
                // every request; this one holds per account whatever the IP says.
                Limit::perMinute(10)->by('api-auth-who:'.$who),
            ];
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
    }

    /**
     * Admin audit trail shown on the Activity Log page: logins, notifications,
     * and changes to every model an admin panel resource manages.
     */
    private function registerActivityLogging(): void
    {
        Event::listen(Login::class, LoginActivityLogger::class);
        Event::listen([EnterImpersonation::class, LeaveImpersonation::class], ImpersonationActivityLogger::class);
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
