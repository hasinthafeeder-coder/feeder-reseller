<?php

namespace Tests\Feature\Integration;

use Feeder\Core\Support\Integration\IntegrationDatabaseErrors;
use Illuminate\Database\QueryException;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * Isolated PostgreSQL verification of nonce uniqueness / SQLSTATE handling.
 *
 * Uses dedicated DB feeder_phase2b_audit only. Skips when unavailable.
 * Does not touch the MySQL dropshipping application database.
 */
class PostgreSqlNonceConcurrencyTest extends TestCase
{
    private const DSN = 'pgsql:host=127.0.0.1;port=5432;dbname=feeder_phase2b_audit';

    private const USER = 'postgres';

    private const PASS = 'postgres';

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('pdo_pgsql')) {
            $this->markTestSkipped('pdo_pgsql is unavailable in this environment.');
        }

        try {
            $pdo = $this->pdo();
            $pdo->query('SELECT 1');
        } catch (PDOException) {
            $this->markTestSkipped('Isolated PostgreSQL database feeder_phase2b_audit is unavailable.');
        }
    }

    public function test_postgresql_duplicate_nonce_surfaces_23505_and_is_detected(): void
    {
        $pdo = $this->pdo();
        $this->resetSchema($pdo);

        $pdo->exec("INSERT INTO integration_clients (uuid, provider, name, environment_namespace, secret_hash, status, created_at, updated_at)
            VALUES ('ic_audit_1', 'sellora', 'audit', 'audit', 'hash', 'active', NOW(), NOW())");
        $clientId = (int) $pdo->query('SELECT id FROM integration_clients LIMIT 1')->fetchColumn();

        $pdo->exec("INSERT INTO integration_request_nonces (integration_client_id, nonce, expires_at)
            VALUES ({$clientId}, 'pg-nonce-1', NOW() + interval '10 minutes')");

        try {
            $pdo->exec("INSERT INTO integration_request_nonces (integration_client_id, nonce, expires_at)
                VALUES ({$clientId}, 'pg-nonce-1', NOW() + interval '10 minutes')");
            $this->fail('Expected unique violation');
        } catch (PDOException $exception) {
            $this->assertSame('23505', (string) ($exception->errorInfo[0] ?? ''));

            $queryException = new QueryException('pgsql', 'insert', [], $exception);
            $this->assertTrue(IntegrationDatabaseErrors::isUniqueViolation($queryException));
        }
    }

    public function test_two_connections_cannot_both_consume_same_nonce(): void
    {
        $pdoA = $this->pdo();
        $this->resetSchema($pdoA);

        $pdoA->exec("INSERT INTO integration_clients (uuid, provider, name, environment_namespace, secret_hash, status, created_at, updated_at)
            VALUES ('ic_audit_2', 'sellora', 'audit2', 'audit', 'hash', 'active', NOW(), NOW())");
        $clientId = (int) $pdoA->query('SELECT id FROM integration_clients LIMIT 1')->fetchColumn();

        $pdoB = $this->pdo();
        $ok = 0;
        $fail = 0;

        foreach ([$pdoA, $pdoB] as $connection) {
            try {
                $connection->exec("INSERT INTO integration_request_nonces (integration_client_id, nonce, expires_at)
                    VALUES ({$clientId}, 'pg-concurrent', NOW() + interval '10 minutes')");
                $ok++;
            } catch (PDOException $exception) {
                $fail++;
                $this->assertSame('23505', (string) ($exception->errorInfo[0] ?? ''));
                $this->assertTrue(IntegrationDatabaseErrors::isUniqueViolation(
                    new QueryException('pgsql', 'insert', [], $exception)
                ));
            }
        }

        $this->assertSame(1, $ok);
        $this->assertSame(1, $fail);
    }

    private function pdo(): PDO
    {
        return new PDO(self::DSN, self::USER, self::PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    private function resetSchema(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS integration_request_nonces CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS integration_clients CASCADE');
        $pdo->exec(<<<'SQL'
CREATE TABLE integration_clients (
  id BIGSERIAL PRIMARY KEY,
  uuid VARCHAR(32) UNIQUE NOT NULL,
  provider VARCHAR(32) NOT NULL,
  name VARCHAR(120) NOT NULL,
  environment_namespace VARCHAR(64) NOT NULL,
  secret_hash VARCHAR(255) NOT NULL,
  status VARCHAR(32) NOT NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL
)
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE integration_request_nonces (
  id BIGSERIAL PRIMARY KEY,
  integration_client_id BIGINT NOT NULL REFERENCES integration_clients(id) ON DELETE CASCADE,
  nonce VARCHAR(128) NOT NULL,
  expires_at TIMESTAMP NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (integration_client_id, nonce)
)
SQL);
    }
}
