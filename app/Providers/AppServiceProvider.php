<?php

namespace App\Providers;

use App\Database\PostgresConnection;
use App\Listeners\GuardOutboundMail;
use App\Listeners\LogOutgoingMail;
use App\Models\Bid;
use App\Models\Company;
use App\Models\Contractor;
use App\Models\ContractorContact;
use App\Models\DocumentSetting;
use App\Models\DoorConfiguration;
use App\Models\Employee;
use App\Models\EmployeePayRate;
use App\Models\Product;
use App\Models\Profession;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Skill;
use App\Models\TakeoffAssemblyTemplate;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use App\Models\UserLoginLog;
use App\Models\UserPresenceDevice;
use App\Observers\AuditModelObserver;
use App\Observers\BidObserver;
use App\Observers\EmployeeObserver;
use App\Observers\ProjectObserver;
use App\Observers\QuotationObserver;
use App\Observers\SkillObserver;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TwilioSmsSender;
use App\Services\UserActivityLogger;
use App\Support\DocumentAppearance;
use App\Support\LoginAudit;
use App\Support\LoginDevice;
use App\Support\LoginLockout;
use App\Support\ProductionHttps;
use App\Support\SessionControl;
use App\Support\SmsSendTrace;
use App\Support\TakeoffAccess;
use App\Support\TakeoffOptionCache;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use PhpOffice\PhpWord\Settings as WordSettings;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Connection::resolverFor('pgsql', function ($connection, $database, $prefix, $config) {
            return new PostgresConnection($connection, $database, $prefix, $config);
        });

        $this->app->singleton(SmsSendTrace::class);

        $this->app->bind(SmsSender::class, function ($app): SmsSender {
            $sid = config('services.twilio.sid');
            $token = config('services.twilio.token');
            $from = config('services.twilio.from');
            $messagingService = config('services.twilio.messaging_service_sid');
            $configured = is_string($sid) && trim($sid) !== ''
                && is_string($token) && trim($token) !== ''
                && (
                    (is_string($messagingService) && trim($messagingService) !== '')
                    || (is_string($from) && trim($from) !== '')
                );

            if ($app->environment('testing') || ! $configured) {
                if (! $app->environment('testing') && ! $app->environment('local')) {
                    Log::warning('SMS sender is using the log fallback because Twilio is not fully configured.', [
                        'has_sid' => is_string($sid) && trim($sid) !== '',
                        'has_token' => is_string($token) && trim($token) !== '',
                        'has_from' => is_string($from) && trim($from) !== '',
                        'has_messaging_service' => is_string($messagingService) && trim($messagingService) !== '',
                    ]);
                }

                return new LogSmsSender;
            }

            return new TwilioSmsSender;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn (): Password => Password::min(12)->mixedCase()->numbers()->symbols());
        WordSettings::setOutputEscapingEnabled(true);
        ProductionHttps::enforce();
        Event::listen(MessageSending::class, GuardOutboundMail::class);
        Event::listen(MessageSent::class, LogOutgoingMail::class);
        $this->registerActivityAuditing();
        $this->registerApiRateLimiter();

        Gate::before(function (User $user, string $ability): ?bool {
            if ($user->bypassesPermissionChecks()) {
                return true;
            }

            if ($ability === 'view-government-opportunities') {
                return false;
            }

            if ($ability === 'correct-records') {
                return null;
            }

            return null;
        });

        Gate::define('view-government-opportunities', fn (User $user): bool => $user->bypassesPermissionChecks());

        foreach (array_keys(config('access.permissions', [])) as $permission) {
            Gate::define($permission, function (User $user) use ($permission): bool {
                if (
                    in_array($permission, ['view-users', 'create-users', 'update-users'], true)
                    && $user->canManageClientUsers()
                ) {
                    return true;
                }

                return $user->hasPermission($permission);
            });
        }

        Gate::define('correct-records', fn (User $user): bool => $user->canCorrectRecords());
        Gate::define('manage-user-levels', fn (User $user): bool => $user->bypassesPermissionChecks());

        foreach ([
            'view-takeoffs' => 'canView',
            'create-takeoffs' => 'canCreate',
            'update-takeoffs' => 'canUpdate',
            'delete-takeoffs' => 'canDelete',
            'approve-takeoffs' => 'canApprove',
            'view-takeoff-pricing' => 'canViewPricing',
            'export-takeoffs' => 'canExport',
            'convert-takeoffs' => 'canConvert',
        ] as $permission => $method) {
            Gate::define($permission, fn (User $user): bool => TakeoffAccess::{$method}($user));
        }

        Vite::prefetch(concurrency: 3);

        View::composer('admin.*', function ($view): void {
            $colors = $view->getData()['colors'] ?? DocumentAppearance::current()->css();
            $view->with('colors', $colors);
            $view->with('c', $colors);
        });
    }

    private function registerApiRateLimiter(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            $user = $request->user();

            return $user
                ? Limit::perMinute(config('api.rate_limits.authenticated_per_minute', 300))
                    ->by('api:user:'.$user->getAuthIdentifier())
                : Limit::perMinute(config('api.rate_limits.guest_per_minute', 60))
                    ->by('api:ip:'.$request->ip());
        });
    }

    private function registerActivityAuditing(): void
    {
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_logout_at' => now()])->saveQuietly();
                UserPresenceDevice::markLoggedOut($event->user, LoginDevice::detect(request(), $event->guard));
                LoginAudit::record($event->user, UserLoginLog::LOGOUT, request(), $event->guard);
            }
        });

        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $user = $event->user;
            LoginAudit::record($user, UserLoginLog::LOGIN, request(), $event->guard);

            if (request()->hasSession()) {
                $started = now()->getTimestamp();
                request()->session()->put('session_started_at', $started);
                request()->session()->put('authenticated_at', $started);
            }

            if (Schema::hasColumn('users', 'last_login_at')) {
                $attributes = ['last_login_at' => now()];

                if (Schema::hasColumn('users', 'last_login_device')) {
                    $attributes['last_login_device'] = LoginDevice::detect(request(), $event->guard);
                }

                if (Schema::hasColumn('users', 'last_seen_at')) {
                    $attributes['last_seen_at'] = now();
                    $attributes['last_seen_device'] = $attributes['last_login_device'] ?? null;
                }

                $user->forceFill($attributes)->saveQuietly();
                app(LoginLockout::class)->forgetAfterSignIn($user);
            }

            app(UserActivityLogger::class)->log(
                user: $user,
                eventType: UserActivity::TYPE_LOGIN,
                action: 'logged in',
                description: "{$user->name} logged in.",
                request: request(),
                metadata: [
                    'email' => $user->email,
                    'identifier' => $user->email,
                ],
                pageName: 'Login',
            );
        });

        foreach ([
            Company::class,
            Contractor::class,
            ContractorContact::class,
            Employee::class,
            EmployeePayRate::class,
            Profession::class,
            Project::class,
            User::class,
            UserLevel::class,
            DocumentSetting::class,
        ] as $model) {
            $model::observe(AuditModelObserver::class);
        }

        User::updated(function (User $user): void {
            $passwordChanged = $user->wasChanged('password');
            $accessChanged = $user->wasChanged('level_id') || $user->wasChanged('role');
            $deactivated = $user->wasChanged('account_status')
                && $user->account_status !== LoginLockout::ACTIVE;

            if (! $passwordChanged && ! $accessChanged && ! $deactivated) {
                return;
            }

            SessionControl::invalidate(
                $user,
                keepCurrent: ! $deactivated && (int) Auth::id() === (int) $user->id,
            );
        });

        Project::observe(ProjectObserver::class);
        Bid::observe(BidObserver::class);
        Quotation::observe(QuotationObserver::class);
        Product::saved(fn () => TakeoffOptionCache::bump('products'));
        Product::deleted(fn () => TakeoffOptionCache::bump('products'));
        DoorConfiguration::saved(fn () => TakeoffOptionCache::bump('door-types'));
        DoorConfiguration::deleted(fn () => TakeoffOptionCache::bump('door-types'));
        TakeoffAssemblyTemplate::saved(fn () => TakeoffOptionCache::bump('templates'));
        TakeoffAssemblyTemplate::deleted(fn () => TakeoffOptionCache::bump('templates'));
        Skill::observe(SkillObserver::class);
        Employee::observe(EmployeeObserver::class);
    }
}
