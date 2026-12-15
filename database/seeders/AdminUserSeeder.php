<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $configuredPassword = trim((string) env('ADMIN_DEFAULT_PASSWORD', ''));

        if ($configuredPassword === '') {
            if (app()->isProduction()) {
                $configuredPassword = Str::password(16, true, true, true, false);
                $this->command?->warn("Generated one-time production admin password for admin@dole-bukidnon.gov.ph: {$configuredPassword}");
            } else {
                $configuredPassword = 'admin123';
            }
        }

        $admin = User::firstOrCreate(
            ['email' => 'admin@dole-bukidnon.gov.ph'],
            [
                'name' => 'System Administrator',
                'password' => bcrypt($configuredPassword),
                'employee_id' => 'ADMIN-001',
                'is_active' => true,
                'approval_status' => User::APPROVAL_APPROVED,
                'must_reset_password' => app()->isProduction(),
            ]
        );

        $admin->assignRole('Admin');
    }
}
