<?php

namespace Tests\Support;

use App\Models\User;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\IntegrationClientStatus;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Services\Integration\IntegrationClientService;
use Feeder\Core\Services\UuidService;
use Feeder\Core\Support\Integration\IntegrationCanonicalRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait IntegrationTestHelpers
{
    protected string $integrationEnv = 'test-local';

    protected function ensureIntegrationSchema(): void
    {
        $migrations = [
            '2026_11_28_120000_create_integration_clients_table.php',
            '2026_11_28_120001_create_integration_grants_table.php',
            '2026_11_28_120002_create_integration_audit_events_table.php',
            '2026_11_28_120003_create_integration_request_nonces_table.php',
            '2026_11_28_120004_add_sellora_integration_permissions.php',
        ];

        foreach ($migrations as $file) {
            $path = base_path('../dropshipping-db/database/migrations/'.$file);
            if ($file === '2026_11_28_120000_create_integration_clients_table.php'
                && Schema::hasTable('integration_clients')
            ) {
                continue;
            }
            if ($file === '2026_11_28_120001_create_integration_grants_table.php'
                && Schema::hasTable('integration_grants')
            ) {
                continue;
            }
            if ($file === '2026_11_28_120002_create_integration_audit_events_table.php'
                && Schema::hasTable('integration_audit_events')
            ) {
                continue;
            }
            if ($file === '2026_11_28_120003_create_integration_request_nonces_table.php'
                && Schema::hasTable('integration_request_nonces')
            ) {
                continue;
            }

            $migration = require $path;
            $migration->up();
        }

        config([
            'feeder.integration.environment_namespace' => $this->integrationEnv,
            'feeder.integration.clock_skew_seconds' => 300,
            'feeder.integration.nonce_ttl_seconds' => 600,
            'feeder.integration.feature_disabled' => false,
        ]);
    }

    /**
     * @return array{client: IntegrationClient, secret: string}
     */
    protected function createSelloraClient(?string $env = null, ?string $name = null): array
    {
        return app(IntegrationClientService::class)->create(
            $name ?? 'Sellora Test '.Str::lower(Str::random(6)),
            $env ?? $this->integrationEnv,
            IntegrationProvider::SELLORA,
        );
    }

    protected function makeIntegrationResellerOwner(array $overrides = []): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Reseller Portal',
                'subdomain' => 'reseller-'.Str::lower(Str::random(4)),
                'description' => 'Reseller Portal',
                'is_active' => true,
            ]
        );

        $company = Company::query()->create(array_merge([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Integration Reseller '.Str::lower(Str::random(4)),
            'email' => 'int-reseller-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
            'customer_care_phone' => '011'.random_int(100000, 999999),
        ], $overrides['company'] ?? []));

        $role = $this->ensureResellerOwnerRoleWithSelloraPerms($portal);

        $user = User::query()->create(array_merge([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => $company->email,
            'phone' => $company->phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'role_id' => $role->id,
            'phone_verified_at' => now(),
        ], $overrides['user'] ?? []));

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user->fresh(['company', 'role']);
    }

    protected function makeIntegrationResellerEmployee(Company $company, bool $withManagePermission = false): User
    {
        $portal = $company->portal ?? Portal::query()->where('code', PortalCode::RESELLER->value)->firstOrFail();

        $role = Role::query()->firstOrCreate(
            [
                'portal_id' => $portal->id,
                'slug' => 'call-center-agent',
            ],
            [
                'uuid' => UuidService::generate(),
                'company_id' => null,
                'name' => 'Call Center Agent',
                'description' => 'Agent',
                'is_system' => true,
            ]
        );

        if ($withManagePermission) {
            $permission = Permission::query()->firstOrCreate(
                [
                    'portal_id' => $portal->id,
                    'slug' => 'integrations.sellora.manage',
                ],
                [
                    'uuid' => UuidService::generate(),
                    'module' => 'Integrations',
                    'group' => 'Sellora',
                    'name' => 'Manage Sellora Integration',
                    'description' => null,
                    'sort_order' => 20,
                ]
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => 'agent-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::EMPLOYEE->value,
            'status' => UserStatus::ACTIVE->value,
            'role_id' => $role->id,
            'phone_verified_at' => now(),
        ]);

        return $user->fresh(['company', 'role']);
    }

    protected function ensureResellerOwnerRoleWithSelloraPerms(Portal $portal): Role
    {
        $role = Role::query()->firstOrCreate(
            [
                'portal_id' => $portal->id,
                'slug' => 'owner',
            ],
            [
                'uuid' => UuidService::generate(),
                'company_id' => null,
                'name' => 'Owner',
                'description' => 'Owner',
                'is_system' => true,
            ]
        );

        foreach (['integrations.sellora.view', 'integrations.sellora.manage'] as $slug) {
            $permission = Permission::query()->firstOrCreate(
                [
                    'portal_id' => $portal->id,
                    'slug' => $slug,
                ],
                [
                    'uuid' => UuidService::generate(),
                    'module' => 'Integrations',
                    'group' => 'Sellora',
                    'name' => $slug,
                    'description' => null,
                    'sort_order' => 10,
                ]
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $role;
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function signedIntegrationRequest(
        string $method,
        string $uri,
        IntegrationClient $client,
        string $secret,
        ?string $grantToken = null,
        array $body = [],
        array $extraHeaders = [],
        ?string $nonce = null,
        ?int $timestamp = null,
        ?string $signatureOverride = null,
    ): TestResponse {
        $timestamp = (string) ($timestamp ?? time());
        $nonce = $nonce ?? bin2hex(random_bytes(16));
        $content = $body === [] ? '' : json_encode($body, JSON_THROW_ON_ERROR);

        $pathWithQuery = $uri;
        if (! str_starts_with($pathWithQuery, '/')) {
            $pathWithQuery = '/'.$pathWithQuery;
        }

        $canonical = IntegrationCanonicalRequest::build(
            $timestamp,
            $nonce,
            $method,
            $pathWithQuery,
            $content,
        );

        $signature = $signatureOverride ?? IntegrationCanonicalRequest::sign($secret, $canonical);

        $headers = array_merge([
            'Authorization' => 'Bearer '.$secret,
            'X-Feeder-Client-Id' => $client->uuid,
            'X-Feeder-Timestamp' => $timestamp,
            'X-Feeder-Nonce' => $nonce,
            'X-Feeder-Signature' => $signature,
            'Accept' => 'application/json',
        ], $extraHeaders);

        if ($grantToken !== null) {
            $headers['X-Feeder-Grant'] = $grantToken;
        }

        if ($content !== '') {
            $headers['Content-Type'] = 'application/json';
        }

        return $this->call(
            $method,
            $uri,
            [],
            [],
            [],
            $this->transformHeadersToServerVars($headers),
            $content === '' ? null : $content,
        );
    }

    protected function disableClient(IntegrationClient $client): void
    {
        $client->forceFill([
            'status' => IntegrationClientStatus::DISABLED->value,
            'disabled_at' => now(),
        ])->save();
    }
}
