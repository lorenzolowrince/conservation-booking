<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_STAFF = 'staff';
    public const ROLE_VIEWER = 'viewer';
    public const ROLE_USER = 'user';

    /**
     * Built-in roles that can sign in to the admin panel. Roles added later
     * by a Super Admin are in the roles table (admin_panel = true); what
     * anyone may do is decided by App\Services\AccessControl.
     */
    public const ADMIN_PANEL_ROLES = [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN, self::ROLE_STAFF, self::ROLE_VIEWER];

    /** Built-in roles, most privileged first. */
    public const ROLES = [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN, self::ROLE_STAFF, self::ROLE_VIEWER, self::ROLE_USER];

    protected $fillable = [
        'name', 'email', 'password', 'role', 'phone', 'nationality', 'ic_passport',
        'is_active', 'all_areas', 'deactivated_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'all_areas' => 'boolean',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function roleModel(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'key');
    }

    /** Areas assigned to this user (ignored for Super Admins and "All areas" users). */
    public function areas(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(ConservationArea::class)->withPivot('assigned_by')->withTimestamps();
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(PermissionOverride::class);
    }

    /** May sign in to the admin panel: an active account with an admin-panel role. */
    public function canAccessAdminPanel(): bool
    {
        return $this->is_active !== false && app(\App\Services\AccessControl::class)->isPanelRole($this->role);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /** Admin or above (i.e. Admin and Super Admin). */
    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN]);
    }

    /** Any admin-panel role (Super Admin, Admin, Staff, Viewer or a custom panel role). */
    public function isStaff(): bool
    {
        return app(\App\Services\AccessControl::class)->isPanelRole($this->role);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => 'Super Admin',
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_STAFF => 'Staff',
            self::ROLE_VIEWER => 'Management / Viewer',
            self::ROLE_USER => 'Customer',
            default => \App\Models\Role::where('key', $this->role)->value('name') ?? ucfirst((string) $this->role),
        };
    }
}
