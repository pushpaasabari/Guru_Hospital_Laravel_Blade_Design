<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ADMINISTRATOR = 'administrator';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'doctor_reg_no',
        'department',
        'is_active',
        'password_change_enabled',
        'password_changed_at',
        'session_version',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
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
            'is_active' => 'boolean',
            'password_change_enabled' => 'boolean',
            'password_changed_at' => 'datetime',
            'session_version' => 'integer',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMINISTRATOR], true);
    }

    public function canAccessBackupAndRestore(): bool
    {
        return $this->isSuperAdmin();
    }

    public function canManageEmailSecurity(): bool
    {
        return $this->isSuperAdmin();
    }

    public function isDoctor(): bool
    {
        return $this->role === 'doctor';
    }

    public function isNursing(): bool
    {
        return $this->role === 'nursing_staff';
    }

    public function isOtStaff(): bool
    {
        return $this->role === 'ot_staff';
    }

    public function isMrdStaff(): bool
    {
        return $this->role === 'mrd_staff';
    }

    public function isAuditor(): bool
    {
        return $this->role === 'auditor';
    }

    public function hasRole(string|array $roles): bool
    {
        if (is_array($roles)) {
            return in_array($this->role, $roles, true);
        }
        return $this->role === $roles;
    }

    public function canApproveDocuments(): bool
    {
        return $this->isAdmin() || $this->isDoctor();
    }

    public function canGeneratePdfs(): bool
    {
        return $this->isAdmin() || $this->isDoctor() || $this->isMrdStaff() || $this->isNursing();
    }

    public function canEditAdmissions(): bool
    {
        return !$this->isAuditor();
    }

    public function canViewAuditLogs(): bool
    {
        return $this->isAdmin() || $this->isAuditor();
    }

    public function canViewRecruitment(): bool
    {
        return $this->isAdmin() || $this->isDoctor() || $this->isAuditor();
    }

    public function canManageRecruitment(): bool
    {
        return $this->isAdmin();
    }

    public function canAssessMedicalFitness(): bool
    {
        return $this->isAdmin() || $this->isDoctor();
    }

    /**
     * Determine whether Administration has activated password-change permission
     * both globally and for this user account.
     */
    public function canChangeOwnPassword(?EmailSecuritySetting $setting = null): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $resolvedSetting = $setting ?? EmailSecuritySetting::current();

        return (bool) $resolvedSetting->allow_password_change && (bool) $this->password_change_enabled;
    }

    /**
     * Invalidate all existing sessions and remember tokens by rotating session_version.
     */
    public function rotateSessionVersion(): int
    {
        $nextVersion = max(1, (int) ($this->session_version ?? 1)) + 1;
        $this->session_version = $nextVersion;
        $this->setRememberToken(Str::random(60));
        $this->save();

        return $nextVersion;
    }
}
