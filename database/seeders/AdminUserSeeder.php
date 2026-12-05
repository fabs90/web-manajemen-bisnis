<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command?->info('Seeding superadmin user...');

        User::query()->updateOrCreate(
            ['email' => 'admin@email.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('admin!'),
                'role' => 'superadmin',
                'is_verified' => true,
                'email_verified_at' => now(),
            ],
        );

        $this->command?->info('Superadmin user seeded successfully.');
    }
}
