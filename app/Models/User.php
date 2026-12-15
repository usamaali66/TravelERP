<?php

namespace App\Models;

use App\Enums\DataScope;
use App\Enums\PermissionSwitch;
use App\Services\Access\PermissionService;
use App\Services\Access\ScopeResolver;
use App\Traits\Auditable;
use App\Traits\VisibleToUser;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'legal_name', 'email', 'password', 'role_id', 'department_id', 'designation_id', 'reports_to_id', 'vehicle',
    'joining_date', 'id_number', 'phone', 'address_current', 'address_permanent', 'degrees',
    'emergency_contact_name', 'emergency_contact_phone', 'discord_user', 'photo_path', 'basic_salary',
    'security_amount', 'holiday_days', 'shift_start', 'shift_end', 'last_seen_at', 'is_active',
    'must_change_password', 'reduce_motion',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable, SoftDeletes, VisibleToUser;

    public const SCOPE_FEATURE = 'user';

    public const OWNER_COLUMN = 'id';

    /** Seen within this many seconds = online. */
    public const ONLINE_SECONDS = 120;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'joining_date' => 'date',
            'last_seen_at' => 'datetime',
            'basic_salary' => 'decimal:2',
            'security_amount' => 'decimal:2',
            'holiday_days' => 'integer',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'reduce_motion' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Who reports to whom may have changed: drop the cached team lists.
        static::saved(fn () => app(ScopeResolver::class)->forgetTeams());
        static::deleted(fn () => app(ScopeResolver::class)->forgetTeams());
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Designation, $this> */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reports_to_id');
    }

    /** @return HasMany<User, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(self::class, 'reports_to_id');
    }

    /** @return HasOne<SecurityDeposit, $this> */
    public function securityDeposit(): HasOne
    {
        return $this->hasOne(SecurityDeposit::class);
    }

    /** @return HasMany<LeaveBalance, $this> */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /** @return HasMany<HolidayAllowance, $this> */
    public function holidayAllowances(): HasMany
    {
        return $this->hasMany(HolidayAllowance::class);
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @return HasMany<LoginHistory, $this> */
    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'created_by');
    }

    /** For now only the Creator sets or changes passwords, their own and other people's. */
    public function canSetPasswords(): bool
    {
        return $this->isCreator();
    }

    public function isCreator(): bool
    {
        return $this->role?->slug === Role::CREATOR;
    }

    /**
     * Does this user's role have the switch for the feature?
     */
    public function canDo(string $feature, PermissionSwitch|string $switch = PermissionSwitch::View): bool
    {
        return app(PermissionService::class)->allows($this, $feature, $switch);
    }

    public function scopeFor(string $feature): DataScope
    {
        return app(PermissionService::class)->scope($this, $feature);
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subSeconds(self::ONLINE_SECONDS));
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $letters = mb_substr($parts[0] ?? '', 0, 1).(count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '');

        return mb_strtoupper($letters ?: '?');
    }

    /**
     * How Discord messages name this person: a real ping when discord_user is a numeric Discord ID,
     * otherwise "@username", otherwise the portal name.
     */
    public function discordMention(): string
    {
        $handle = trim((string) $this->discord_user);

        return match (true) {
            $handle === '' => (string) $this->name,
            ctype_digit($handle) => '<@'.$handle.'>',
            default => '@'.ltrim($handle, '@'),
        };
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
