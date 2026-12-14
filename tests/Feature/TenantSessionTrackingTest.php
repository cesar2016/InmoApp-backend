<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\User;
use App\Services\UserAgentParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantSessionTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_persists_last_login_and_activity_even_after_logout(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(10, 0, 0));

        $agency = Agency::factory()->create();
        $user = User::factory()->forAgency($agency)->create([
            'email' => 'operador@inmo.test',
            'password' => Hash::make('secret123'),
        ]);

        $this->assertNull($user->last_login_at);
        $this->assertNull($user->last_active_at);

        $loginRes = $this->postJson('/api/login', [
            'email' => 'operador@inmo.test',
            'password' => 'secret123',
        ])->assertOk();

        $token = $loginRes->json('access_token');
        $loginAt = now()->toISOString();

        $loginRes->assertJsonPath('user.last_login_at', $loginAt)
            ->assertJsonPath('user.last_active_at', $loginAt);

        // Avanzar 10 minutos y hacer una consulta autenticada: actualiza last_active_at, mantiene last_login_at
        $this->travel(10)->minutes();
        $activeAt = now()->toISOString();

        $this->withToken($token)->getJson('/api/owners')->assertOk();

        $fresh = $user->fresh();
        $this->assertSame($loginAt, $fresh->last_login_at?->toISOString());
        $this->assertSame($activeAt, $fresh->last_active_at?->toISOString());

        // Avanzar 5 minutos y cerrar sesión: el token se borra pero el histórico persiste
        $this->travel(5)->minutes();
        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $afterLogout = $user->fresh();
        $this->assertSame($loginAt, $afterLogout->last_login_at?->toISOString());
        $this->assertSame($activeAt, $afterLogout->last_active_at?->toISOString());
    }

    public function test_failed_or_blocked_login_does_not_update_last_login(): void
    {
        $suspendedAgency = Agency::factory()->suspended()->create();
        $blockedUser = User::factory()->forAgency($suspendedAgency)->create([
            'email' => 'blocked@inmo.test',
            'password' => Hash::make('secret123'),
        ]);

        $activeAgency = Agency::factory()->create();
        $bannedUser = User::factory()->forAgency($activeAgency)->create([
            'email' => 'banned@inmo.test',
            'password' => Hash::make('secret123'),
            'banned_at' => now()->subDay(),
        ]);
        $normalUser = User::factory()->forAgency($activeAgency)->create([
            'email' => 'normal@inmo.test',
            'password' => Hash::make('secret123'),
        ]);

        $this->postJson('/api/login', ['email' => 'blocked@inmo.test', 'password' => 'secret123'])->assertStatus(403);
        $this->postJson('/api/login', ['email' => 'banned@inmo.test', 'password' => 'secret123'])->assertStatus(403);
        $this->postJson('/api/login', ['email' => 'normal@inmo.test', 'password' => 'wrongpass'])->assertStatus(401);

        $this->assertNull($blockedUser->fresh()->last_login_at);
        $this->assertNull($bannedUser->fresh()->last_login_at);
        $this->assertNull($normalUser->fresh()->last_login_at);
    }

    public function test_superadmin_agencies_index_and_users_expose_last_session_isolated_from_support_mode(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(11, 0, 0));

        $superAdmin = User::factory()->superAdmin()->create();
        $agencyWithLogins = Agency::factory()->create(['name' => 'Inmobiliaria Activa']);
        $agencyWithoutLogins = Agency::factory()->create(['name' => 'Inmobiliaria Nueva']);

        $firstUser = User::factory()->forAgency($agencyWithLogins)->create([
            'name' => 'Primer Usuario',
            'email' => 'primero@inmo.test',
            'password' => Hash::make('secret123'),
        ]);
        $secondUser = User::factory()->forAgency($agencyWithLogins)->create([
            'name' => 'Segundo Usuario',
            'email' => 'segundo@inmo.test',
            'password' => Hash::make('secret123'),
        ]);
        $neverLoggedUser = User::factory()->forAgency($agencyWithLogins)->create([
            'name' => 'Nunca Ingreso',
            'email' => 'nunca@inmo.test',
            'password' => Hash::make('secret123'),
        ]);
        User::factory()->forAgency($agencyWithoutLogins)->create([
            'email' => 'sin-uso@inmo.test',
        ]);

        // Login del primer usuario a las 11:00 UTC
        $token1 = $this->postJson('/api/login', [
            'email' => 'primero@inmo.test',
            'password' => 'secret123',
        ])->assertOk()->json('access_token');

        // Login del segundo usuario al día siguiente a las 14:30 UTC
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(14, 30, 0));
        $latestLoginIso = now()->toISOString();

        $this->postJson('/api/login', [
            'email' => 'segundo@inmo.test',
            'password' => 'secret123',
        ])->assertOk();

        // El primer usuario sigue operando dos días después a las 12:15 UTC (actualiza last_active_at)
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(12, 15, 0));
        $latestActiveIso = now()->toISOString();

        $this->withToken($token1)->getJson('/api/owners')->assertOk();

        // SuperAdmin entra en modo soporte a la agencia sin logins: NO debe contaminar sus métricas de sesión
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(13, 0, 0));
        Sanctum::actingAs($superAdmin);
        $this->withHeader('X-Agency-Id', (string) $agencyWithoutLogins->id)
            ->getJson('/api/owners')
            ->assertOk();

        $indexRes = $this->getJson('/api/admin/agencies')->assertOk();
        $agencies = collect($indexRes->json())->keyBy('id');

        $activeData = $agencies->get($agencyWithLogins->id);
        $this->assertSame($latestLoginIso, $activeData['last_login_at']);
        $this->assertSame($latestActiveIso, $activeData['last_active_at']);
        $this->assertSame($secondUser->id, $activeData['latest_login_user']['id']);
        $this->assertSame('segundo@inmo.test', $activeData['latest_login_user']['email']);
        $this->assertStringEndsWith('Z', $activeData['last_login_at']);
        $this->assertStringEndsWith('Z', $activeData['last_active_at']);

        $emptyData = $agencies->get($agencyWithoutLogins->id);
        $this->assertNull($emptyData['last_login_at']);
        $this->assertNull($emptyData['last_active_at']);
        $this->assertNull($emptyData['latest_login_user']);

        // Listado de usuarios de la agencia: ordenados por último login desc, con los sin login al final
        $usersRes = $this->getJson("/api/admin/agencies/{$agencyWithLogins->id}/users")->assertOk();
        $users = $usersRes->json();

        $this->assertSame([$secondUser->id, $firstUser->id, $neverLoggedUser->id], array_column($users, 'id'));
        $this->assertSame($latestLoginIso, $users[0]['last_login_at']);
        $this->assertSame($latestActiveIso, $users[1]['last_active_at']);
        $this->assertNull($users[2]['last_login_at']);
    }

    public function test_migration_backfills_last_login_and_activity_from_existing_sanctum_tokens(): void
    {
        $agency = Agency::factory()->create();
        $user = User::factory()->forAgency($agency)->create();

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'auth_token',
            'token' => hash('sha256', 'backfill-test-token'),
            'abilities' => '["*"]',
            'created_at' => '2026-12-11 13:57:43',
            'updated_at' => '2026-12-14 12:13:53',
            'last_used_at' => '2026-12-14 12:13:53',
        ]);

        $migration = require database_path('migrations/2026_12_14_000001_add_last_login_and_activity_to_users_table.php');
        $migration->up();

        $fresh = $user->fresh();
        $this->assertSame('2026-12-11 13:57:43', $fresh->last_login_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-14 12:13:53', $fresh->last_active_at?->format('Y-m-d H:i:s'));
    }

    public function test_sessions_endpoint_returns_ip_device_and_login_history_with_user_filtering(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(11, 0, 0));

        $superAdmin = User::factory()->superAdmin()->create();
        $agencyA = Agency::factory()->create(['name' => 'Inmobiliaria A']);
        $agencyB = Agency::factory()->create(['name' => 'Inmobiliaria B']);

        $userA1 = User::factory()->forAgency($agencyA)->create([
            'email' => 'admin-a@inmo.test',
            'password' => Hash::make('secret123'),
        ]);
        $userA2 = User::factory()->forAgency($agencyA)->create([
            'email' => 'op-a@inmo.test',
            'password' => Hash::make('secret123'),
        ]);
        $userB = User::factory()->forAgency($agencyB)->create([
            'email' => 'admin-b@inmo.test',
            'password' => Hash::make('secret123'),
        ]);

        $winChromeUa = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
        $iphoneSafariUa = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

        // Primer login desde PC Windows con Chrome vía proxy (X-Forwarded-For)
        $this->withHeaders([
            'X-Forwarded-For' => '181.45.120.10',
            'User-Agent' => $winChromeUa,
        ])->postJson('/api/login', [
            'email' => 'admin-a@inmo.test',
            'password' => 'secret123',
        ])->assertOk();

        // Segundo login (otro usuario de la misma agencia) desde iPhone Safari
        $this->travel(30)->minutes();
        $this->withHeaders([
            'X-Forwarded-For' => '190.12.88.55',
            'User-Agent' => $iphoneSafariUa,
        ])->postJson('/api/login', [
            'email' => 'op-a@inmo.test',
            'password' => 'secret123',
        ])->assertOk();

        // Usuario común no tiene acceso al endpoint de SuperAdmin
        Sanctum::actingAs($userA1->fresh());
        $this->getJson("/api/admin/agencies/{$agencyA->id}/sessions")->assertForbidden();

        // SuperAdmin consulta detalle de sesiones de Agencia A
        Sanctum::actingAs($superAdmin);
        $res = $this->getJson("/api/admin/agencies/{$agencyA->id}/sessions")->assertOk();

        $res->assertJsonPath('latest_session.user.id', $userA2->id)
            ->assertJsonPath('latest_session.ip_address', '190.12.88.55')
            ->assertJsonPath('latest_session.source', 'login')
            ->assertJsonPath('latest_session.device.device_type', 'mobile')
            ->assertJsonPath('latest_session.device.device_name', 'iPhone')
            ->assertJsonPath('latest_session.device.browser', 'Safari')
            ->assertJsonPath('latest_session.device.summary', 'Safari en iPhone')
            ->assertJsonCount(2, 'logs')
            ->assertJsonPath('logs.0.ip_address', '190.12.88.55')
            ->assertJsonPath('logs.1.ip_address', '181.45.120.10')
            ->assertJsonPath('logs.1.device.device_type', 'desktop')
            ->assertJsonPath('logs.1.device.summary', 'Chrome en PC Windows');

        // Filtro por user_id devuelve solo ese usuario
        $filtered = $this->getJson("/api/admin/agencies/{$agencyA->id}/sessions?user_id={$userA1->id}")
            ->assertOk();
        $filtered->assertJsonPath('filtered_user.id', $userA1->id)
            ->assertJsonPath('latest_session.ip_address', '181.45.120.10')
            ->assertJsonPath('latest_session.device.summary', 'Chrome en PC Windows')
            ->assertJsonCount(1, 'logs');

        // Rechaza user_id de otra inmobiliaria con 404
        $this->getJson("/api/admin/agencies/{$agencyA->id}/sessions?user_id={$userB->id}")
            ->assertNotFound();
    }

    public function test_sessions_endpoint_falls_back_to_activity_ip_and_device_for_preexisting_tokens(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $agency = Agency::factory()->create();
        $user = User::factory()->forAgency($agency)->create([
            'last_login_at' => now()->subDays(2),
            'last_active_at' => now()->subDays(2),
        ]);

        $androidUa = 'Mozilla/5.0 (Linux; Android 14; SM-S918B Build/UP1A.231005.007) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

        // El usuario sigue usando su sesión previa sin volver a hacer login
        Sanctum::actingAs($user);
        $this->withHeaders([
            'X-Forwarded-For' => '200.55.14.99',
            'User-Agent' => $androidUa,
        ])->getJson('/api/owners')->assertOk();

        Sanctum::actingAs($superAdmin);
        $this->getJson("/api/admin/agencies/{$agency->id}/sessions")
            ->assertOk()
            ->assertJsonPath('latest_session.source', 'activity')
            ->assertJsonPath('latest_session.ip_address', '200.55.14.99')
            ->assertJsonPath('latest_session.device.device_type', 'mobile')
            ->assertJsonPath('latest_session.device.device_name', 'Android (SM-S918B)')
            ->assertJsonPath('latest_session.device.browser', 'Chrome');
    }

    public function test_user_agent_parser_identifies_common_devices_and_browsers(): void
    {
        $edge = UserAgentParser::parse('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0');
        $this->assertSame('desktop', $edge['device_type']);
        $this->assertSame('Microsoft Edge', $edge['browser']);
        $this->assertSame('PC Windows', $edge['device_name']);

        $ipad = UserAgentParser::parse('Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1');
        $this->assertSame('tablet', $ipad['device_type']);
        $this->assertSame('iPad', $ipad['device_name']);
        $this->assertSame('Safari', $ipad['browser']);

        $reducedAndroid = UserAgentParser::parse('Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36');
        $this->assertSame('mobile', $reducedAndroid['device_type']);
        $this->assertSame('Celular Android', $reducedAndroid['device_name']);

        $empty = UserAgentParser::parse(null);
        $this->assertSame('unknown', $empty['device_type']);
    }
}
