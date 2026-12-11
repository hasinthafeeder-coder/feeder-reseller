<?php

namespace Tests\Feature\Integration;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationGrantStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Models\IntegrationAuditEvent;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Models\IntegrationRequestNonce;
use Feeder\Core\Services\Integration\IntegrationClientService;
use Feeder\Core\Services\Integration\SelloraGrantService;
use Feeder\Core\Support\Integration\IntegrationSecretHasher;
use Illuminate\Support\Facades\DB;
use Tests\Support\IntegrationTestHelpers;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SelloraIntegrationApiTest extends TestCase
{
    use IntegrationTestHelpers;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->ensureIntegrationSchema();
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_health_is_public_and_exposes_no_secrets(): void
    {
        $response = $this->getJson('/api/integration/v1/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('service', 'feeder-integration');

        $json = $response->json();
        $encoded = json_encode($json);
        $this->assertStringNotContainsString('iks_', (string) $encoded);
        $this->assertStringNotContainsString('secret', strtolower((string) $encoded));
        $this->assertArrayNotHasKey('checks', $json);
    }

    public function test_unauthenticated_protected_endpoints_are_rejected(): void
    {
        $this->getJson('/api/integration/v1/ready')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'SERVICE_UNAUTHORIZED');

        $this->getJson('/api/integration/v1/company')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'SERVICE_UNAUTHORIZED');
    }

    public function test_invalid_secret_and_signature_are_rejected(): void
    {
        $created = $this->createSelloraClient();
        $client = $created['client'];

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $client,
            'iks_wrong_secret_value_should_fail_auth_xxxxxxxxxxxx',
        )->assertStatus(401)->assertJsonPath('error.code', 'SERVICE_UNAUTHORIZED');

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $client,
            $created['secret'],
            signatureOverride: str_repeat('a', 64),
        )->assertStatus(401)->assertJsonPath('error.code', 'SIGNATURE_INVALID');
    }

    public function test_disabled_client_is_rejected(): void
    {
        $created = $this->createSelloraClient();
        $this->disableClient($created['client']);

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $created['client']->fresh(),
            $created['secret'],
        )->assertStatus(403)->assertJsonPath('error.code', 'SERVICE_DISABLED');
    }

    public function test_rotated_secret_window_and_expiry(): void
    {
        $created = $this->createSelloraClient();
        $oldSecret = $created['secret'];

        $rotated = app(IntegrationClientService::class)->rotateSecret($created['client'], previousValidSeconds: 3600);
        $client = $rotated['client'];

        $this->signedIntegrationRequest('GET', '/api/integration/v1/ready', $client, $oldSecret)
            ->assertOk()
            ->assertJsonPath('status', 'ready');

        $this->signedIntegrationRequest('GET', '/api/integration/v1/ready', $client, $rotated['secret'])
            ->assertOk();

        $client->forceFill(['previous_secret_expires_at' => now()->subMinute()])->save();

        $this->signedIntegrationRequest('GET', '/api/integration/v1/ready', $client->fresh(), $oldSecret)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'SERVICE_UNAUTHORIZED');
    }

    public function test_expired_timestamp_and_replayed_nonce_are_rejected(): void
    {
        $created = $this->createSelloraClient();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $created['client'],
            $created['secret'],
            timestamp: time() - 3600,
        )->assertStatus(401)->assertJsonPath('error.code', 'TIMESTAMP_EXPIRED');

        $nonce = bin2hex(random_bytes(12));

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $created['client'],
            $created['secret'],
            nonce: $nonce,
        )->assertOk();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $created['client'],
            $created['secret'],
            nonce: $nonce,
        )->assertStatus(401)->assertJsonPath('error.code', 'REPLAY_DETECTED');
    }

    public function test_hmac_rejects_tampered_query_string_using_independent_oracle(): void
    {
        $created = $this->createSelloraClient();
        $secret = $created['secret'];
        $client = $created['client'];
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(12));
        $path = '/api/integration/v1/ready';

        // Independent oracle (does not call IntegrationCanonicalRequest::sign).
        $canonical = implode("\n", [
            $timestamp,
            $nonce,
            'GET',
            $path,
            hash('sha256', ''),
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $headers = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$secret,
            'HTTP_X_FEEDER_CLIENT_ID' => $client->uuid,
            'HTTP_X_FEEDER_TIMESTAMP' => $timestamp,
            'HTTP_X_FEEDER_NONCE' => $nonce,
            'HTTP_X_FEEDER_SIGNATURE' => $signature,
            'HTTP_ACCEPT' => 'application/json',
        ];

        $this->call('GET', $path, [], [], [], $headers)->assertOk();

        // Same signature against a mutated query string must fail.
        $this->call('GET', $path.'?injected=1', [], [], [], $headers)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'SIGNATURE_INVALID');
    }

    public function test_nonce_isolation_across_independent_clients(): void
    {
        $a = $this->createSelloraClient(name: 'Client A Nonce');
        $b = $this->createSelloraClient(name: 'Client B Nonce');
        $nonce = 'shared-nonce-'.bin2hex(random_bytes(8));

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $a['client'],
            $a['secret'],
            nonce: $nonce,
        )->assertOk();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $b['client'],
            $b['secret'],
            nonce: $nonce,
        )->assertOk();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $a['client'],
            $a['secret'],
            nonce: $nonce,
        )->assertStatus(401)->assertJsonPath('error.code', 'REPLAY_DETECTED');
    }

    public function test_concurrent_nonce_reuse_cannot_succeed_twice(): void
    {
        $created = $this->createSelloraClient();
        $nonce = 'concurrent-'.bin2hex(random_bytes(8));

        DB::table('integration_request_nonces')->insert([
            'integration_client_id' => $created['client']->id,
            'nonce' => $nonce,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
        ]);

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $created['client'],
            $created['secret'],
            nonce: $nonce,
        )->assertStatus(401)->assertJsonPath('error.code', 'REPLAY_DETECTED');

        $this->assertSame(
            1,
            IntegrationRequestNonce::query()
                ->where('integration_client_id', $created['client']->id)
                ->where('nonce', $nonce)
                ->count()
        );
    }

    public function test_ready_reports_missing_environment_namespace(): void
    {
        $created = $this->createSelloraClient();
        config(['feeder.integration.environment_namespace' => '']);

        // Client env check happens before ready body — empty expected namespace skips mismatch.
        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $created['client'],
            $created['secret'],
        )->assertStatus(503)->assertJsonPath('error.code', 'NOT_READY');
    }

    public function test_owner_can_connect_and_service_can_read_company_and_eligibility(): void
    {
        $created = $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();

        $connect = $this->actingAs($owner)->postJson(route('integrations.sellora.connect'), [
            'external_tenant_id' => 'sellora-tenant-1',
        ]);

        $connect->assertCreated()
            ->assertJsonPath('data.created', true);

        $grantToken = $connect->json('data.grant_token');
        $this->assertNotEmpty($grantToken);

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/company',
            $created['client'],
            $created['secret'],
            $grantToken,
        )->assertOk()
            ->assertJsonPath('data.company_uuid', $owner->company->uuid)
            ->assertJsonPath('data.external_business_id', $this->integrationEnv.':'.$owner->company->uuid)
            ->assertJsonMissingPath('data.tax_number')
            ->assertJsonMissingPath('data.bank_accounts');

        $eligibility = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/eligibility',
            $created['client'],
            $created['secret'],
            $grantToken,
        );

        $eligibility->assertOk()
            ->assertJsonPath('data.status', 'requires_review')
            ->assertJsonPath('data.hints.package_entitlement', 'unavailable');

        $this->assertContains(
            'PACKAGE_ENTITLEMENT_UNAVAILABLE',
            $eligibility->json('data.reason_codes')
        );

        $this->assertTrue(
            IntegrationAuditEvent::query()
                ->where('event_type', IntegrationAuditEventType::GRANT_CREATED->value)
                ->where('company_id', $owner->company_id)
                ->exists()
        );

        $meta = IntegrationAuditEvent::query()
            ->where('event_type', IntegrationAuditEventType::GRANT_CREATED->value)
            ->latest('id')
            ->value('meta');
        $encoded = json_encode($meta);
        $this->assertStringNotContainsString($grantToken, (string) $encoded);
        $this->assertStringNotContainsString($created['secret'], (string) $encoded);
    }

    public function test_duplicate_connect_is_idempotent_and_does_not_reissue_token(): void
    {
        $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();

        $first = $this->actingAs($owner)->postJson(route('integrations.sellora.connect'));
        $first->assertCreated();
        $token = $first->json('data.grant_token');

        $second = $this->actingAs($owner)->postJson(route('integrations.sellora.connect'));
        $second->assertOk()
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('data.grant_uuid', $first->json('data.grant_uuid'));
        $this->assertNull($second->json('data.grant_token'));

        $this->assertSame(
            1,
            IntegrationGrant::query()
                ->where('company_id', $owner->company_id)
                ->where('status', IntegrationGrantStatus::ACTIVE->value)
                ->count()
        );

        $this->assertSame(
            IntegrationSecretHasher::hashGrantToken($token),
            IntegrationGrant::query()->where('uuid', $first->json('data.grant_uuid'))->value('grant_token_hash')
        );
    }

    public function test_member_without_permission_cannot_connect_or_revoke(): void
    {
        $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();
        $employee = $this->makeIntegrationResellerEmployee($owner->company, withManagePermission: false);

        $this->actingAs($employee)
            ->postJson(route('integrations.sellora.connect'))
            ->assertStatus(422);

        $this->actingAs($owner)->postJson(route('integrations.sellora.connect'))->assertCreated();

        $this->actingAs($employee)
            ->postJson(route('integrations.sellora.revoke'))
            ->assertStatus(422);
    }

    public function test_employee_with_manage_permission_can_manage_own_company_only(): void
    {
        $this->createSelloraClient();
        $ownerA = $this->makeIntegrationResellerOwner();
        $ownerB = $this->makeIntegrationResellerOwner();
        $employeeA = $this->makeIntegrationResellerEmployee($ownerA->company, withManagePermission: true);

        $this->actingAs($employeeA)
            ->postJson(route('integrations.sellora.connect'))
            ->assertCreated()
            ->assertJsonPath('data.company_uuid', $ownerA->company->uuid);

        // Employee cannot act as another company — company always from session.
        $this->actingAs($employeeA)
            ->getJson(route('integrations.sellora.status'))
            ->assertOk()
            ->assertJsonPath('data.company_uuid', $ownerA->company->uuid)
            ->assertJsonPath('data.connected', true);

        $this->assertNull(
            app(SelloraGrantService::class)->findActiveForCompany($ownerB->company)
        );
    }

    public function test_service_cannot_access_arbitrary_company_via_body_or_other_grant(): void
    {
        $created = $this->createSelloraClient();
        $ownerA = $this->makeIntegrationResellerOwner();
        $ownerB = $this->makeIntegrationResellerOwner();

        $tokenA = $this->actingAs($ownerA)->postJson(route('integrations.sellora.connect'))
            ->json('data.grant_token');
        $tokenB = $this->actingAs($ownerB)->postJson(route('integrations.sellora.connect'))
            ->json('data.grant_token');

        $response = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/company?company_uuid='.$ownerB->company->uuid,
            $created['client'],
            $created['secret'],
            $tokenA,
        );

        $response->assertOk()
            ->assertJsonPath('data.company_uuid', $ownerA->company->uuid);

        $this->assertNotSame($ownerB->company->uuid, $response->json('data.company_uuid'));

        // Cross-client: create second client and ensure grant of client A fails for client B
        $other = $this->createSelloraClient(name: 'Other Sellora Client');
        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/company',
            $other['client'],
            $other['secret'],
            $tokenA,
        )->assertStatus(401)->assertJsonPath('error.code', 'GRANT_INVALID');

        unset($tokenB);
    }

    public function test_environment_namespace_mismatch_is_rejected(): void
    {
        $created = $this->createSelloraClient(env: 'other-env', name: 'Other Env Client');
        // Client exists in other-env but server expects test-local
        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/ready',
            $created['client'],
            $created['secret'],
        )->assertStatus(403)->assertJsonPath('error.code', 'ENVIRONMENT_MISMATCH');
    }

    public function test_sellora_can_revoke_own_grant_idempotently_but_not_another_clients(): void
    {
        $created = $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();
        $token = $this->actingAs($owner)->postJson(route('integrations.sellora.connect'))
            ->json('data.grant_token');

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/grants/revoke',
            $created['client'],
            $created['secret'],
            $token,
            ['reason' => 'partner_offboard'],
        )->assertOk()->assertJsonPath('data.status', 'revoked');

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/grants/revoke',
            $created['client'],
            $created['secret'],
            $token,
            ['reason' => 'again'],
        )->assertOk()->assertJsonPath('data.status', 'revoked');

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/company',
            $created['client'],
            $created['secret'],
            $token,
        )->assertStatus(403)->assertJsonPath('error.code', 'GRANT_REVOKED');

        // Other client cannot revoke this grant
        $other = $this->createSelloraClient(name: 'Cannot Revoke Peer');
        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/grants/revoke',
            $other['client'],
            $other['secret'],
            $token,
        )->assertStatus(401)->assertJsonPath('error.code', 'GRANT_INVALID');
    }

    public function test_inactive_company_cannot_connect(): void
    {
        $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();
        $owner->company->forceFill(['status' => CompanyStatus::SUSPENDED->value])->save();

        $this->actingAs($owner->fresh(['company']))
            ->postJson(route('integrations.sellora.connect'))
            ->assertStatus(422);
    }

    public function test_inactive_user_cannot_connect(): void
    {
        $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();
        $owner->forceFill(['status' => UserStatus::SUSPENDED->value])->save();

        $this->actingAs($owner->fresh())
            ->postJson(route('integrations.sellora.connect'))
            ->assertStatus(422);
    }

    public function test_feeder_user_revoke_is_idempotent_and_audited(): void
    {
        $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();
        $this->actingAs($owner)->postJson(route('integrations.sellora.connect'))->assertCreated();

        $this->actingAs($owner)->postJson(route('integrations.sellora.revoke'), [
            'reason' => 'manual',
        ])->assertOk()->assertJsonPath('data.status', 'revoked');

        $this->actingAs($owner)->postJson(route('integrations.sellora.revoke'))
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked');

        $this->assertTrue(
            IntegrationAuditEvent::query()
                ->where('event_type', IntegrationAuditEventType::GRANT_REVOKED->value)
                ->where('company_id', $owner->company_id)
                ->exists()
        );
    }

    public function test_existing_login_route_still_renders(): void
    {
        $this->get('/login')->assertStatus(200);
    }
}
