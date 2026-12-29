<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /** Roles offered by the app. Four are active, the rest are placeholders. */
    public const ROLES = [
        'admin'               => 'Admin',
        'engineer'            => 'Engineer',
        'manager'             => 'Manager',
        'technician'          => 'Technician',
        'financial_executive' => 'Financial Executive',
        'lab_admin'           => 'Lab Admin',
        'lab_analyst'         => 'Lab Analyst',
        'lab_supervisor'      => 'Lab Supervisor',
        'lab_manager'         => 'Lab Manager',
    ];

    /** Roles that currently have a real page. The rest get the build placeholder. */
    public const ACTIVE_ROLES = ['admin', 'engineer', 'manager', 'technician'];

    protected $fillable = [
        'name', 'email', 'password', 'role', 'supervisor_name', 'manager_name',
        'auth_provider', 'sales_sections', 'is_break_glass', 'must_change_password',
        'is_active', 'last_login',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'sales_sections' => 'array',
            'is_break_glass' => 'boolean',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'last_login' => 'datetime',
        ];
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst($this->role);
    }

    public function isActiveRole(): bool
    {
        return in_array($this->role, self::ACTIVE_ROLES, true);
    }

    /** Admin reads every section; every other role reads only its own (FR-06, K-02). */
    public function seesAllSections(): bool
    {
        return $this->role === 'admin';
    }

    /** @return string[] the section numbers this account may read */
    public function visibleSectionIds(): array
    {
        return array_values(array_map('strval', (array) ($this->sales_sections ?? [])));
    }

    /** Where this role lands after signing in. One definition, used by both
     *  HomeController and LoginController so they cannot drift apart. */
    public function homeUrl(): string
    {
        return match ($this->role) {
            'admin'    => route('admin.users.index'),
            'engineer' => route('engineer.new-report'),
            default    => route('placeholder', ['area' => 'dashboard']),
        };
    }
}
