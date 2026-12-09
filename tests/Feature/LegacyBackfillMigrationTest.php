<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LegacyBackfillMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_legacy_data_across_all_eight_tables_is_preserved_under_scinmobiliaria(): void
    {
        // Retroceder todas las migraciones posteriores a 000002 para simular DB previa al backfill
        $pivotId = DB::table('migrations')
            ->where('migration', '2026_12_09_000002_add_agency_id_and_role_to_users_and_domain_tables')
            ->value('id');
        $stepsToRollback = DB::table('migrations')->where('id', '>', $pivotId)->count();

        Artisan::call('migrate:rollback', ['--step' => $stepsToRollback]);
        DB::table('agencies')->delete();

        $scUserId = DB::table('users')->insertGetId([
            'name' => 'SuperAdmin',
            'email' => 'admin@inmoapp.com',
            'password' => Hash::make('admin123'),
            'agency_id' => null,
            'role' => 'agency_admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $laggerUserId = DB::table('users')->insertGetId([
            'name' => 'lagger-inversiones',
            'email' => 'lagger@inmoapp.com',
            'password' => Hash::make('lagger123'),
            'agency_id' => null,
            'role' => 'agency_admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ownerId = DB::table('owners')->insertGetId([
            'agency_id' => null,
            'first_name' => 'Propietario',
            'last_name' => 'SC Histórico',
            'dni' => '11222333',
            'address' => 'Pringles 720',
            'whatsapp' => '3408000000',
            'email' => 'sc.owner@test.com',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'agency_id' => null,
            'first_name' => 'Inquilino',
            'last_name' => 'SC Histórico',
            'dni' => '22333444',
            'address' => 'Alvear 100',
            'whatsapp' => '3408111111',
            'email' => 'sc.tenant@test.com',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $propertyId = DB::table('properties')->insertGetId([
            'agency_id' => null,
            'type' => 'Casa',
            'listing_type' => 'Alquiler',
            'real_estate_id' => 'PART-SC',
            'domain' => 'DOM-SC',
            'street' => 'Pringles',
            'number' => '720',
            'location' => 'San Cristóbal',
            'owner_id' => $ownerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $guarantorId = DB::table('guarantors')->insertGetId([
            'agency_id' => null,
            'first_name' => 'Garante',
            'last_name' => 'SC Histórico',
            'dni' => '33444555',
            'address' => 'Mitre 50',
            'whatsapp' => '3408222222',
            'email' => 'sc.guarantor@test.com',
            'tenant_id' => $tenantId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $contractId = DB::table('contracts')->insertGetId([
            'agency_id' => null,
            'property_id' => $propertyId,
            'tenant_id' => $tenantId,
            'start_date' => '2026-01-01',
            'end_date' => '2027-01-01',
            'rent_amount' => 250000,
            'increase_frequency_months' => 6,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentId = DB::table('payments')->insertGetId([
            'agency_id' => null,
            'contract_id' => $contractId,
            'amount' => 250000,
            'total' => 250000,
            'payment_date' => '2026-05-05',
            'period_month' => 5,
            'period_year' => 2026,
            'receipt_number' => '2026050001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $maintenanceId = DB::table('maintenances')->insertGetId([
            'agency_id' => null,
            'property_id' => $propertyId,
            'description' => 'Arreglo cañería histórico',
            'cost' => 12000,
            'date' => '2026-05-10',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $liquidationId = DB::table('liquidations')->insertGetId([
            'agency_id' => null,
            'owner_id' => $ownerId,
            'contract_id' => $contractId,
            'month' => '5',
            'year' => 2026,
            'alquiler' => 250000,
            'total_percibido' => 250000,
            'total_liquidado' => 225000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Re-ejecutar migraciones reales de backfill + endurecimiento
        Artisan::call('migrate');

        $scAgency = Agency::where('slug', 'scinmobiliaria')->firstOrFail();
        $laggerAgency = Agency::where('slug', 'lagger-inversiones')->firstOrFail();

        $this->assertNotEquals($scAgency->id, $laggerAgency->id);

        // Verificar que las 8 tablas conservaron el 100% de los registros con sus IDs intactos bajo SC Inmobiliaria
        $this->assertDatabaseHas('owners', ['id' => $ownerId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('properties', ['id' => $propertyId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('guarantors', ['id' => $guarantorId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('contracts', ['id' => $contractId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('maintenances', ['id' => $maintenanceId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('liquidations', ['id' => $liquidationId, 'agency_id' => $scAgency->id]);

        // Usuarios separados correctamente
        $this->assertDatabaseHas('users', ['id' => $scUserId, 'agency_id' => $scAgency->id]);
        $this->assertDatabaseHas('users', ['id' => $laggerUserId, 'agency_id' => $laggerAgency->id]);

        // Verificar vía HTTP que SC ve sus datos y Lagger arranca completamente aislado
        Sanctum::actingAs(User::findOrFail($scUserId));
        $this->getJson('/api/owners')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ownerId);
        $this->getJson('/api/properties')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $propertyId);
        $this->getJson('/api/contracts')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $contractId);

        Sanctum::actingAs(User::findOrFail($laggerUserId));
        $this->getJson('/api/owners')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/properties')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/contracts')->assertOk()->assertJsonCount(0);
    }
}
