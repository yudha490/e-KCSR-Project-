<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the four active roles. Emails and names follow the live accounts so
     * the break-glass login matches what the team already knows.
     */
    public function run(): void
    {
        $accounts = [
            ['Access Admin',      'access.admin@ekcsr.com',      'admin',      ['1','2','3','4','5','6','7','8','9'], 'Kc!7ybj4cHxJuZXQ*dDck!S#Mp^BZzNz3v2k-2aA9'],
            ['Access Engineer',   'access.engineer@ekcsr.com',   'engineer',   ['1','2','3','4','5','6','7','8','9'], 'Kc!7!H!gSipCvdrxCzWASB6td-DoCcKN=D^MStaA9'],
            ['Access Manager',    'access.manager@ekcsr.com',    'manager',    ['3'], 'BreakGlass#Manager2026'],
            ['Access Technician', 'access.technician@ekcsr.com', 'technician', ['3'], 'BreakGlass#Technician2026'],
        ];

        foreach ($accounts as [$name, $email, $role, $sections, $password]) {
            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make($password),
                    'role' => $role,
                    'auth_provider' => 'break_glass',
                    'is_break_glass' => true,
                    'sales_sections' => $sections,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );
        }

        $this->call(MasterDataSeeder::class);
    }
}
