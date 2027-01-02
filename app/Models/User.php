<?php

namespace App\Models;

use App\Models\Concerns\HasHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, HasHistory, Notifiable;

    protected $fillable = [
        'employee_code', 'name', 'email', 'password', 'department_id',
        'designation', 'phone', 'avatar', 'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'is_active'         => 'boolean',
    ];

    /** Cached permission list so we only query once per request. */
    protected ?array $permissionCache = null;

    // ---------------------------------------------------------------- Relations

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'pm_role_user', 'user_id', 'role_id');
    }

    /** Companies this user may see. No company = all companies. */
    public function entities(): BelongsToMany
    {
        return $this->belongsToMany(Entity::class, 'pm_entity_user', 'user_id', 'entity_id');
    }

    public function mayUseEntity(?int $entityId): bool
    {
        return $entityId === null || $this->isSuperAdmin() || $this->entities->isEmpty() || $this->entities->contains('id', $entityId);
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'pm_team_user', 'user_id', 'team_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class)->latest();
    }

    // ---------------------------------------------------------------- RBAC helpers

    public function hasRole(string|array $slug): bool
    {
        $slugs = (array) $slug;
        return $this->roles->contains(fn ($role) => in_array($role->slug, $slugs));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super-admin');
    }

    /** All permission names this user has through any of their roles. */
    public function permissionNames(): array
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = $this->roles()
                ->with('permissions:id,name')
                ->get()
                ->flatMap(fn ($role) => $role->permissions->pluck('name'))
                ->unique()
                ->values()
                ->all();
        }
        return $this->permissionCache;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        $names = $this->permissionNames();
        // Who runs the purchases can of course also ask for one
        return in_array($permission, $names) || ($permission === 'pm.purchase.ask' && in_array('pm.purchase.manage', $names));
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }
        return false;
    }

    /** Highest amount this user may approve. NULL = no limit, 0 = cannot approve. */
    public function approvalLimit(string $permission = 'pm.requests.approve'): ?float
    {
        if ($this->isSuperAdmin()) {
            return null;
        }
        $roles = $this->roles()->whereHas('permissions', fn ($q) => $q->where('name', $permission))->get();
        if ($roles->contains(fn ($r) => $r->approval_limit === null)) {
            return null;
        }
        return (float) $roles->max('approval_limit');
    }

    public function canApproveAmount($amount): bool
    {
        $limit = $this->approvalLimit();
        return $this->hasPermission('pm.requests.approve') && ($limit === null || (float) $amount <= $limit);
    }

    /** Can this user see requests of every department? */
    public function seesAllRequests(): bool
    {
        return $this->hasAnyPermission(MaintenanceRequest::SEE_ALL);
    }

    /**
     * Department heads are limited to their own department.
     * Returns null when there is no such limit, 0 when the user has no department set.
     */
    public function departmentLimit(): ?int
    {
        return !$this->seesAllRequests() && $this->hasPermission('pm.requests.view_department') ? (int) $this->department_id : null;
    }

    public function getInitialsAttribute(): string
    {
        $parts = explode(' ', trim($this->name));
        $initials = strtoupper(substr($parts[0], 0, 1));
        if (count($parts) > 1) {
            $initials .= strtoupper(substr(end($parts), 0, 1));
        }
        return $initials;
    }
}
