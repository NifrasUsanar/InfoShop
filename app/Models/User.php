<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;
use Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, AuthenticationLoggable, HasRoles;
    use SoftDeletes;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user')
            ->logOnly([
                'name', 'email', 'user_name', 'user_role', 'is_active', 'store_id',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "User has been {$eventName}");
    }
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'user_name',
        'user_role',
        'is_active',
        'store_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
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
            'password' => 'hashed',
        ];
    }

    const ROLE_SUPER_ADMIN = 'super-admin';
    const ROLE_ADMIN = 'admin';
    const ROLE_USER = 'user';

    /**
     * Is this member of the staff a super administrator?
     *
     * The display column and the Spatie role are kept in step, but legacy
     * rows may only carry one of them; both count.
     */
    public function isSuperAdmin(): bool
    {
        if ($this->user_role === self::ROLE_SUPER_ADMIN) {
            return true;
        }

        return method_exists($this, 'hasRole')
            && $this->hasRole(self::ROLE_SUPER_ADMIN);
    }

    /**
     * Is this member of the staff an administrator (admin or super-admin)?
     */
    public function isAdmin(): bool
    {
        if (in_array($this->user_role, [self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true)) {
            return true;
        }

        return method_exists($this, 'hasAnyRole')
            && $this->hasAnyRole([self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN]);
    }

    /**
     * Does any role of this user require an open shift before selling?
     */
    public function requiresOpenShift(): bool
    {
        if ($this->roles()->where('requires_open_shift', true)->exists()) {
            return true;
        }

        if (! empty($this->user_role)) {
            return (bool) \Spatie\Permission\Models\Role::where('name', $this->user_role)
                ->where('requires_open_shift', true)
                ->exists();
        }

        return false;
    }

    /**
     * The id of the local admin of a counter.
     *
     * A counter that has not reached its master yet has nobody to sign in as,
     * so it keeps a row of its own. The id is a number the master will never
     * hand out - the master's own users are numbered from one - so the row
     * stands apart from the staff the master sends down.
     *
     * The id is unsigned because the column is: a negative number cannot be
     * stored there, and the column carries the foreign keys of every table
     * that names a member of the staff.
     */
    public const LOCAL_ADMIN_ID = 4294967295;
}
