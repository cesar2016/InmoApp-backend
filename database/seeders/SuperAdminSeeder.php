<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. SuperAdmin de plataforma (sin agencia asignada, gestiona todas las inmobiliarias)
        $superAdminEmail = config('multitenancy.superadmin.email', 'superadmin@inmoapp.com');
        $superAdminPassword = config('multitenancy.superadmin.password', 'superadmin123');

        User::updateOrCreate(
            ['email' => $superAdminEmail],
            [
                'agency_id' => null,
                'role' => User::ROLE_SUPER_ADMIN,
                'name' => 'SuperAdmin Plataforma',
                'password' => Hash::make($superAdminPassword),
            ]
        );

        // 2. Mantener SC Inmobiliaria y su usuario histórico admin@inmoapp.com sin fricción
        $scAgency = Agency::firstOrCreate(
            ['slug' => 'scinmobiliaria'],
            [
                'name' => 'SC Inmobiliaria',
                'logo_path' => '/client_logo.png',
                'city' => 'San Cristóbal',
                'commission_rate' => 10.00,
            ]
        );

        $existingScUser = User::where('email', 'admin@inmoapp.com')->first();
        if (! $existingScUser) {
            User::create([
                'agency_id' => $scAgency->id,
                'role' => User::ROLE_AGENCY_ADMIN,
                'name' => 'SC Inmobiliaria Admin',
                'email' => 'admin@inmoapp.com',
                'password' => Hash::make('admin123'),
            ]);
        } elseif ($existingScUser->agency_id === null) {
            $existingScUser->update([
                'agency_id' => $scAgency->id,
                'role' => User::ROLE_AGENCY_ADMIN,
            ]);
        }
    }
}
