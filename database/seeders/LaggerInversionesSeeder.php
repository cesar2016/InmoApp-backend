<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class LaggerInversionesSeeder extends Seeder
{
    public function run(): void
    {
        $agency = Agency::firstOrCreate(
            ['slug' => 'lagger-inversiones'],
            [
                'name' => 'Lagger Inversiones',
                'commission_rate' => 10.00,
            ]
        );

        User::updateOrCreate(
            ['email' => 'lagger@inmoapp.com'],
            [
                'agency_id' => $agency->id,
                'role' => User::ROLE_AGENCY_ADMIN,
                'name' => 'lagger-inversiones',
                'password' => Hash::make('lagger123'),
            ]
        );
    }
}
