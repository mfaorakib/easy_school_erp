<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Access\Enums\Role;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'photo',
        'password',
        'is_active',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /** Super admin bypasses every permission check (the reference system role_id 1). */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
    }

    /**
     * Where this person lands after signing in (and from the installed app's start URL):
     * guardians and students their own portal; admins and super admins the school dashboard;
     * every other staff member (teacher, accountant, librarian, receptionist, driver, any
     * non-admin with a staff record) the staff portal; anyone else the dashboard.
     */
    public function homePath(): string
    {
        if ($this->hasAnyRole([Role::Parents->value, Role::Student->value])) {
            return '/portal';
        }

        if ($this->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value])) {
            return '/dashboard';
        }

        return \Modules\HumanResource\Models\Staff::where('user_id', $this->getKey())->exists() ? '/staff-portal' : '/dashboard';
    }

    /** Absolute URL for the avatar, or null if none uploaded — the caller falls back to an initial-letter avatar in that case. */
    public function photoUrl(): ?string
    {
        return $this->photo ? asset('storage/'.$this->photo) : null;
    }
}
