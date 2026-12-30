<?php

namespace App\Services\Dashboard;

use App\Services\Product\ResellerProductListService;
use Feeder\Core\Models\User;

class ResellerDashboardProductActivityService
{
    private const DISPLAY_LIMIT = 5;

    public function __construct(
        private readonly ResellerProductListService $products,
    ) {}

    public function arrivalsFor(User $reseller): array
    {
        $now = now();
        $query = $this->products->baseQuery($reseller)
            ->whereRaw('COALESCE(published_at, created_at) >= ?', [$now->copy()->subDays(30)])
            ->whereRaw('COALESCE(published_at, created_at) <= ?', [$now]);

        return [
            'count' => (clone $query)->count(),
            'products' => $query
                ->with('images.file')
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->orderByDesc('id')
                ->limit(self::DISPLAY_LIMIT)
                ->get(),
        ];
    }
}
