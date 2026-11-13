<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Validator::make([
            'username' => config('dev.admin.username'),
            'email' => config('dev.admin.email'),
            'password' => config('dev.admin.password'),
        ], [
            'username' => ['required', 'string', 'alpha_dash:ascii', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Set DEV_ADMIN_PASSWORD before seeding the administrator.',
        ])->validate();

        User::query()->firstOrCreate(
            ['username' => $admin['username']],
            [
                'name' => 'Administrator',
                'email' => $admin['email'],
                'password' => $admin['password'],
            ],
        );
    }
}
