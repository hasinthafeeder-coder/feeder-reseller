<?php

namespace Tests\Unit\Integration;

use Feeder\Core\Support\Integration\IntegrationCanonicalRequest;
use Feeder\Core\Support\Integration\IntegrationDatabaseErrors;
use Feeder\Core\Support\Integration\IntegrationSecretHasher;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\TestCase;

/**
 * Cryptographic contract tests for Feeder Integration HMAC.
 *
 * Expected signatures are computed with PHP's hash_hmac / hash directly —
 * not by calling IntegrationCanonicalRequest::sign — so a bug in the helper
 * cannot make both production and the oracle pass.
 */
class IntegrationCanonicalRequestCryptoTest extends TestCase
{
    public function test_canonical_format_and_independent_hmac_match_production_helper(): void
    {
        $timestamp = '1732780800';
        $nonce = 'nonce-abc-001';
        $method = 'get';
        $path = '/api/integration/v1/company?x=1';
        $body = '{"reason":"audit"}';
        $secret = 'iks_'.str_repeat('ab', 32);

        $independentCanonical = implode("\n", [
            $timestamp,
            $nonce,
            strtoupper($method),
            $path,
            hash('sha256', $body),
        ]);

        $independentSignature = hash_hmac('sha256', $independentCanonical, $secret);

        $built = IntegrationCanonicalRequest::build($timestamp, $nonce, $method, $path, $body);
        $this->assertSame($independentCanonical, $built);
        $this->assertSame($independentSignature, IntegrationCanonicalRequest::sign($secret, $built));
        $this->assertTrue(IntegrationCanonicalRequest::signaturesMatch($independentSignature, $independentSignature));
        $this->assertFalse(IntegrationCanonicalRequest::signaturesMatch($independentSignature, str_repeat('0', 64)));
    }

    public function test_empty_body_hashes_to_sha256_of_empty_string(): void
    {
        $canonical = IntegrationCanonicalRequest::build(
            '1',
            'n',
            'POST',
            '/api/integration/v1/grants/revoke',
            '',
        );

        $lines = explode("\n", $canonical);
        $this->assertCount(5, $lines);
        $this->assertSame(hash('sha256', ''), $lines[4]);
        $this->assertSame('POST', $lines[2]);
    }

    public function test_path_and_query_are_signed_verbatim_and_method_is_uppercased(): void
    {
        $path = '/api/integration/v1/company?company_uuid=OTHER&a=%2Fencoded';
        $canonical = IntegrationCanonicalRequest::build('10', 'nonce', 'patch', $path, '{}');
        $lines = explode("\n", $canonical);

        $this->assertSame('PATCH', $lines[2]);
        $this->assertSame($path, $lines[3]);
        $this->assertSame(hash('sha256', '{}'), $lines[4]);
    }

    public function test_tampered_body_or_path_changes_independent_signature(): void
    {
        $secret = 'iks_independent_oracle_secret_material_00112233445566778899aabb';
        $base = IntegrationCanonicalRequest::build('100', 'n1', 'GET', '/api/integration/v1/ready', '');
        $sig = hash_hmac('sha256', $base, $secret);

        $tamperedBody = IntegrationCanonicalRequest::build('100', 'n1', 'GET', '/api/integration/v1/ready', '{}');
        $tamperedPath = IntegrationCanonicalRequest::build('100', 'n1', 'GET', '/api/integration/v1/company', '');

        $this->assertNotSame($sig, hash_hmac('sha256', $tamperedBody, $secret));
        $this->assertNotSame($sig, hash_hmac('sha256', $tamperedPath, $secret));
        $this->assertFalse(IntegrationCanonicalRequest::signaturesMatch(
            $sig,
            hash_hmac('sha256', $tamperedBody, $secret)
        ));
    }

    public function test_grant_token_hash_is_sha256_not_reversible_storage(): void
    {
        $token = 'igt_'.bin2hex(random_bytes(32));
        $hash = IntegrationSecretHasher::hashGrantToken($token);

        $this->assertSame(64, strlen($hash));
        $this->assertSame(hash('sha256', $token), $hash);
        $this->assertNotSame($token, $hash);
    }

    public function test_argon2id_secret_verify_and_database_unique_sqlstates(): void
    {
        $secret = 'iks_'.bin2hex(random_bytes(16));
        $hash = IntegrationSecretHasher::hashSecret($secret);

        $this->assertTrue(str_starts_with($hash, '$argon2id$'));
        $this->assertTrue(IntegrationSecretHasher::verifySecret($secret, $hash));
        $this->assertFalse(IntegrationSecretHasher::verifySecret($secret.'x', $hash));

        $pgPrevious = new \PDOException('SQLSTATE[23505]: Unique violation');
        $pgPrevious->errorInfo = ['23505', 7, 'Unique violation'];
        $this->assertTrue(IntegrationDatabaseErrors::isUniqueViolation(
            new QueryException('pgsql', 'insert', [], $pgPrevious)
        ));

        $mysqlPrevious = new \PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry');
        $mysqlPrevious->errorInfo = ['23000', 1062, 'Duplicate entry'];
        $this->assertTrue(IntegrationDatabaseErrors::isUniqueViolation(
            new QueryException('mysql', 'insert', [], $mysqlPrevious)
        ));

        $fkPrevious = new \PDOException('SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row');
        $fkPrevious->errorInfo = ['23000', 1452, 'Cannot add or update a child row'];
        $this->assertFalse(IntegrationDatabaseErrors::isUniqueViolation(
            new QueryException('mysql', 'insert', [], $fkPrevious)
        ));
    }
}
