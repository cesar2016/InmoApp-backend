<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DOMAIN_TABLES = [
        'owners',
        'tenants',
        'properties',
        'contracts',
        'guarantors',
        'payments',
        'maintenances',
        'liquidations',
    ];

    public function up(): void
    {
        $now = now();

        // 1. Asegurar agencia SC Inmobiliaria para conservar todos los datos existentes
        $scAgency = DB::table('agencies')->where('slug', 'scinmobiliaria')->first();

        if (! $scAgency) {
            $scAgencyId = DB::table('agencies')->insertGetId([
                'name' => 'SC Inmobiliaria',
                'slug' => 'scinmobiliaria',
                'logo_path' => '/client_logo.png',
                'city' => 'San Cristóbal',
                'commission_rate' => 10.00,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $scAgencyId = $scAgency->id;
        }

        // 2. Backfill idempotente de todos los registros existentes hacia SC Inmobiliaria
        foreach (self::DOMAIN_TABLES as $tableName) {
            DB::table($tableName)
                ->whereNull('agency_id')
                ->update(['agency_id' => $scAgencyId]);
        }

        // 3. Si lagger@inmoapp.com ya fue creado en DB, separarlo a su propia agencia vacía
        $laggerUser = DB::table('users')
            ->where('email', 'lagger@inmoapp.com')
            ->whereNull('agency_id')
            ->first();

        if ($laggerUser) {
            $laggerAgency = DB::table('agencies')->where('slug', 'lagger-inversiones')->first();

            if (! $laggerAgency) {
                $laggerAgencyId = DB::table('agencies')->insertGetId([
                    'name' => 'Lagger Inversiones',
                    'slug' => 'lagger-inversiones',
                    'commission_rate' => 10.00,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $laggerAgencyId = $laggerAgency->id;
            }

            DB::table('users')
                ->where('id', $laggerUser->id)
                ->update([
                    'agency_id' => $laggerAgencyId,
                    'role' => 'agency_admin',
                    'updated_at' => $now,
                ]);
        }

        // 4. Asignar el resto de usuarios existentes (incluyendo admin@inmoapp.com) a SC Inmobiliaria
        DB::table('users')
            ->whereNull('agency_id')
            ->where(function ($q) {
                $q->whereNull('role')->orWhere('role', '!=', 'super_admin');
            })
            ->update([
                'agency_id' => $scAgencyId,
                'role' => 'agency_admin',
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Backfill de datos es intencionalmente no destructivo al hacer rollback parcial
    }
};
