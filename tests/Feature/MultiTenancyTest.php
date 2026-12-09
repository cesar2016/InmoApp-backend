<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\AgencyDomain;
use App\Models\Contract;
use App\Models\Guarantor;
use App\Models\Liquidation;
use App\Models\Maintenance;
use App\Models\Owner;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgencyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MultiTenancyTest extends TestCase
{
    use RefreshDatabase;

    private function seedAgencyFixture(Agency $agency, string $suffix): array
    {
        app(AgencyContext::class)->set($agency);

        $owner = Owner::create([
            'first_name' => "Owner{$suffix}",
            'last_name' => 'Test',
            'dni' => "2000000{$suffix}",
            'address' => "Calle Owner {$suffix}",
            'whatsapp' => '3410000001',
            'email' => "owner{$suffix}@test.com",
        ]);

        $property = Property::create([
            'type' => 'Casa',
            'listing_type' => 'Alquiler',
            'real_estate_id' => "PART-{$suffix}",
            'domain' => "DOM-{$suffix}",
            'street' => "Calle {$suffix}",
            'number' => '100',
            'location' => 'Rosario',
            'owner_id' => $owner->id,
        ]);

        $tenant = Tenant::create([
            'first_name' => "Tenant{$suffix}",
            'last_name' => 'Test',
            'dni' => "3000000{$suffix}",
            'address' => "Calle Tenant {$suffix}",
            'whatsapp' => '3410000002',
            'email' => "tenant{$suffix}@test.com",
        ]);

        $guarantor = Guarantor::create([
            'first_name' => "Guarantor{$suffix}",
            'last_name' => 'Test',
            'dni' => "4000000{$suffix}",
            'address' => 'Calle Garante',
            'whatsapp' => '3410000003',
            'email' => "guarantor{$suffix}@test.com",
            'tenant_id' => $tenant->id,
        ]);

        $contract = Contract::create([
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->addDays(15)->toDateString(),
            'rent_amount' => 100000,
            'increase_frequency_months' => 6,
            'is_active' => true,
        ]);

        $payment = Payment::create([
            'contract_id' => $contract->id,
            'amount' => 100000,
            'total' => 100000,
            'payment_date' => now()->toDateString(),
            'period_month' => now()->month,
            'period_year' => now()->year,
            'receipt_number' => "REC-{$suffix}",
        ]);

        $maintenance = Maintenance::create([
            'property_id' => $property->id,
            'description' => "Arreglo {$suffix}",
            'cost' => 15000,
            'date' => now()->toDateString(),
        ]);

        $liquidation = Liquidation::create([
            'owner_id' => $owner->id,
            'contract_id' => $contract->id,
            'month' => (string) now()->month,
            'year' => now()->year,
            'alquiler' => 100000,
            'total_percibido' => 100000,
            'total_liquidado' => 90000,
        ]);

        app(AgencyContext::class)->clear();

        return compact('owner', 'property', 'tenant', 'guarantor', 'contract', 'payment', 'maintenance', 'liquidation');
    }

    public function test_data_is_isolated_between_agencies_on_read_and_reports(): void
    {
        $agencyA = Agency::factory()->create(['name' => 'Inmo A', 'slug' => 'inmo-a']);
        $agencyB = Agency::factory()->create(['name' => 'Inmo B', 'slug' => 'inmo-b']);

        $dataA = $this->seedAgencyFixture($agencyA, '1');
        $dataB = $this->seedAgencyFixture($agencyB, '2');

        $userB = User::factory()->forAgency($agencyB)->create();
        Sanctum::actingAs($userB);

        $this->getJson('/api/owners')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $dataB['owner']->id);
        $this->getJson('/api/properties')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $dataB['property']->id);
        $this->getJson('/api/tenants')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $dataB['tenant']->id);
        $this->getJson('/api/contracts')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $dataB['contract']->id);
        $this->getJson('/api/guarantors')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $dataB['guarantor']->id);
        $this->getJson('/api/payments')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $dataB['payment']->id);
        $this->getJson('/api/maintenances')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $dataB['maintenance']->id);
        $this->getJson('/api/liquidations')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $dataB['liquidation']->id);

        // Reporte cash-flow solo suma lo de Agencia B (100000 - 15000 = 85000, nunca el doble)
        $this->getJson('/api/reports/cash-flow?type=monthly')
            ->assertOk()
            ->assertJsonPath('income', 100000)
            ->assertJsonPath('expenses', 15000)
            ->assertJsonPath('balance', 85000);

        // Alertas solo devuelven contratos de Agencia B
        $this->getJson('/api/reports/alerts')
            ->assertOk()
            ->assertJsonCount(1, 'expiring_contracts')
            ->assertJsonPath('expiring_contracts.0.id', $dataB['contract']->id);

        // Reporte de liquidación de un propietario de Agencia A devuelve 404
        $this->getJson('/api/reports/liquidation/'.$dataA['owner']->id)->assertNotFound();
    }

    public function test_cross_agency_route_model_binding_and_file_download_return_404(): void
    {
        Storage::fake('local');
        config()->set('filesystems.contracts_disk', 'local');

        $agencyA = Agency::factory()->create();
        $agencyB = Agency::factory()->create();
        $dataA = $this->seedAgencyFixture($agencyA, '1');

        $filePath = "agencies/{$agencyA->id}/contracts/secret.pdf";
        Storage::disk('local')->put($filePath, '%PDF-1.4 secret');
        $dataA['contract']->update(['file_path' => $filePath]);

        $userB = User::factory()->forAgency($agencyB)->create();
        Sanctum::actingAs($userB);

        $this->getJson('/api/owners/'.$dataA['owner']->id)->assertNotFound();
        $this->putJson('/api/owners/'.$dataA['owner']->id, ['first_name' => 'Hacked'])->assertNotFound();
        $this->deleteJson('/api/owners/'.$dataA['owner']->id)->assertNotFound();
        $this->getJson('/api/contracts/'.$dataA['contract']->id)->assertNotFound();
        $this->get('/api/contracts/'.$dataA['contract']->id.'/file')->assertNotFound();

        // El dueño legítimo (Agencia A) sí puede descargar su archivo
        $userA = User::factory()->forAgency($agencyA)->create();
        Sanctum::actingAs($userA);
        $this->get('/api/contracts/'.$dataA['contract']->id.'/file')->assertOk();
    }

    public function test_cross_agency_foreign_keys_are_blocked_on_write_anti_idor(): void
    {
        $agencyA = Agency::factory()->create();
        $agencyB = Agency::factory()->create();
        $dataA = $this->seedAgencyFixture($agencyA, '1');

        $userB = User::factory()->forAgency($agencyB)->create();
        Sanctum::actingAs($userB);

        // Intentar crear propiedad apuntando al owner de Agencia A
        $this->postJson('/api/properties', [
            'type' => 'Casa',
            'listing_type' => 'Alquiler',
            'real_estate_id' => 'PART-999',
            'domain' => 'DOM-999',
            'street' => 'Falsa',
            'number' => '123',
            'location' => 'Rosario',
            'owner_id' => $dataA['owner']->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['owner_id']);

        // Intentar crear contrato apuntando a property/tenant de Agencia A
        $this->postJson('/api/contracts', [
            'property_id' => $dataA['property']->id,
            'tenant_id' => $dataA['tenant']->id,
            'start_date' => '2026-06-01',
            'end_date' => '2027-06-01',
            'rent_amount' => 100000,
            'increase_frequency_months' => 6,
        ])->assertStatus(422)->assertJsonValidationErrors(['property_id', 'tenant_id']);

        // Intentar crear pago en contrato de Agencia A
        $this->postJson('/api/payments', [
            'contract_id' => $dataA['contract']->id,
            'amount' => 50000,
            'total' => 50000,
            'payment_date' => now()->toDateString(),
            'period_month' => 6,
            'period_year' => 2026,
        ])->assertStatus(422)->assertJsonValidationErrors(['contract_id']);

        // Intentar crear mantenimiento en propiedad de Agencia A
        $this->postJson('/api/maintenances', [
            'property_id' => $dataA['property']->id,
            'description' => 'Intrusión',
            'cost' => 1000,
            'date' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors(['property_id']);

        // Intentar crear garante en inquilino de Agencia A
        $this->postJson('/api/guarantors', [
            'first_name' => 'G',
            'last_name' => 'T',
            'dni' => '99887766',
            'address' => 'Dir',
            'whatsapp' => '123',
            'email' => 'g@test.com',
            'tenant_id' => $dataA['tenant']->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['tenant_id']);

        // Intentar crear liquidación en owner/contract de Agencia A
        $this->postJson('/api/liquidations', [
            'owner_id' => $dataA['owner']->id,
            'contract_id' => $dataA['contract']->id,
            'month' => '6',
            'year' => 2026,
            'alquiler' => 100000,
            'total_percibido' => 100000,
            'total_liquidado' => 90000,
        ])->assertStatus(422)->assertJsonValidationErrors(['owner_id', 'contract_id']);
    }

    public function test_same_dni_and_email_allowed_across_different_agencies_but_blocked_within_same_agency(): void
    {
        $agencyA = Agency::factory()->create();
        $agencyB = Agency::factory()->create();

        $userA = User::factory()->forAgency($agencyA)->create();
        $userB = User::factory()->forAgency($agencyB)->create();

        $ownerPayload = [
            'first_name' => 'Juan',
            'last_name' => 'Compartido',
            'dni' => '25111222',
            'address' => 'San Martín 500',
            'whatsapp' => '3415551111',
            'email' => 'juan.compartido@test.com',
        ];

        $tenantPayload = [
            'first_name' => 'Laura',
            'last_name' => 'Compartida',
            'dni' => '35111222',
            'address' => 'Belgrano 200',
            'whatsapp' => '3415552222',
            'email' => 'laura.compartida@test.com',
        ];

        Sanctum::actingAs($userA);
        $this->postJson('/api/owners', $ownerPayload)->assertCreated();
        $this->postJson('/api/owners', $ownerPayload)->assertStatus(422)->assertJsonValidationErrors(['dni', 'email']);
        $this->postJson('/api/tenants', $tenantPayload)->assertCreated();
        $this->postJson('/api/tenants', $tenantPayload)->assertStatus(422)->assertJsonValidationErrors(['dni', 'email']);

        // Otra agencia puede registrar exactamente los mismos DNI y emails
        Sanctum::actingAs($userB);
        $this->postJson('/api/owners', $ownerPayload)->assertCreated();
        $this->postJson('/api/tenants', $tenantPayload)->assertCreated();
    }

    public function test_suspended_agency_blocks_login_and_active_requests_with_payment_expired(): void
    {
        $agencySuspended = Agency::factory()->suspended()->create();
        $agencyActive = Agency::factory()->create();

        $userSuspended = User::factory()->forAgency($agencySuspended)->create([
            'email' => 'suspended@inmo.com',
            'password' => Hash::make('secret123'),
        ]);
        $userActive = User::factory()->forAgency($agencyActive)->create();

        $this->postJson('/api/login', [
            'email' => 'suspended@inmo.com',
            'password' => 'secret123',
        ])->assertStatus(403)->assertJsonPath('code', 'payment_expired');

        Sanctum::actingAs($userSuspended);
        $this->getJson('/api/owners')->assertStatus(403)->assertJsonPath('code', 'payment_expired');

        // La otra agencia sigue operando normalmente
        Sanctum::actingAs($userActive);
        $this->getJson('/api/owners')->assertOk();
    }

    public function test_public_agency_resolution_by_custom_domain_and_login_domain_guard(): void
    {
        $agencyA = Agency::factory()->create(['name' => 'Lagger Inversiones', 'slug' => 'lagger-test']);
        $agencyB = Agency::factory()->create(['name' => 'Otra Inmo', 'slug' => 'otra-test']);

        AgencyDomain::create([
            'agency_id' => $agencyA->id,
            'domain' => 'https://WWW.MyInmobiliaria.com.ar:443/',
            'is_primary' => true,
        ]);

        // Resolución pública normalizando www. y mayúsculas
        $this->getJson('/api/public/agency?host=www.myinmobiliaria.com.ar')
            ->assertOk()
            ->assertJsonPath('matched', true)
            ->assertJsonPath('agency.name', 'Lagger Inversiones');

        // Dominio desconocido devuelve branding default InmoApp
        $this->getJson('/api/public/agency?host=desconocido.com')
            ->assertOk()
            ->assertJsonPath('matched', false)
            ->assertJsonPath('agency.name', 'InmoApp');

        // Usuario de Agencia B NO puede iniciar sesión en el dominio propio de Agencia A
        User::factory()->forAgency($agencyB)->create([
            'email' => 'userb@otra.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'userb@otra.com',
            'password' => 'secret123',
            'host' => 'myinmobiliaria.com.ar',
        ])->assertStatus(403)->assertJsonPath('code', 'wrong_agency_domain');

        // Usuario de Agencia A sí puede iniciar sesión en su dominio
        User::factory()->forAgency($agencyA)->create([
            'email' => 'usera@lagger.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'usera@lagger.com',
            'password' => 'secret123',
            'host' => 'myinmobiliaria.com.ar',
        ])->assertOk()->assertJsonPath('user.agency.id', $agencyA->id);
    }

    public function test_superadmin_can_manage_agencies_domains_users_and_impersonate_via_header(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $regularUser = User::factory()->create();

        // Usuario regular no puede acceder a /api/admin/*
        Sanctum::actingAs($regularUser);
        $this->getJson('/api/admin/agencies')->assertForbidden();

        // SuperAdmin crea nueva inmobiliaria con dominio y usuario inicial
        Sanctum::actingAs($superAdmin);
        $createRes = $this->postJson('/api/admin/agencies', [
            'name' => 'Norte Propiedades',
            'city' => 'Santa Fe',
            'commission_rate' => 8.5,
            'domain' => 'www.nortepropiedades.com.ar',
            'admin_name' => 'Admin Norte',
            'admin_email' => 'admin@norte.com.ar',
            'admin_password' => 'norte1234',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('name', 'Norte Propiedades')
            ->assertJsonPath('domains.0.domain', 'nortepropiedades.com.ar');

        $agencyId = $createRes->json('id');

        // Fail-closed: SuperAdmin sin X-Agency-Id recibe 403 agency_required en rutas de negocio
        $this->getJson('/api/owners')->assertStatus(403)->assertJsonPath('code', 'agency_required');

        // Con X-Agency-Id opera dentro de la agencia elegida
        $this->withHeader('X-Agency-Id', (string) $agencyId)
            ->postJson('/api/owners', [
                'first_name' => 'Soporte',
                'last_name' => 'Owner',
                'dni' => '29123456',
                'address' => 'Dir 1',
                'whatsapp' => '3421111111',
                'email' => 'soporte@norte.com',
            ])->assertCreated()->assertJsonPath('agency_id', $agencyId);

        // Suspender y reactivar agencia
        $this->postJson("/api/admin/agencies/{$agencyId}/suspend")->assertOk()->assertJsonPath('is_suspended', true);
        $this->postJson("/api/admin/agencies/{$agencyId}/activate")->assertOk()->assertJsonPath('is_suspended', false);
    }

    public function test_agency_settings_update_commission_rate_and_logo_upload(): void
    {
        Storage::fake('public');
        config()->set('filesystems.agency_assets_disk', 'public');

        $agency = Agency::factory()->create(['commission_rate' => 10.0]);
        $fixture = $this->seedAgencyFixture($agency, '9');
        $user = User::factory()->forAgency($agency)->create();

        Sanctum::actingAs($user);

        $logo = UploadedFile::fake()->image('brand.png', 100, 100);

        $res = $this->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->post('/api/agency/settings', [
                'name' => 'Inmo Actualizada',
                'city' => 'Córdoba',
                'commission_rate' => 12.5,
                'logo' => $logo,
            ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('name', 'Inmo Actualizada')
            ->assertJsonPath('city', 'Córdoba')
            ->assertJsonPath('commission_rate', 12.5)
            ->assertJsonMissingPath('logo_data');

        $this->assertStringStartsWith('https://', $res->json('logo_url'));

        // El reporte de liquidación usa la comisión actualizada (12.5% de 100000 = 12500)
        $this->getJson('/api/reports/liquidation/'.$fixture['owner']->id)
            ->assertOk()
            ->assertJsonPath('commission_rate', 12.5)
            ->assertJsonPath('commission', 12500);

        // El logo cargado se sirve desde el endpoint público
        $this->get('/api/public/agencies/'.$agency->id.'/logo')->assertOk();

        // Simular reinicio de disco efímero (Railway): borrar archivo en storage y validar fallback desde DB
        Storage::disk('public')->delete($agency->fresh()->logo_path);
        $this->get('/api/public/agencies/'.$agency->id.'/logo')->assertOk();
    }
}
