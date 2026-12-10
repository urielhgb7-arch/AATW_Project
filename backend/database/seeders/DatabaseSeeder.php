<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $accounts = [
            [
                'email' => 'admin@example.com',
                'name' => 'Admin Démo',
                'phone' => '+22900000001',
                'role' => Role::Admin,
            ],
            [
                'email' => 'accountant@example.com',
                'name' => 'Comptable Démo',
                'phone' => '+22900000002',
                'role' => Role::Accountant,
            ],
            [
                'email' => 'secretary@example.com',
                'name' => 'Secrétaire Démo',
                'phone' => '+22900000003',
                'role' => Role::Secretary,
            ],
            [
                'email' => 'guardian@example.com',
                'name' => 'Parent Démo',
                'phone' => '+22900000004',
                'role' => Role::Guardian,
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'phone' => $account['phone'],
                    'password' => 'password',
                    'role' => $account['role']->value,
                    'email_verified_at' => now(),
                ],
            );

            $user->assignRole($account['role']->value);
        }

        $this->call(DemoSeeder::class);
    }
}
