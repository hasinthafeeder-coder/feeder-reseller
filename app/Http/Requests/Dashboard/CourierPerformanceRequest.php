<?php

namespace App\Http\Requests\Dashboard;

use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use Illuminate\Foundation\Http\FormRequest;

class CourierPerformanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasPermission(ResellerDashboardCourierPerformanceService::PERMISSION);
    }

    public function rules(): array
    {
        return [
            'market_id' => ['nullable', 'integer', 'min:1'],
            'courier_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function marketId(): ?int
    {
        $value = $this->validated('market_id');

        return $value !== null ? (int) $value : null;
    }

    public function courierId(): ?int
    {
        $value = $this->validated('courier_id');

        return $value !== null ? (int) $value : null;
    }
}
