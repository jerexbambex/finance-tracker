<?php

namespace App\Models;

use App\Notifications\EmailAddressChanged;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Billable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;
use STS\FilamentImpersonate\Facades\Impersonation;

class User extends Authenticatable implements FilamentUser, MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasApiTokens, HasFactory, HasRoles, HasUuids, LogsActivity, MustVerifyEmail, Notifiable, TwoFactorAuthenticatable;

    private ?Plan $resolvedPlan = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'email_verified_at',
        'base_currency',
        'timezone',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'pin',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'pin' => 'hashed',
            'pin_set_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'onboarding' => 'array',
            'plan_assigned_at' => 'datetime',
        ];
    }

    /** A plan given from the admin panel; see App\Services\Billing\PlanAssignment. */
    public function assignedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'assigned_plan_id');
    }

    public function planAssignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'plan_assigned_by');
    }

    public function aiUsageRecords()
    {
        return $this->hasMany(AiUsageRecord::class);
    }

    public function accounts()
    {
        return $this->hasMany(Account::class);
    }

    public function categories()
    {
        return $this->hasMany(Category::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function budgets()
    {
        return $this->hasMany(Budget::class);
    }

    public function testimonials()
    {
        return $this->hasMany(Testimonial::class);
    }

    public function goals()
    {
        return $this->hasMany(Goal::class);
    }

    /** What the user answered in the Margin app's first-run questions. */
    public function onboardingAnswers(): HasOne
    {
        return $this->hasOne(OnboardingAnswers::class);
    }

    /** Phones that log in to the app with the PIN alone. */
    public function trustedDevices(): HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    public function recurringTransactions()
    {
        return $this->hasMany(RecurringTransaction::class);
    }

    /** What the user says they earn a month; null clears it. */
    public function declareIncome(float|int|string|null $amount, ?string $currency = null): void
    {
        $this->forceFill([
            'declared_income' => $amount === null ? null : (int) round($amount * 100),
            'declared_income_currency' => $amount === null ? null : ($currency ?: ($this->base_currency ?: 'USD')),
        ])->save();
    }

    /**
     * Midnight of the user's current calendar day, expressed in the app's
     * timezone so it compares directly with stored DATE columns. Falls back
     * to the app timezone until the browser has reported one.
     */
    public function localToday(): Carbon
    {
        return Carbon::parse(now($this->timezone ?: config('app.timezone'))->toDateString());
    }

    public function reminders()
    {
        return $this->hasMany(Reminder::class);
    }

    public function savedFilters()
    {
        return $this->hasMany(SavedFilter::class);
    }

    public function netWorthSnapshots()
    {
        return $this->hasMany(NetWorthSnapshot::class);
    }

    protected static function booted(): void
    {
        // Receipts are media rows on the user's transactions; the database
        // cascade removes the transactions without model events, so the
        // files would outlive the account.
        static::deleting(function (User $user) {
            Media::query()
                ->where('model_type', (new Transaction)->getMorphClass())
                ->whereIn('model_id', $user->transactions()->select('id'))
                ->each(fn (Media $media) => $media->delete());
        });

        // Tell the old address, whichever way the email was changed.
        static::updated(function (User $user) {
            $old = $user->getOriginal('email');
            if ($user->wasChanged('email') && is_string($old) && $old !== '') {
                Notification::route('mail', $old)->notify(new EmailAddressChanged($user->name, $user->email));
            }
        });
    }

    /** Only super admins impersonate: the read-only admin role must not borrow anyone's rights. */
    public function canImpersonate(): bool
    {
        return $this->hasRole('super_admin');
    }

    /** Staff accounts are never impersonated, so impersonation can't climb to another admin's rights. */
    public function canBeImpersonated(): bool
    {
        return ! $this->hasAnyRole(['admin', 'super_admin']);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Allow if user has admin role OR if someone is impersonating (the impersonator has admin access)
        if (Impersonation::isImpersonating()) {
            return true;
        }

        return $this->hasRole('admin') || $this->hasRole('super_admin');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'email_verified_at', 'phone'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * The plan whose limits apply: one assigned by an admin, else the one
     * behind an active (or cancelled but still paid-up) subscription, else the
     * default free plan.
     */
    public function plan(): Plan
    {
        if ($this->resolvedPlan) {
            return $this->resolvedPlan;
        }

        if ($this->assigned_plan_id && $this->assignedPlan) {
            return $this->resolvedPlan = $this->assignedPlan;
        }

        $subscription = $this->subscription('default');
        $plan = $subscription?->valid() ? Plan::forStripePrice($subscription->stripe_price) : null;

        return $this->resolvedPlan = $plan ?? Plan::defaultPlan();
    }

    /** Reloading the user must not keep serving the plan cached before it. */
    public function refresh()
    {
        $this->forgetPlan();

        return parent::refresh();
    }

    /** Drops the plan cached by plan(), after the assignment or subscription changes. */
    public function forgetPlan(): void
    {
        $this->resolvedPlan = null;
        $this->unsetRelation('assignedPlan');
    }
}
