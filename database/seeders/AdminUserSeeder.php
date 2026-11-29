<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $name = config('admin.name');
        $email = config('admin.email');
        $password = config('admin.password');

        if (!$name || !$email || !$password) {
            $this->command->warn(
                'Admin credentials are not configured. Skipping admin creation.'
            );

            return;
        }

        if (User::where('email', $email)->exists()) {
            $this->command->info(
                'An account with this email already exists. No changes made.'
            );

            return;
        }

        $admin = new User();

        $admin->name = $name;
        $admin->email = $email;
        $admin->password = $password;
        $admin->is_admin = true;

        $admin->save();

        $this->command->info('Initial admin account created successfully.');
    }
}
