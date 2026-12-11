<?php

namespace App\Http\Requests\Registration;

use Feeder\Core\Services\Bank\SriLankaBankBranchCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class BankDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'user_uuid' => strtoupper(trim((string) $this->input('user_uuid'))),
            'account_name' => trim((string) $this->input('account_name')),
            'bank_name' => trim((string) $this->input('bank_name')),
            'branch_name' => trim((string) $this->input('branch_name')),
            'account_number' => trim((string) $this->input('account_number')),
            'bank_code' => filled($this->input('bank_code'))
                ? (string) $this->input('bank_code')
                : null,
            'branch_code' => filled($this->input('branch_code'))
                ? (string) $this->input('branch_code')
                : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'user_uuid' => ['required', 'string', 'size:10'],
            'account_name' => ['required', 'string', 'max:150'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'branch_name' => ['nullable', 'string', 'max:150'],
            'bank_code' => ['required', 'string', 'max:30'],
            'branch_code' => ['required', 'string', 'max:30'],
            'account_number' => ['required', 'string', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var SriLankaBankBranchCatalog $catalog */
            $catalog = app(SriLankaBankBranchCatalog::class);

            $bankCode = (string) $this->input('bank_code');
            $branchCode = (string) $this->input('branch_code');
            $resolved = $catalog->resolveSelection($bankCode, $branchCode);

            if ($resolved === null) {
                if (! $catalog->isValidBankCode($bankCode)) {
                    $validator->errors()->add('bank_code', 'Select a valid bank.');
                } else {
                    $validator->errors()->add('branch_code', 'Select a valid branch for the selected bank.');
                }

                return;
            }

            // Authoritative names/codes from the dataset — never trust client-submitted labels.
            $authoritative = [
                'bank_code' => $resolved['bank_code'],
                'bank_name' => $resolved['bank_name'],
                'branch_code' => $resolved['branch_code'],
                'branch_name' => $resolved['branch_name'],
            ];

            $this->merge($authoritative);
            $validator->setData(array_merge($validator->getData(), $authoritative));
        });
    }

    public function messages(): array
    {
        return [
            'user_uuid.required' => 'Registration session is required.',
            'user_uuid.size' => 'Invalid registration session.',
            'account_name.required' => 'Account name is required.',
            'bank_code.required' => 'Bank selection is required.',
            'branch_code.required' => 'Branch selection is required.',
            'account_number.required' => 'Account number is required.',
        ];
    }
}
