<?php

namespace App\Models;

use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Employee;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['username', 'name', 'email', 'password', 'role_id', 'employee_id', 'is_active', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isRole(string ...$roles): bool
    {
        $roleName = $this->role?->name;

        return $roleName !== null && in_array($roleName, $roles, true);
    }

    public function hasPermission(string $permissionCode): bool
    {
        if (! $this->is_active || ! $this->role) {
            return false;
        }

        if ($this->role->name === Role::ADMIN) {
            return true;
        }

        return $this->role->permissions()
            ->where('code', $permissionCode)
            ->exists();
    }

    /**
     * @return list<string>
     */
    public function permissionCodes(): array
    {
        if (! $this->is_active || ! $this->role) {
            return [];
        }

        return $this->role->permissions()
            ->orderBy('code')
            ->pluck('code')
            ->all();
    }
}
