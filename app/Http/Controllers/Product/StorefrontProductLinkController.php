<?php

namespace App\Http\Controllers\Product;

use App\Http\Controllers\Controller;
use App\Services\Product\ResellerStorefrontProductLinkService;
use Feeder\Core\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class StorefrontProductLinkController extends Controller
{
    public function __construct(
        private readonly ResellerStorefrontProductLinkService $storefrontProductLinkService,
    ) {}

    public function store(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $reseller = Auth::user();
        $selectedSellingPrice = $this->optionalSelectedSellingPrice($request);

        try {
            $result = $this->storefrontProductLinkService->generateForReseller(
                $reseller,
                $product,
                $selectedSellingPrice,
            );
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return redirect()
                ->route('products.details', $product)
                ->withInput()
                ->withErrors($exception->errors());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'url' => $result['url'],
                'token' => $result['token'],
                'created' => $result['created'],
                'selected_selling_price' => $result['selected_selling_price'],
            ]);
        }

        return redirect()
            ->route('products.details', $product)
            ->with('storefront_link_url', $result['url'])
            ->with(
                'success',
                $result['created']
                    ? 'Storefront link generated.'
                    : 'Existing storefront link loaded.'
            );
    }

    public function updatePrice(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $reseller = Auth::user();
        $selectedSellingPrice = $this->requiredSelectedSellingPrice($request);

        try {
            $result = $this->storefrontProductLinkService->updateSelectedSellingPrice(
                $reseller,
                $product,
                $selectedSellingPrice,
            );
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return redirect()
                ->route('products.details', $product)
                ->withInput()
                ->withErrors($exception->errors());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'url' => $result['url'],
                'token' => $result['token'],
                'selected_selling_price' => $result['selected_selling_price'],
            ]);
        }

        return redirect()
            ->route('products.details', $product)
            ->with('storefront_link_url', $result['url'])
            ->with('success', 'Storefront link selling price updated.');
    }

    private function optionalSelectedSellingPrice(Request $request): ?float
    {
        if (! $request->filled('selected_selling_price')) {
            return null;
        }

        return round((float) $request->input('selected_selling_price'), 2);
    }

    private function requiredSelectedSellingPrice(Request $request): float
    {
        if (! $request->filled('selected_selling_price')) {
            throw ValidationException::withMessages([
                'selected_selling_price' => ['A selling price within the suggested range is required.'],
            ]);
        }

        return round((float) $request->input('selected_selling_price'), 2);
    }
}
