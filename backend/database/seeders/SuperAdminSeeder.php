<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $username = (string) env('SUPER_ADMIN_USERNAME', 'superadmin');
        $email = strtolower((string) env('SUPER_ADMIN_EMAIL', 'superadmin@watchparty.local'));
        $password = (string) env('SUPER_ADMIN_PASSWORD', 'Admin@12345');

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'username' => $username,
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'role' => 'super_admin',
                'is_verified' => true,
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => $password,
            ]
        );

        UserProfile::updateOrCreate(
            ['user_id' => $user->id],
            ['display_name' => 'Super Admin']
        );
    }
}
