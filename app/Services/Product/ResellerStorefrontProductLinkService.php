<?php

namespace App\Services\Product;

use Feeder\Core\Models\Product;
use Feeder\Core\Models\StorefrontProductLink;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Storefront\StorefrontProductLinkService;
use Illuminate\Validation\ValidationException;

class ResellerStorefrontProductLinkService
{
    public function __construct(
        private readonly StorefrontProductLinkService $storefrontProductLinkService,
        private readonly ResellerProductDetailService $productDetailService,
    ) {}

    /**
     * @return array{
     *     url: string,
     *     token: string,
     *     created: bool,
     *     selected_selling_price: float|null,
     *     link: StorefrontProductLink
     * }
     */
    public function generateForReseller(
        User $reseller,
        Product $product,
        ?float $selectedSellingPrice = null,
    ): array {
        $product = $this->productDetailService->findAccessibleProduct($reseller, $product);

        if ($this->storefrontProductLinkService->normalizedPublicBaseUrl() === '') {
            throw ValidationException::withMessages([
                'storefront' => ['STOREFRONT_PUBLIC_URL is not configured.'],
            ]);
        }

        $existing = $this->storefrontProductLinkService->findExistingLink($reseller, $product);
        $link = $this->storefrontProductLinkService->ensureLink(
            $reseller,
            $product,
            $selectedSellingPrice,
        );

        return [
            'url' => $this->storefrontProductLinkService->publicUrl($link),
            'token' => (string) $link->token,
            'created' => $existing === null,
            'selected_selling_price' => $link->selected_selling_price !== null
                ? (float) $link->selected_selling_price
                : null,
            'link' => $link,
        ];
    }

    /**
     * @return array{
     *     url: string,
     *     token: string,
     *     selected_selling_price: float,
     *     link: StorefrontProductLink
     * }
     */
    public function updateSelectedSellingPrice(
        User $reseller,
        Product $product,
        float $selectedSellingPrice,
    ): array {
        $product = $this->productDetailService->findAccessibleProduct($reseller, $product);

        if ($this->storefrontProductLinkService->normalizedPublicBaseUrl() === '') {
            throw ValidationException::withMessages([
                'storefront' => ['STOREFRONT_PUBLIC_URL is not configured.'],
            ]);
        }

        $link = $this->storefrontProductLinkService->updateSelectedSellingPrice(
            $reseller,
            $product,
            $selectedSellingPrice,
        );

        return [
            'url' => $this->storefrontProductLinkService->publicUrl($link),
            'token' => (string) $link->token,
            'selected_selling_price' => (float) $link->selected_selling_price,
            'link' => $link,
        ];
    }

    public function existingPublicUrl(User $reseller, Product $product): ?string
    {
        $link = $this->storefrontProductLinkService->findExistingLink($reseller, $product);

        if ($link === null) {
            return null;
        }

        try {
            return $this->storefrontProductLinkService->publicUrl($link);
        } catch (ValidationException) {
            return null;
        }
    }
}
