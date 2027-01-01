<?php

namespace App\Services\Order;

use Feeder\Core\Enums\OrderCommentContextType;
use Feeder\Core\Enums\OrderPaymentMethod;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\OrderType;
use Feeder\Core\Exceptions\DuplicateOrderWarningException;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\OrderItem;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Feeder\Core\Services\Order\OrderCommentService;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Re-order adapter for completed (DELIVERED / RETURNED) reseller orders.
 *
 * The new order copies the original's customer, address, variants, quantities,
 * supplier, market and draft courier selection, is stored as order type REORDER,
 * and is created through ResellerManualOrderService so product eligibility, pricing, courier fees,
 * service-charge snapshots, commission snapshots and CCA rules are re-applied
 * as of now. Discount, shipment, payment, CCA and completion state are never copied.
 *
 * Duplicate submissions are blocked by an atomic cache lock per original order
 * and by replaying the stored result for a repeated idempotency key.
 */
class ResellerReorderService
{
    private const LOCK_SECONDS = 120;

    private const IDEMPOTENCY_TTL_SECONDS = 600;

    public function __construct(
        private readonly ResellerManualOrderService $manualOrderService,
        private readonly ResellerOrderWorkflowService $orderWorkflowService,
        private readonly CallCenterAgentEligibilityService $ccaEligibilityService,
        private readonly OrderCommentService $commentService,
        private readonly CacheRepository $cache,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return list<OrderStatus>
     */
    public static function reorderableStatuses(): array
    {
        return [
            OrderStatus::DELIVERED,
            OrderStatus::RETURNED,
        ];
    }

    /**
     * Per-actor context for rendering the Re-order action on many rows.
     *
     * @return array{can_reorder: bool, restrict_to_cca_id: ?int}
     */
    public function actorReorderContext(User $actor): array
    {
        if ($actor->company_id === null || ! $actor->hasPermission('orders.create')) {
            return ['can_reorder' => false, 'restrict_to_cca_id' => null];
        }

        $isCca = $this->ccaEligibilityService->isEligible($actor, (int) $actor->company_id);

        return [
            'can_reorder' => true,
            'restrict_to_cca_id' => $isCca ? (int) $actor->id : null,
        ];
    }

    /**
     * @param  array{can_reorder: bool, restrict_to_cca_id: ?int}  $context
     */
    public function isReorderableFor(Order $order, array $context): bool
    {
        if (! $context['can_reorder'] || ! $this->hasReorderableStatus($order)) {
            return false;
        }

        return $context['restrict_to_cca_id'] === null
            || (int) $order->cca_id === $context['restrict_to_cca_id'];
    }

    /**
     * replay_protected is false when the committed order's result could not be cached,
     * so a retry with the same key would not be recognised as a replay.
     *
     * @return array{order: Order, replayed: bool, replay_protected: bool}
     *
     * @throws DuplicateOrderWarningException when potential duplicates exist and were not overridden
     * @throws ValidationException
     */
    public function reorder(
        User $actor,
        Order $original,
        string $idempotencyKey,
        bool $duplicateWarningOverridden = false,
    ): array {
        if ($actor->company_id === null || (int) $original->reseller_company_id !== (int) $actor->company_id) {
            abort(404);
        }

        $this->orderWorkflowService->assertCcaMayOperateOnOrder($actor, $original);

        if (! $this->hasReorderableStatus($original)) {
            throw ValidationException::withMessages([
                'order' => ['Only delivered or returned orders can be re-ordered.'],
            ]);
        }

        $lock = $this->lockProvider()->lock($this->lockName($original), self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'order' => ['A re-order for this order is already being processed. Please wait a moment.'],
            ])->status(409);
        }

        try {
            $previous = $this->previousResult($actor, $original, $idempotencyKey);

            if ($previous !== null) {
                return ['order' => $previous, 'replayed' => true, 'replay_protected' => true];
            }

            $order = $this->db->transaction(function () use ($actor, $original, $duplicateWarningOverridden): Order {
                $order = $this->createFromOriginal($actor, $original, $duplicateWarningOverridden);

                $this->commentService->add(
                    $order,
                    sprintf(
                        'Re-ordered from order %s (%s). Prices, courier fee and charges were recalculated; discount reset to zero.',
                        (string) $original->order_number,
                        $original->status->value,
                    ),
                    OrderCommentContextType::SYSTEM,
                    (int) $actor->id,
                    (int) $actor->company_id,
                    (string) $original->uuid,
                    (int) $actor->company_id,
                );

                return $order;
            });

            return [
                'order' => $order,
                'replayed' => false,
                'replay_protected' => $this->rememberResult($actor, $original, $order, $idempotencyKey),
            ];
        } finally {
            $lock->release();
        }
    }

    public function lockName(Order $original): string
    {
        return 'orders:reorder:'.(int) $original->id;
    }

    private function hasReorderableStatus(Order $order): bool
    {
        return in_array($order->status, self::reorderableStatuses(), true);
    }

    private function createFromOriginal(User $actor, Order $original, bool $duplicateWarningOverridden): Order
    {
        $original->loadMissing(['items', 'address']);

        $address = $original->address;
        if ($address === null) {
            throw ValidationException::withMessages([
                'order' => ['The original order has no delivery address to copy.'],
            ]);
        }

        /** @var Collection<int, OrderItem> $items */
        $items = $original->items->values();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => ['The original order has no products to re-order.'],
            ]);
        }

        foreach ($items as $item) {
            if ($item->product_variant_id === null) {
                throw ValidationException::withMessages([
                    'items' => [$this->itemLabel($item).': this product is no longer available.'],
                ]);
            }
        }

        // Locked products ignore the selected price; unlocked products must still
        // fall inside the variant's current suggested range.
        $input = [
            'market_id' => (int) $original->market_id,
            'supplier_id' => (int) $original->supplier_id,
            'customer_name' => (string) $original->customer_name_snapshot,
            'primary_phone' => (string) $original->primary_phone_snapshot,
            'secondary_phone' => $original->secondary_phone_snapshot,
            'address_line1' => (string) $address->line1,
            'address_line2' => $address->line2,
            'city_name' => $address->city_name,
            'district_name' => $address->district_name,
            'postal_code' => $address->postal_code,
            'full_address_text' => $address->full_address_text,
            'items' => $items->map(fn (OrderItem $item) => [
                'product_variant_id' => (int) $item->product_variant_id,
                'quantity' => (int) $item->quantity,
                'selected_selling_price' => round((float) $item->unit_selling_price, 2),
            ])->all(),
            'discount_amount' => 0,
            'courier_id' => $original->draft_courier_id !== null ? (int) $original->draft_courier_id : null,
            'courier_service_id' => $original->draft_courier_service_id !== null
                ? (int) $original->draft_courier_service_id
                : null,
            'courier_city_id' => $original->draft_courier_city_id !== null
                ? (int) $original->draft_courier_city_id
                : null,
            'duplicate_warning_overridden' => $duplicateWarningOverridden,
            'after_hours_warning_shown' => false,
            'payment_method' => OrderPaymentMethod::COD->value,
            'intent' => ResellerManualOrderService::INTENT_SEND_TO_CALL_CENTER,
            'assignment_target' => ResellerManualOrderService::ASSIGNMENT_UNASSIGNED,
            'order_type' => OrderType::REORDER,
        ];

        try {
            return $this->manualOrderService->create($actor, $input);
        } catch (DuplicateOrderWarningException $e) {
            throw $e;
        } catch (ValidationException $e) {
            throw $this->withItemLabels($e, $items);
        }
    }

    /**
     * Prefix item-indexed errors with the product name so the reseller knows which line failed.
     *
     * @param  Collection<int, OrderItem>  $items
     */
    private function withItemLabels(ValidationException $exception, Collection $items): ValidationException
    {
        $errors = $exception->errors();
        $labelled = [];

        foreach ($errors as $key => $messages) {
            if (preg_match('/^items\.(\d+)\./', (string) $key, $matches) === 1 && $items->has((int) $matches[1])) {
                $label = $this->itemLabel($items->get((int) $matches[1]));
                $messages = array_map(static fn ($message) => $label.': '.$message, (array) $messages);
            }

            $labelled[$key] = $messages;
        }

        if ($labelled === $errors) {
            return $exception;
        }

        return ValidationException::withMessages($labelled)->status($exception->status);
    }

    private function itemLabel(OrderItem $item): string
    {
        $name = trim((string) $item->product_name_snapshot);
        $variant = trim((string) $item->variant_name_snapshot);

        if ($name === '') {
            return $variant !== '' ? $variant : 'Product';
        }

        if ($variant === '' || strcasecmp($variant, 'Default') === 0) {
            return $name;
        }

        return $name.' / '.$variant;
    }

    private function previousResult(User $actor, Order $original, string $idempotencyKey): ?Order
    {
        $stored = $this->cache->get($this->idempotencyCacheKey($actor, $idempotencyKey));

        if (! is_array($stored)) {
            return null;
        }

        if ((int) ($stored['source_order_id'] ?? 0) !== (int) $original->id) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['This re-order request key was already used for a different order.'],
            ]);
        }

        return Order::query()
            ->where('reseller_company_id', (int) $actor->company_id)
            ->find((int) ($stored['order_id'] ?? 0));
    }

    /**
     * Runs after commit: a cache failure is reported but never turns a created order into an error.
     */
    private function rememberResult(User $actor, Order $original, Order $order, string $idempotencyKey): bool
    {
        try {
            $stored = $this->cache->put(
                $this->idempotencyCacheKey($actor, $idempotencyKey),
                ['source_order_id' => (int) $original->id, 'order_id' => (int) $order->id],
                self::IDEMPOTENCY_TTL_SECONDS,
            );
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        if ($stored !== true) {
            report(new RuntimeException(sprintf(
                'Re-order idempotency result for order %s (source %s) could not be cached.',
                (string) $order->order_number,
                (string) $original->order_number,
            )));

            return false;
        }

        return true;
    }

    private function idempotencyCacheKey(User $actor, string $idempotencyKey): string
    {
        return sprintf(
            'orders:reorder:idempotency:%d:%d:%s',
            (int) $actor->company_id,
            (int) $actor->id,
            hash('sha256', $idempotencyKey),
        );
    }

    private function lockProvider(): LockProvider
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            throw new RuntimeException('The configured cache store does not support atomic locks required for re-ordering.');
        }

        return $store;
    }
}
