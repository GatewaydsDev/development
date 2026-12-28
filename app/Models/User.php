<?php

namespace App\Models;

use App\Casts\SafeEncrypted;
use App\Models\Concerns\HasUuidRouteKey;
use App\Models\ContactDirectory\ContactCompany;
use App\Notifications\ResetPasswordNotification;
use App\Support\AccessContext;
use App\Support\AccessPermissionCache;
use App\Support\AccountPhone;
use App\Support\ClientPortalAccess;
use App\Support\UserMemberships;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laragear\WebAuthn\Contracts\WebAuthnAuthenticatable;
use Laragear\WebAuthn\WebAuthnAuthentication;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements WebAuthnAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuidRouteKey, Notifiable, SoftDeletes, WebAuthnAuthentication;

    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            if ($user->isForceDeleting()) {
                return;
            }

            $user->emails()->delete();
            $user->phones()->delete();
            $user->employee()->update(['employment_status' => Employee::STATUS_INACTIVE]);
            $user->tokens()->delete();
        });

        static::restoring(function (User $user): void {
            $user->emails()->withTrashed()->restore();
            $user->phones()->withTrashed()->restore();
        });

        static::saved(function (User $user): void {
            if ($user->wasRecentlyCreated || $user->wasChanged('level_id')) {
                UserMemberships::ensureDefault($user);
            }
        });
    }

    public const PRIVATE_ACCOUNT_EMAIL = 'ricardo@gateway-ds.com';

    public const PRIVATE_ACCOUNT_NAME = 'ricardo scarpim';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'job_title',
        'profile_title',
        'company_name',
        'contact_company_id',
        'email',
        'avatar',
        'signature_path',
        'dashboard_theme',
        'dashboard_gradient',
        'dashboard_surface',
        'date_of_birth',
        'timezone',
        'last_login_at',
        'last_login_device',
        'last_seen_at',
        'last_seen_device',
        'last_logout_at',
        'role',
        'language_id',
        'level_id',
        'employee_id',
        'password',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'avatar_url',
        'signature_url',
        'initials',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'is_master',
        'microsoft_mailbox',
        'microsoft_tenant_id',
        'microsoft_client_id',
        'microsoft_client_secret',
        'two_factor_phone',
        'microsoft_client_secret_id',
        'mail_signature',
        'mail_header_path',
        'mail_header_width',
        'mail_footer_colors',
        'mail_stationery',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'two_factor_enabled' => 'boolean',
            'two_factor_phone' => SafeEncrypted::class,
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_logout_at' => 'datetime',
            'login_locked_at' => 'datetime',
            'sessions_invalid_before' => 'datetime',
            'password' => 'hashed',
            'is_master' => 'boolean',
            'microsoft_client_secret' => SafeEncrypted::class,
            'mail_footer_colors' => 'array',
            'mail_stationery' => 'array',
            'permission_overrides' => 'array',
            'mobile_permission_overrides' => 'array',
        ];
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if (! $this->avatar) {
            return null;
        }

        if (Str::startsWith($this->avatar, ['http://', 'https://'])) {
            return $this->avatar;
        }

        return asset('storage/'.ltrim($this->avatar, '/'));
    }

    public function getSignatureUrlAttribute(): ?string
    {
        if (! $this->signature_path) {
            return null;
        }

        if (Str::startsWith($this->signature_path, ['http://', 'https://'])) {
            return $this->signature_path;
        }

        return asset('storage/'.ltrim($this->signature_path, '/'));
    }

    public function signatureAbsolutePath(): ?string
    {
        if (! $this->signature_path) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($this->signature_path)) {
            return null;
        }

        return $disk->path($this->signature_path);
    }

    public function getInitialsAttribute(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $words = array_values(array_filter($words));

        if ($words === []) {
            return '?';
        }

        $first = Str::substr($words[0], 0, 1);
        $second = count($words) > 1 ? Str::substr($words[count($words) - 1], 0, 1) : '';

        return Str::upper($first.$second);
    }

    public function preferredLanguage(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'language_id');
    }

    public function presenceDevices(): HasMany
    {
        return $this->hasMany(UserPresenceDevice::class);
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(UserLevel::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(UserCompanyMembership::class);
    }

    public function activeLevel(): ?UserLevel
    {
        return AccessContext::level($this);
    }

    public function actingAsSuperAdmin(): bool
    {
        return AccessContext::actingAsSuperAdmin($this);
    }

    public function bypassesPermissionChecks(): bool
    {
        return $this->isSuperAdmin();
    }

    public function designatedEmployees(): HasMany
    {
        return $this->hasMany(Employee::class, 'foreman_user_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function contactCompany(): BelongsTo
    {
        return $this->belongsTo(ContactCompany::class);
    }

    public function emails(): HasMany
    {
        return $this->hasMany(UserEmail::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function savedMailRecipients(): HasMany
    {
        return $this->hasMany(MailSavedRecipient::class)->orderBy('name')->orderBy('email');
    }

    public function mailMessageStates(): HasMany
    {
        return $this->hasMany(MailMessageState::class);
    }

    public function mailHeaderUrl(): ?string
    {
        if (! is_string($this->mail_header_path) || $this->mail_header_path === '') {
            return null;
        }

        if (! Storage::disk('public')->exists($this->mail_header_path)) {
            return null;
        }

        return asset('storage/'.ltrim($this->mail_header_path, '/'));
    }

    public function mailHeaderWidth(): int
    {
        $width = (int) ($this->mail_header_width ?? 100);

        return $width >= 20 && $width <= 100 ? $width : 100;
    }

    /**
     * @return list<string>
     */
    public function mailFooterColors(): array
    {
        $colors = $this->mail_footer_colors;

        if (! is_array($colors)) {
            return [];
        }

        $valid = [];

        foreach ($colors as $color) {
            if (is_string($color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1) {
                $valid[] = strtolower($color);
            }
        }

        return $valid;
    }

    public function phones(): HasMany
    {
        return $this->hasMany(UserPhone::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function hasSavedPhone(): bool
    {
        $this->loadMissing('phones');

        return $this->phones->contains(
            fn (UserPhone $phone): bool => AccountPhone::digits((string) $phone->phone) !== '',
        );
    }

    public function matchesSavedPhone(string $phone): bool
    {
        $this->loadMissing('phones');

        foreach ($this->phones as $saved) {
            if (AccountPhone::same($phone, (string) $saved->phone)) {
                return true;
            }
        }

        return false;
    }

    public function clientCompanies(): BelongsToMany
    {
        return $this->belongsToMany(ClientCompany::class, 'client_company_users')
            ->withPivot(['is_master', 'all_projects', 'invited_by', 'can_view_progress', 'can_view_photos', 'can_view_videos'])
            ->withTimestamps();
    }

    public function clientProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_client_users')
            ->withPivot(['is_owner', 'invited_by'])
            ->withTimestamps();
    }

    public function workSchedules(): HasMany
    {
        return $this->hasMany(EmployeeWorkSchedule::class, 'foreman_user_id');
    }

    public function hasUserLevel(string|array $levels): bool
    {
        $levels = (array) $levels;

        if (! $this->level_id) {
            return false;
        }

        $level = $this->activeLevel() ?? $this->level;
        $this->loadMissing('level');

        return in_array($level?->name, $levels, true);
    }

    public function isMaster(): bool
    {
        return (bool) $this->is_master;
    }

    public function canCorrectRecords(): bool
    {
        if ($this->isMaster()) {
            return true;
        }

        if ($this->isSuperAdmin()) {
            return false;
        }

        return $this->hasPermission('correct-records');
    }

    public function isPrivateAccountOwner(): bool
    {
        $email = strtolower(trim((string) $this->email));
        if ($email === self::PRIVATE_ACCOUNT_EMAIL) {
            return true;
        }

        return false;
    }

    public function canManageDatabase(): bool
    {
        if ($this->isPrivateAccountOwner()) {
            return true;
        }

        $this->loadMissing('level');

        return $this->isMaster()
            && $this->actingAsSuperAdmin()
            && in_array($this->level?->name, UserLevel::SUPER_ADMIN_ALIASES, true);
    }

    public function managesMicrosoft365(): bool
    {
        return $this->bypassesPermissionChecks();
    }

    public function canViewUserAccount(self $subject): bool
    {
        if (! $subject->isPrivateAccountOwner()) {
            return true;
        }

        return $this->is($subject);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeSuperAdministrators(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('is_master', true)
                ->orWhereRaw('LOWER(role) in (?, ?)', ['super_admin', 'super_administrator'])
                ->orWhereHas('level', fn (Builder $level) => $level->whereIn('name', UserLevel::SUPER_ADMIN_ALIASES));
        });
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeProjectManagers(Builder $query): Builder
    {
        return $query->whereHas(
            'level',
            fn (Builder $level) => $level->where('name', UserLevel::PROJECT_MANAGER),
        );
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function projectManagerOptions(): array
    {
        return self::query()
            ->projectManagers()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (self $user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function superAdministratorOptions(): array
    {
        return self::query()
            ->superAdministrators()
            ->visibleTo(auth()->user())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (self $user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeVisibleTo(Builder $query, ?self $viewer): Builder
    {
        if ($viewer?->isPrivateAccountOwner()) {
            return $query;
        }

        return $query->whereRaw("LOWER(COALESCE(email, '')) != ?", [self::PRIVATE_ACCOUNT_EMAIL]);
    }

    public function isSuperAdmin(): bool
    {
        if ($this->isMaster()) {
            return true;
        }

        if (strtolower((string) $this->role) === 'super_admin') {
            return true;
        }

        $this->loadMissing('level');

        return in_array($this->level?->name, UserLevel::SUPER_ADMIN_ALIASES, true);
    }

    public function isAdministrator(): bool
    {
        if ($this->isSuperAdmin()) {
            return false;
        }

        $this->loadMissing('level');
        $active = $this->activeLevel() ?? $this->level;
        $administratorNames = [UserLevel::ADMINISTRATOR, UserLevel::ADMIN];

        return in_array($this->level?->name, $administratorNames, true)
            || in_array($active?->name, $administratorNames, true);
    }

    public function canManageClientUsers(): bool
    {
        return $this->isSuperAdmin() || $this->isAdministrator();
    }

    public function isSuperSalesManager(): bool
    {
        $level = $this->activeLevel() ?? $this->level;

        return in_array($level?->name, [UserLevel::SUPER_SALES_MANAGER, UserLevel::SALES_MANAGER], true);
    }

    public function usesClientManagerMenu(): bool
    {
        if ($this->bypassesPermissionChecks()) {
            return false;
        }

        $level = $this->activeLevel() ?? $this->level;
        $level?->loadMissing('parent:id,name');
        $names = [
            UserLevel::CLIENT_MANAGER,
            UserLevel::CLIENT_ADMINISTRATOR,
            UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_APPROVER,
        ];

        return in_array($level?->name, $names, true)
            || in_array($level?->parent?->name, $names, true);
    }

    public function hasFullAccess(): bool
    {
        return $this->bypassesPermissionChecks() || $this->isSuperSalesManager();
    }

    public function canManageOwnAccount(): bool
    {
        return ! $this->isSuperAdmin();
    }

    public function hasPermission(string $permission): bool
    {
        return AccessPermissionCache::remember($this, $permission, fn (): bool => $this->evaluatePermission($permission));
    }

    public function evaluatePermission(string $permission): bool
    {
        if ($this->bypassesPermissionChecks()) {
            return true;
        }

        if ($permission === 'view-government-opportunities') {
            return false;
        }

        if ($this->isSuperSalesManager() && in_array($permission, UserLevel::SALES_MANAGER_DENIED, true)) {
            return false;
        }

        if ($permission === 'manage-access') {
            return false;
        }

        $active = $this->activeLevel() ?? $this->level;

        if ($active?->isClientLevel() && in_array($permission, UserLevel::CLIENT_DENIED, true)) {
            return false;
        }

        if ($permission === 'view-mailbox' && ClientPortalAccess::companyMaster($this)) {
            return false;
        }

        if (is_array($this->permission_overrides) && array_key_exists($permission, $this->permission_overrides)) {
            return (bool) $this->permission_overrides[$permission];
        }

        if ($permission === 'view-dashboard' && ClientPortalAccess::companyMaster($this)) {
            return true;
        }

        $level = $this->activeLevel() ?? $this->level;

        return $level?->hasPermission($permission) ?? false;
    }

    /**
     * An individual override replaces the level allow-list. Without one, both have to allow it.
     */
    public function permissionGranted(string $permission, bool $allowedByLevel = true): bool
    {
        if (is_array($this->permission_overrides) && array_key_exists($permission, $this->permission_overrides)) {
            return $this->hasPermission($permission);
        }

        return $allowedByLevel && $this->hasPermission($permission);
    }

    public function permissionsRevision(): string
    {
        $this->loadMissing('level');

        $active = $this->activeLevel();

        return sha1((string) json_encode([
            $this->level_id,
            $active?->id,
            $this->permission_overrides,
            $this->mobile_permission_overrides,
            $this->level?->updated_at?->getTimestamp(),
            $this->level?->permissions,
            $this->level?->mobile_permissions,
            AccessContext::companyId($this),
            $active?->permissions,
        ]));
    }

    public function hasMobilePermission(string $permission): bool
    {
        if ($this->bypassesPermissionChecks()) {
            return true;
        }

        if ($permission === 'view-mailbox' && ClientPortalAccess::companyMaster($this)) {
            return false;
        }

        if ($permission === 'view-dashboard' && ClientPortalAccess::companyMaster($this)) {
            if (is_array($this->mobile_permission_overrides) && array_key_exists($permission, $this->mobile_permission_overrides)) {
                return (bool) $this->mobile_permission_overrides[$permission];
            }

            return true;
        }

        if (! $this->hasPermission($permission)) {
            return false;
        }

        if (is_array($this->mobile_permission_overrides) && array_key_exists($permission, $this->mobile_permission_overrides)) {
            return (bool) $this->mobile_permission_overrides[$permission];
        }

        $level = $this->activeLevel() ?? $this->level;

        return $level?->hasMobilePermission($permission) ?? false;
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
