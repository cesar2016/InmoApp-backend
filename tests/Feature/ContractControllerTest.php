<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Contract;
use App\Models\Owner;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgencyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContractControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_stores_contract_with_new_property_tenant_and_guarantor(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $payload = [
            'start_date' => '2026-06-01',
            'end_date' => '2027-05-31',
            'rent_amount' => 194730,
            'increase_frequency_months' => 6,
            'tenant_data' => [
                'first_name' => 'MATIAS EDUARDO', 'last_name' => 'IGLESIAS', 'dni' => '30111222',
                'email' => 'matias.iglesias@test.com', 'whatsapp' => '3498123456', 'address' => 'Pringles 720',
            ],
            'property_data' => [
                'street' => 'Cochabamba', 'number' => '1', 'floor' => '', 'dept' => '',
                'location' => 'San Cristóbal', 'type' => 'Departamento',
            ],
            'owner_data' => [
                'first_name' => 'RODRIGO', 'last_name' => 'BALBI', 'dni' => '30222333',
                'email' => 'rodrigo.balbi@test.com', 'whatsapp' => '', 'address' => 'Pringles 720',
            ],
            'guarantors' => [
                ['first_name' => 'JORGE', 'last_name' => 'PEREZ', 'dni' => '30111777', 'address' => 'Rosas s/n'],
            ],
        ];

        $response = $this->postJson('/api/contracts', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('property.type', 'Departamento')
            ->assertJsonPath('tenant.last_name', 'IGLESIAS');

        $this->assertDatabaseHas('properties', ['street' => 'Cochabamba', 'type' => 'Departamento']);
        $this->assertDatabaseHas('guarantors', ['first_name' => 'JORGE', 'dni' => '30111777']);
    }

    public function test_allows_the_same_guarantor_on_multiple_contracts(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $base = [
            'start_date' => '2026-06-01',
            'end_date' => '2027-05-31',
            'rent_amount' => 194730,
            'increase_frequency_months' => 6,
            'property_data' => [
                'street' => 'Caseros', 'number' => '100', 'location' => 'San Cristóbal', 'type' => 'Casa',
            ],
            'owner_data' => [
                'first_name' => 'RODRIGO', 'last_name' => 'BALBI', 'dni' => '30222333',
                'email' => 'rodrigo.balbi@test.com', 'whatsapp' => '', 'address' => 'Pringles 720',
            ],
            'guarantors' => [
                ['first_name' => 'JORGE', 'last_name' => 'PEREZ', 'dni' => '30111777', 'address' => 'Rosas s/n'],
            ],
        ];

        $first = $this->postJson('/api/contracts', $base + [
            'tenant_data' => [
                'first_name' => 'MARIA', 'last_name' => 'LOPEZ', 'dni' => '30111888',
                'email' => 'maria.lopez@test.com', 'whatsapp' => '', 'address' => 'Av 1',
            ],
        ]);
        $first->assertStatus(201);

        $second = $this->postJson('/api/contracts', $base + [
            'tenant_data' => [
                'first_name' => 'CARLOS', 'last_name' => 'GOMEZ', 'dni' => '30111999',
                'email' => 'carlos.gomez@test.com', 'whatsapp' => '', 'address' => 'Av 2',
            ],
        ]);
        $second->assertStatus(201);
    }

    public function test_manual_store_links_existing_owner_id_without_duplicating_owner(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        app(AgencyContext::class)->set($user->agency);

        $ownerOriginal = Owner::create([
            'first_name' => 'Juan', 'last_name' => 'Perez', 'dni' => '20111222',
            'address' => 'Mitre 100', 'whatsapp' => '3411111111', 'email' => 'juan@test.com',
        ]);
        $ownerSelected = Owner::create([
            'first_name' => 'Laura', 'last_name' => 'Gomez', 'dni' => '27333444',
            'address' => 'Sarmiento 200', 'whatsapp' => '3412222222', 'email' => 'laura@test.com',
        ]);
        $property = Property::create([
            'type' => 'Departamento', 'listing_type' => 'Alquiler', 'real_estate_id' => 'PART-001',
            'domain' => 'DOM-001', 'street' => 'Belgrano', 'number' => '450', 'location' => 'Rosario',
            'owner_id' => $ownerOriginal->id,
        ]);
        $tenant = Tenant::create([
            'first_name' => 'Lucas', 'last_name' => 'Diaz', 'dni' => '33555666',
            'address' => 'San Martin 50', 'whatsapp' => '3413333333', 'email' => 'lucas@test.com',
        ]);

        $response = $this->postJson('/api/contracts', [
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $ownerSelected->id,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'rent_amount' => 250000,
            'increase_frequency_months' => 4,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('property.owner.id', $ownerSelected->id)
            ->assertJsonPath('property.owner.dni', '27333444')
            ->assertJsonPath('tenant.id', $tenant->id);

        $this->assertDatabaseCount('owners', 2);
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'owner_id' => $ownerSelected->id]);
    }

    public function test_manual_store_creates_new_owner_from_owner_data_and_links_to_existing_property(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        app(AgencyContext::class)->set($user->agency);

        $ownerOriginal = Owner::create([
            'first_name' => 'Juan', 'last_name' => 'Perez', 'dni' => '20111222',
            'address' => 'Mitre 100', 'whatsapp' => '3411111111', 'email' => 'juan@test.com',
        ]);
        $property = Property::create([
            'type' => 'Casa', 'listing_type' => 'Alquiler', 'real_estate_id' => 'PART-002',
            'domain' => 'DOM-002', 'street' => 'Cordoba', 'number' => '900', 'location' => 'Rosario',
            'owner_id' => $ownerOriginal->id,
        ]);
        $tenant = Tenant::create([
            'first_name' => 'Sofia', 'last_name' => 'Ruiz', 'dni' => '34999888',
            'address' => 'Laprida 10', 'whatsapp' => '3414444444', 'email' => 'sofia@test.com',
        ]);

        $response = $this->postJson('/api/contracts', [
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-08-01',
            'end_date' => '2027-07-31',
            'rent_amount' => 310000,
            'increase_frequency_months' => 6,
            'owner_data' => [
                'first_name' => 'Marcela',
                'last_name' => 'Vega',
                'dni' => '26777888',
                'address' => 'Pellegrini 1200',
                'whatsapp' => '3419990000',
                'email' => 'marcela.vega@test.com',
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('property.owner.dni', '26777888')
            ->assertJsonPath('property.owner.first_name', 'Marcela');

        $this->assertDatabaseHas('owners', ['dni' => '26777888', 'email' => 'marcela.vega@test.com']);
    }

    public function test_all_query_param_returns_every_agency_owner_property_and_tenant(): void
    {
        $agencyA = Agency::factory()->create();
        $agencyB = Agency::factory()->create();

        app(AgencyContext::class)->set($agencyA);
        for ($i = 1; $i <= 12; $i++) {
            Owner::create([
                'first_name' => "Owner{$i}",
                'last_name' => 'AgencyA',
                'dni' => "200000{$i}",
                'address' => "Dir {$i}",
                'whatsapp' => "34100000{$i}",
                'email' => "owner{$i}@agencya.test",
            ]);
        }

        app(AgencyContext::class)->set($agencyB);
        Owner::create([
            'first_name' => 'Other',
            'last_name' => 'AgencyB',
            'dni' => '99999999',
            'address' => 'Other',
            'whatsapp' => '3419999999',
            'email' => 'other@agencyb.test',
        ]);
        app(AgencyContext::class)->clear();

        $userA = User::factory()->forAgency($agencyA)->create();
        Sanctum::actingAs($userA);

        // Default remains paginated at 10
        $this->getJson('/api/owners')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('total', 12);

        // ?all=1 returns all 12 owners of Agency A and none of Agency B
        $this->getJson('/api/owners?all=1')
            ->assertOk()
            ->assertJsonCount(12);
    }

    public function test_full_contract_crud_show_update_and_destroy(): void
    {
        Storage::fake('local');
        config()->set('filesystems.contracts_disk', 'local');

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        app(AgencyContext::class)->set($user->agency);

        $owner1 = Owner::create([
            'first_name' => 'Pedro', 'last_name' => 'Uno', 'dni' => '21000001',
            'address' => 'Calle 1', 'whatsapp' => '3411110001', 'email' => 'pedro1@test.com',
        ]);
        $owner2 = Owner::create([
            'first_name' => 'Marta', 'last_name' => 'Dos', 'dni' => '21000002',
            'address' => 'Calle 2', 'whatsapp' => '3411110002', 'email' => 'marta2@test.com',
        ]);
        $property1 = Property::create([
            'type' => 'Casa', 'listing_type' => 'Alquiler', 'real_estate_id' => 'P-1',
            'domain' => 'D-1', 'street' => 'Salta', 'number' => '100', 'location' => 'Rosario',
            'owner_id' => $owner1->id,
        ]);
        $property2 = Property::create([
            'type' => 'Departamento', 'listing_type' => 'Alquiler', 'real_estate_id' => 'P-2',
            'domain' => 'D-2', 'street' => 'Jujuy', 'number' => '200', 'location' => 'Rosario',
            'owner_id' => $owner1->id,
        ]);
        $tenant1 = Tenant::create([
            'first_name' => 'Inq', 'last_name' => 'Uno', 'dni' => '31000001',
            'address' => 'Dir 1', 'whatsapp' => '3412220001', 'email' => 'inq1@test.com',
        ]);
        $tenant2 = Tenant::create([
            'first_name' => 'Inq', 'last_name' => 'Dos', 'dni' => '31000002',
            'address' => 'Dir 2', 'whatsapp' => '3412220002', 'email' => 'inq2@test.com',
        ]);

        $filePath = "agencies/{$user->agency_id}/contracts/contrato_test.pdf";
        Storage::disk('local')->put($filePath, '%PDF-1.4 sample');

        $contract = Contract::create([
            'property_id' => $property1->id,
            'tenant_id' => $tenant1->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'rent_amount' => 150000,
            'increase_frequency_months' => 6,
            'is_active' => true,
            'file_path' => $filePath,
        ]);

        // SHOW
        $this->getJson("/api/contracts/{$contract->id}")
            ->assertOk()
            ->assertJsonPath('id', $contract->id)
            ->assertJsonPath('property.owner.id', $owner1->id)
            ->assertJsonPath('tenant.id', $tenant1->id)
            ->assertJsonStructure(['property' => ['owner'], 'tenant' => ['guarantors'], 'payments']);

        // PARTIAL UPDATE (only rent_amount, without sending start_date/end_date)
        $this->putJson("/api/contracts/{$contract->id}", [
            'rent_amount' => 185000,
        ])->assertOk()
            ->assertJsonPath('rent_amount', 185000);

        // INVALID DATE RANGE UPDATE
        $this->putJson("/api/contracts/{$contract->id}", [
            'start_date' => '2026-10-01',
            'end_date' => '2026-09-01',
        ])->assertStatus(422)->assertJsonValidationErrors(['end_date']);

        // FULL UPDATE (property, tenant, owner, dates, rent, frequency, is_active)
        $this->putJson("/api/contracts/{$contract->id}", [
            'property_id' => $property2->id,
            'tenant_id' => $tenant2->id,
            'owner_id' => $owner2->id,
            'start_date' => '2026-02-01',
            'end_date' => '2027-01-31',
            'rent_amount' => 220000,
            'increase_frequency_months' => 3,
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('property.id', $property2->id)
            ->assertJsonPath('property.owner.id', $owner2->id)
            ->assertJsonPath('tenant.id', $tenant2->id)
            ->assertJsonPath('start_date', '2026-02-01')
            ->assertJsonPath('end_date', '2027-01-31')
            ->assertJsonPath('increase_frequency_months', 3)
            ->assertJsonPath('is_active', false);

        // DELETE removes contract and attached file
        $this->deleteJson("/api/contracts/{$contract->id}")
            ->assertOk();

        $this->assertDatabaseMissing('contracts', ['id' => $contract->id]);
        Storage::disk('local')->assertMissing($filePath);
        $this->assertFalse($property2->fresh()->is_rented);
    }

    public function test_contract_owner_id_and_crud_enforce_agency_isolation(): void
    {
        $agencyA = Agency::factory()->create();
        $agencyB = Agency::factory()->create();

        app(AgencyContext::class)->set($agencyA);
        $ownerA = Owner::create([
            'first_name' => 'OwnerA', 'last_name' => 'Test', 'dni' => '20000111',
            'address' => 'Dir A', 'whatsapp' => '3410001111', 'email' => 'ownera@test.com',
        ]);
        $propertyA = Property::create([
            'type' => 'Casa', 'listing_type' => 'Alquiler', 'real_estate_id' => 'PA-1',
            'domain' => 'DA-1', 'street' => 'Calle A', 'number' => '1', 'location' => 'Rosario',
            'owner_id' => $ownerA->id,
        ]);
        $tenantA = Tenant::create([
            'first_name' => 'TenantA', 'last_name' => 'Test', 'dni' => '30000111',
            'address' => 'Dir A', 'whatsapp' => '3410002222', 'email' => 'tenanta@test.com',
        ]);
        $contractA = Contract::create([
            'property_id' => $propertyA->id,
            'tenant_id' => $tenantA->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'rent_amount' => 100000,
            'increase_frequency_months' => 6,
            'is_active' => true,
        ]);

        app(AgencyContext::class)->set($agencyB);
        $ownerB = Owner::create([
            'first_name' => 'OwnerB', 'last_name' => 'Test', 'dni' => '20000222',
            'address' => 'Dir B', 'whatsapp' => '3410003333', 'email' => 'ownerb@test.com',
        ]);
        $propertyB = Property::create([
            'type' => 'Casa', 'listing_type' => 'Alquiler', 'real_estate_id' => 'PB-1',
            'domain' => 'DB-1', 'street' => 'Calle B', 'number' => '2', 'location' => 'Rosario',
            'owner_id' => $ownerB->id,
        ]);
        $tenantB = Tenant::create([
            'first_name' => 'TenantB', 'last_name' => 'Test', 'dni' => '30000222',
            'address' => 'Dir B', 'whatsapp' => '3410004444', 'email' => 'tenantb@test.com',
        ]);
        app(AgencyContext::class)->clear();

        $userB = User::factory()->forAgency($agencyB)->create();
        Sanctum::actingAs($userB);

        // Cannot attach Agency A's owner to Agency B's contract
        $this->postJson('/api/contracts', [
            'property_id' => $propertyB->id,
            'tenant_id' => $tenantB->id,
            'owner_id' => $ownerA->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'rent_amount' => 100000,
            'increase_frequency_months' => 6,
        ])->assertStatus(422)->assertJsonValidationErrors(['owner_id']);

        // Cannot update or delete Agency A's contract
        $this->putJson("/api/contracts/{$contractA->id}", ['rent_amount' => 999])->assertNotFound();
        $this->deleteJson("/api/contracts/{$contractA->id}")->assertNotFound();
    }
}
