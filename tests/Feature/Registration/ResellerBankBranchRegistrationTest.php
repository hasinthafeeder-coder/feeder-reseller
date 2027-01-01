<?php

namespace Tests\Feature\Registration;

use Feeder\Core\Services\Bank\SriLankaBankBranchCatalog;
use Tests\TestCase;

class ResellerBankBranchRegistrationTest extends TestCase
{
    public function test_registration_page_includes_bank_dropdown(): void
    {
        $response = $this->get('/auth/register');

        $response->assertOk();
        $response->assertSee('id="bankComboboxInput"', false);
        $response->assertSee('id="branchComboboxInput"', false);
        $response->assertSee('id="bankComboboxList"', false);
        $response->assertSee('id="branchComboboxList"', false);
        $response->assertDontSee('id="bankSelect"', false);
        $response->assertDontSee('id="bankSearch"', false);
        $response->assertSee('id="bankCode"', false);
        $response->assertSee('readonly', false);
    }

    public function test_branch_endpoint_validates_bank_and_returns_string_codes(): void
    {
        $catalog = app(SriLankaBankBranchCatalog::class);
        $bank = $this->firstBankWithBranches($catalog);

        $invalid = $this->getJson('/auth/register/banks/999999/branches');
        $invalid->assertStatus(422);

        $response = $this->getJson('/auth/register/banks/'.$bank['bank_code'].'/branches');
        $response->assertOk();
        $response->assertJsonPath('bank_code', $bank['bank_code']);
        $this->assertNotEmpty($response->json('branches'));
        $this->assertIsString($response->json('branches.0.branch_code'));
    }

    /**
     * @return array{bank_code: string, bank_name: string}
     */
    private function firstBankWithBranches(SriLankaBankBranchCatalog $catalog): array
    {
        foreach ($catalog->listBanks() as $bank) {
            $branches = $catalog->listBranchesForBank($bank['bank_code']);

            if (is_array($branches) && $branches !== []) {
                return $bank;
            }
        }

        $this->fail('The Sri Lankan bank catalogue has no bank with branches.');
    }
}
