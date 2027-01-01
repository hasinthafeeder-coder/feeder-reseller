<?php

namespace App\Http\Requests\Order;

use App\Rules\MaxImageFileSize;
use Illuminate\Foundation\Http\FormRequest;

class SubmitOrderBankTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_slip' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240', new MaxImageFileSize],
            'reference_number' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
