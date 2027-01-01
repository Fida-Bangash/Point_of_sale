<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\Syncable;
use App\Services\PermissionService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;

#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token', 'recovery_code', 'pin_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, Syncable;

    /** Cookie (encrypted) that remembers whose PC this is, for the lock screen. */
    public const PIN_COOKIE = 'pin_user';

    public const SYNC_COLUMNS = ['name', 'email', 'phone', 'role', 'is_active', 'password', 'recovery_code'];

    public const ROLES = ['super_admin', 'admin', 'manager', 'cashier', 'stock'];

    public const ROLE_LABELS = [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
        'manager' => 'Manager',
        'cashier' => 'Cashier',
        'stock' => 'Stock',
    ];

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    /** The Super Admin counts as every role, so older role checks keep working for them. */
    public function hasRole(string ...$role): bool
    {
        return $this->isSuperAdmin() || in_array($this->role, $role, true);
    }

    public function scopeCanUsePin($query)
    {
        return $query->where('is_active', true)->where('role', '!=', 'super_admin')->whereNotNull('pin_hash');
    }

    /** Can this user's screen be locked? Admins may be unlocked by any PIN user, others only by themselves. */
    public function canLockScreen(): bool
    {
        return static::canUsePin()->when(! $this->hasRole('admin'), fn ($query) => $query->whereKey($this->id))->exists();
    }

    /** Does this user's role hold the permission? (Super Admin: always yes.) */
    public function hasPermission(string $permission): bool
    {
        return app(PermissionService::class)->allows($this->role, $permission);
    }

    /** Sidebar helper: may this user open at least one of these URL paths? Unmapped paths are ignored. */
    public function canAnyPath(array $paths): bool
    {
        $service = app(PermissionService::class);

        foreach ($paths as $path) {
            $permission = $service->permissionForPath($path);
            if ($permission !== null && $this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /** Roles this user is allowed to hand out when creating or editing users. */
    /** The shop Admin can only create Manager / Cashier / Stock. There is exactly one Admin per shop. */
    public function assignableRoles(): array
    {
        return $this->isSuperAdmin() ? self::ROLES : ['manager', 'cashier', 'stock'];
    }

    public function roleLabel(): string
    {
        return __(self::ROLE_LABELS[$this->role] ?? ucfirst((string) $this->role));
    }

    /** "Ali Khan" => "AK", "Ali" => "A": shown where there is no photo. */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $last = count($words) > 1 ? mb_substr(end($words), 0, 1) : '';

        return mb_strtoupper(mb_substr($words[0], 0, 1).$last);
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function makeRecoveryCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // Excludes 0/O and 1/I to avoid reading errors.
        $code = '';
        for ($i = 0; $i < 12; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return implode('-', str_split($code, 4));
    }

    // Generates a new recovery code, hashes and saves it, then returns the original code.
    public function issueRecoveryCode(): string
    {
        $code = self::makeRecoveryCode();
        $this->forceFill(['recovery_code' => Hash::make(self::normalizeCode($code))])->save();

        return $code;
    }

    public function checkRecoveryCode(string $code): bool
    {
        return $this->recovery_code
            && Hash::check(self::normalizeCode($code), $this->recovery_code);
    }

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
            'is_active' => 'boolean',
        ];
    }
}
