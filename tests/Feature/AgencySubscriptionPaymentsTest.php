<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgencySubscriptionPaymentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_record_payments_and_stack_days_on_active_subscription(): void
    {
        $this->travelTo(now()->setTime(12, 0, 0));

        $superAdmin = User::factory()->superAdmin()->create();
        $agency = Agency::factory()->suspended()->create();

        Sanctum::actingAs($superAdmin);

        // Registrar primer pago de 30 días levanta suspensión y fija vencimiento a +30 días
        $firstRes = $this->postJson("/api/admin/agencies/{$agency->id}/payments", [
            'days' => 30,
            'amount' => 50000,
            'notes' => 'Abono mensual diciembre',
        ]);

        $firstRes->assertCreated()
            ->assertJsonPath('payment.days', 30)
            ->assertJsonPath('payment.amount', 50000)
            ->assertJsonPath('payment.notes', 'Abono mensual diciembre')
            ->assertJsonPath('agency.is_suspended', false)
            ->assertJsonPath('agency.is_subscription_expired', false)
            ->assertJsonPath('agency.is_blocked', false)
            ->assertJsonPath('agency.days_remaining', 30);

        // Avanzar 10 días (quedan 20) y registrar renovación anticipada de 30 días -> total 50 días
        $this->travel(10)->days();

        $secondRes = $this->postJson("/api/admin/agencies/{$agency->id}/payments", [
            'days' => 30,
            'amount' => 55000,
        ]);

        $secondRes->assertCreated()
            ->assertJsonPath('agency.days_remaining', 50)
            ->assertJsonPath('agency.subscription_payments_count', 2)
            ->assertJsonPath('agency.subscription_payments_sum_amount', 105000);

        // Listado devuelve los 2 registros ordenados del más reciente al más antiguo
        $this->getJson("/api/admin/agencies/{$agency->id}/payments")
            ->assertOk()
            ->assertJsonCount(2, 'payments')
            ->assertJsonPath('payments.0.amount', 55000)
            ->assertJsonPath('payments.1.amount', 50000);
    }

    public function test_expired_subscription_blocks_tenant_login_and_api_until_new_payment(): void
    {
        $this->travelTo(now()->setTime(12, 0, 0));

        $superAdmin = User::factory()->superAdmin()->create();
        $agency = Agency::factory()->create();
        $tenantUser = User::factory()->forAgency($agency)->create([
            'email' => 'tenant-admin@inmo.test',
            'password' => Hash::make('secret123'),
        ]);

        // SuperAdmin registra un pago por 30 días
        Sanctum::actingAs($superAdmin);
        $this->postJson("/api/admin/agencies/{$agency->id}/payments", [
            'days' => 30,
            'amount' => 45000,
        ])->assertCreated();

        // Día 29: el tenant puede iniciar sesión y operar normalmente
        $this->travel(29)->days();

        $this->postJson('/api/login', [
            'email' => 'tenant-admin@inmo.test',
            'password' => 'secret123',
        ])->assertOk();

        Sanctum::actingAs($tenantUser->fresh());
        $this->getJson('/api/owners')->assertOk();

        // Día 31 (plazo superado): login y endpoints protegidos se bloquean con 403 payment_expired
        $this->travel(2)->days();

        $this->postJson('/api/login', [
            'email' => 'tenant-admin@inmo.test',
            'password' => 'secret123',
        ])->assertStatus(403)->assertJsonPath('code', 'payment_expired');

        Sanctum::actingAs($tenantUser->fresh());
        $this->getJson('/api/owners')
            ->assertStatus(403)
            ->assertJsonPath('code', 'payment_expired');

        // SuperAdmin sigue pudiendo consultar e ingresar en modo soporte y registrar nuevo pago
        Sanctum::actingAs($superAdmin);
        $this->withHeader('X-Agency-Id', (string) $agency->id)
            ->getJson('/api/owners')
            ->assertOk();

        $this->postJson("/api/admin/agencies/{$agency->id}/payments", [
            'days' => 30,
            'amount' => 48000,
            'notes' => 'Renovación tras vencimiento',
        ])->assertCreated()
            ->assertJsonPath('agency.is_blocked', false)
            ->assertJsonPath('agency.days_remaining', 30);

        // El tenant vuelve a poder iniciar sesión y operar inmediatamente
        $this->postJson('/api/login', [
            'email' => 'tenant-admin@inmo.test',
            'password' => 'secret123',
        ])->assertOk();

        Sanctum::actingAs($tenantUser->fresh());
        $this->getJson('/api/owners')->assertOk();
    }

    public function test_deleting_payment_recalculates_expiry_and_rejects_cross_agency_or_non_superadmin(): void
    {
        $this->travelTo(now()->setTime(12, 0, 0));

        $superAdmin = User::factory()->superAdmin()->create();
        $agencyA = Agency::factory()->create();
        $agencyB = Agency::factory()->create();
        $regularAdmin = User::factory()->forAgency($agencyA)->create();

        // Usuario común no puede listar ni registrar pagos de plataforma
        Sanctum::actingAs($regularAdmin);
        $this->getJson("/api/admin/agencies/{$agencyA->id}/payments")->assertForbidden();
        $this->postJson("/api/admin/agencies/{$agencyA->id}/payments", [
            'days' => 30,
            'amount' => 10000,
        ])->assertForbidden();

        // SuperAdmin registra un pago vencido (hace 40 días por 30 días) y luego uno vigente por 30 días
        Sanctum::actingAs($superAdmin);
        $expiredPayment = $this->postJson("/api/admin/agencies/{$agencyA->id}/payments", [
            'days' => 30,
            'amount' => 40000,
            'paid_at' => now()->subDays(40)->toDateString(),
        ])->assertCreated();

        $this->assertTrue($agencyA->fresh()->isSubscriptionExpired());

        $activePayment = $this->postJson("/api/admin/agencies/{$agencyA->id}/payments", [
            'days' => 30,
            'amount' => 50000,
        ])->assertCreated();

        $activePaymentId = $activePayment->json('payment.id');
        $this->assertFalse($agencyA->fresh()->isSubscriptionExpired());

        // No se puede borrar un pago de Agencia A usando la ruta de Agencia B
        $this->deleteJson("/api/admin/agencies/{$agencyB->id}/payments/{$activePaymentId}")
            ->assertNotFound();

        // Borrar el pago vigente recalcula el vencimiento al pago anterior (vencido)
        $this->deleteJson("/api/admin/agencies/{$agencyA->id}/payments/{$activePaymentId}")
            ->assertOk()
            ->assertJsonPath('agency.is_subscription_expired', true)
            ->assertJsonPath('agency.is_blocked', true);

        // Borrar el último pago limpia subscription_expires_at
        $expiredPaymentId = $expiredPayment->json('payment.id');
        $this->deleteJson("/api/admin/agencies/{$agencyA->id}/payments/{$expiredPaymentId}")
            ->assertOk()
            ->assertJsonPath('agency.subscription_expires_at', null)
            ->assertJsonPath('agency.days_remaining', null);
    }

    public function test_recording_payment_unblocks_legacy_banned_agency_admin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $agency = Agency::factory()->create();

        $bannedAdmin = User::factory()->forAgency($agency)->create([
            'role' => User::ROLE_AGENCY_ADMIN,
            'email' => 'legacy-banned@inmo.test',
            'password' => Hash::make('secret123'),
            'banned_at' => now()->subDays(15),
        ]);
        $bannedOperator = User::factory()->forAgency($agency)->create([
            'role' => User::ROLE_AGENCY_USER,
            'email' => 'ex-operador@inmo.test',
            'password' => Hash::make('secret123'),
            'banned_at' => now()->subDays(5),
        ]);

        // Antes del pago el admin bloqueado no puede ingresar
        $this->postJson('/api/login', [
            'email' => 'legacy-banned@inmo.test',
            'password' => 'secret123',
        ])->assertStatus(403)->assertJsonPath('code', 'payment_expired');

        // Al registrar un pago vigente, se rehabilita el admin bloqueado (pero el operador individual sigue bloqueado)
        Sanctum::actingAs($superAdmin);
        $this->postJson("/api/admin/agencies/{$agency->id}/payments", [
            'days' => 30,
            'amount' => 85000,
        ])->assertCreated()
            ->assertJsonPath('agency.banned_users_count', 1);

        $this->assertNull($bannedAdmin->fresh()->banned_at);
        $this->assertNotNull($bannedOperator->fresh()->banned_at);

        $this->postJson('/api/login', [
            'email' => 'legacy-banned@inmo.test',
            'password' => 'secret123',
        ])->assertOk();
    }
}
