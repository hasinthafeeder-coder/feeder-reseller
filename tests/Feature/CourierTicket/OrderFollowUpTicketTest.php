<?php

namespace Tests\Feature\CourierTicket;

use Feeder\Core\Enums\CourierTicketIssueType;
use Feeder\Core\Enums\CourierTicketStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierService;
use Feeder\Core\Models\CourierTicket;
use Feeder\Core\Models\CourierUserAssignment;
use Feeder\Core\Models\Currency;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\CourierTicket\CourierTicketService;
use Feeder\Core\Services\UuidService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class OrderFollowUpTicketTest extends TestCase
{
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMysqlTestDatabase();
        config(['cache.default' => 'array']);
        Storage::fake('local');
        $this->fakeFeederFilesApi();
    }

    private function fakeFeederFilesApi(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, '/api/files/upload')) {
                return Http::response([
                    'message' => 'File uploaded successfully.',
                    'file' => [
                        'uuid' => strtoupper(Str::random(10)),
                        'original_name' => 'box.png',
                        'mime_type' => 'image/png',
                        'size' => 1024,
                    ],
                ], 201);
            }

            if (str_contains($url, '/api/files/') && (str_contains($url, '/view') || str_contains($url, '/download'))) {
                return Http::response('fake-ticket-image', 200, [
                    'Content-Type' => 'image/png',
                ]);
            }

            return Http::response(['status' => 'ok'], 200);
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_reseller_cannot_report_issue_on_non_dispatched_or_other_company_order(): void
    {
        [$courier, $service] = $this->createCourierAndService('ResellerTestCourier');
        $resellerA = $this->createResellerUser();
        $resellerB = $this->createResellerUser();

        $pendingOrder = $this->createOrder($resellerA, OrderStatus::CONFIRMED, null, null);
        $otherDispatchedOrder = $this->createOrder($resellerB, OrderStatus::DISPATCHED, $courier, $service, 'TRK-OTHER-1');

        $this->actingAs($resellerA)
            ->get(route('order-follow-ups.create', $pendingOrder->uuid))
            ->assertForbidden();

        $this->actingAs($resellerA)
            ->post(route('order-follow-ups.store', $pendingOrder->uuid), [
                'issue_type' => CourierTicketIssueType::MISSING_ORDER->value,
            ])
            ->assertForbidden();

        $this->actingAs($resellerA)
            ->post(route('order-follow-ups.store', $otherDispatchedOrder->uuid), [
                'issue_type' => CourierTicketIssueType::MISSING_ORDER->value,
            ])
            ->assertForbidden();
    }

    public function test_reseller_can_create_ticket_and_duplicate_active_ticket_is_prevented(): void
    {
        [$courier, $service] = $this->createCourierAndService('DupTestCourier');
        $reseller = $this->createResellerUser();
        $order = $this->createOrder($reseller, OrderStatus::DISPATCHED, $courier, $service, 'TRK-DUP-1');

        $res = $this->actingAs($reseller)->post(route('order-follow-ups.store', $order->uuid), [
            'issue_type' => CourierTicketIssueType::MISSING_ORDER->value,
            'description' => 'Parcel has not arrived for 5 days.',
            'attachments' => [UploadedFile::fake()->image('proof.jpg')],
        ]);

        $ticket = CourierTicket::query()->where('order_id', $order->id)->first();
        $this->assertNotNull($ticket);
        $res->assertRedirect(route('order-follow-ups.show', $ticket->uuid));
        $this->assertSame(CourierTicketStatus::OPEN, $ticket->status);
        $this->assertSame('TRK-DUP-1', $ticket->tracking_number);
        $this->assertCount(1, $ticket->initialAttachments);

        // Duplicate active ticket for SAME issue type is blocked
        $this->actingAs($reseller)
            ->post(route('order-follow-ups.store', $order->uuid), [
                'issue_type' => CourierTicketIssueType::MISSING_ORDER->value,
            ])
            ->assertSessionHasErrors('issue_type');

        // Different issue type on SAME order is allowed
        $this->actingAs($reseller)
            ->post(route('order-follow-ups.store', $order->uuid), [
                'issue_type' => CourierTicketIssueType::DAMAGED_ITEM->value,
            ])
            ->assertRedirect();

        $this->assertSame(2, CourierTicket::query()->where('order_id', $order->id)->count());
    }

    public function test_follow_up_image_attachment_rejects_files_larger_than_two_megabytes(): void
    {
        [$courier, $service] = $this->createCourierAndService('SizeTestCourier');
        $reseller = $this->createResellerUser();
        $order = $this->createOrder($reseller, OrderStatus::DISPATCHED, $courier, $service, 'TRK-SIZE-1');

        $this->actingAs($reseller)
            ->from(route('order-follow-ups.create', $order->uuid))
            ->post(route('order-follow-ups.store', $order->uuid), [
                'issue_type' => CourierTicketIssueType::MISSING_ORDER->value,
                'description' => 'Parcel has not arrived for 5 days.',
                'attachments' => [UploadedFile::fake()->image('proof.jpg')->size(2049)],
            ])
            ->assertRedirect(route('order-follow-ups.create', $order->uuid))
            ->assertSessionHasErrors('attachments.0');
    }

    public function test_reseller_can_reopen_and_accept_resolution_and_other_company_is_blocked(): void
    {
        [$courier, $service] = $this->createCourierAndService('ConfirmCourier');
        $courierUser = $this->createCourierUser($service);
        $resellerA = $this->createResellerUser();
        $resellerB = $this->createResellerUser();
        $order = $this->createOrder($resellerA, OrderStatus::DISPATCHED, $courier, $service, 'TRK-CONF-1');

        /** @var CourierTicketService $ticketService */
        $ticketService = app(CourierTicketService::class);
        $ticket = $ticketService->createTicket(
            $resellerA,
            $order,
            CourierTicketIssueType::DAMAGED_ITEM,
            'Box crushed',
            [UploadedFile::fake()->image('box.png')],
        );

        $attachment = $ticket->initialAttachments()->firstOrFail();

        // Reseller B cannot view ticket or attachment
        $this->actingAs($resellerB)->get(route('order-follow-ups.show', $ticket->uuid))->assertForbidden();
        $this->actingAs($resellerB)->get(route('order-follow-ups.attachments.show', [$ticket->uuid, $attachment->uuid]))->assertForbidden();

        // Courier proposes resolution #1
        $ticketService->proposeResolution($courierUser, $ticket, 'Offered partial compensation.');

        // Reseller A reopens with mandatory reason
        $this->actingAs($resellerA)
            ->post(route('order-follow-ups.reopen', $ticket->uuid), [
                'reason' => 'Full replacement is required.',
            ])
            ->assertRedirect(route('order-follow-ups.show', $ticket->uuid));

        $this->assertSame(CourierTicketStatus::REOPENED, $ticket->fresh()->status);

        // Courier proposes resolution #2
        $ticketService->proposeResolution($courierUser, $ticket->fresh(), 'Full replacement approved.');

        // Reseller A accepts resolution
        $this->actingAs($resellerA)
            ->post(route('order-follow-ups.accept-resolution', $ticket->uuid), [
                'note' => 'Thank you.',
            ])
            ->assertRedirect(route('order-follow-ups.show', $ticket->uuid));

        $ticket->refresh();
        $this->assertSame(CourierTicketStatus::RESOLVED, $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertSame($resellerA->id, $ticket->resolved_by);
    }

    public function test_ongoing_orders_exposes_create_ticket_action_only_for_eligible_dispatched_orders_and_respects_existing_tickets(): void
    {
        [$courier, $service] = $this->createCourierAndService('OngoingCourier');
        $resellerA = $this->createResellerUser();
        $resellerB = $this->createResellerUser();

        $packingOrder = $this->createOrder($resellerA, OrderStatus::PACKING, $courier, $service, 'TRK-PACK-1');
        $dispatchedNoShipment = $this->createOrder($resellerA, OrderStatus::DISPATCHED, null, null);
        $eligibleOrder = $this->createOrder($resellerA, OrderStatus::DISPATCHED, $courier, $service, 'TRK-ELIG-1');
        $otherCompanyOrder = $this->createOrder($resellerB, OrderStatus::DISPATCHED, $courier, $service, 'TRK-OTH-1');

        $response = $this->actingAs($resellerA)->get(route('orders.index'));
        $response->assertOk();
        $response->assertSee('order-view-btn', false);
        $response->assertSee('order-create-ticket-btn', false);
        $response->assertSee('Create Courier Ticket', false);

        $workspaceOrders = $response->viewData('workspaceOrders');
        $rowsByNumber = collect($workspaceOrders['orders'])->keyBy('order_number');

        // Eligible dispatched order has create_ticket_url and existing detail_url
        $eligibleRow = $rowsByNumber->get($eligibleOrder->order_number);
        $this->assertNotNull($eligibleRow);
        $this->assertTrue($eligibleRow['can_create_ticket']);
        $this->assertSame(route('order-follow-ups.create', ['order' => $eligibleOrder->uuid]), $eligibleRow['create_ticket_url']);
        $this->assertSame(route('orders.show', ['order' => $eligibleOrder->uuid]), $eligibleRow['detail_url']);
        $this->assertNull($eligibleRow['view_ticket_url']);

        // Ineligible orders (PACKING, DISPATCHED without shipment) do NOT expose create_ticket_url
        $packingRow = $rowsByNumber->get($packingOrder->order_number);
        $this->assertNotNull($packingRow);
        $this->assertFalse($packingRow['can_create_ticket']);
        $this->assertNull($packingRow['create_ticket_url']);
        $this->assertSame(route('orders.show', ['order' => $packingOrder->uuid]), $packingRow['detail_url']);

        $noShipmentRow = $rowsByNumber->get($dispatchedNoShipment->order_number);
        $this->assertNotNull($noShipmentRow);
        $this->assertFalse($noShipmentRow['can_create_ticket']);
        $this->assertNull($noShipmentRow['create_ticket_url']);

        // Other company's order is not listed and URL tampering returns 403
        $this->assertNull($rowsByNumber->get($otherCompanyOrder->order_number));
        $this->actingAs($resellerA)
            ->get(route('order-follow-ups.create', ['order' => $otherCompanyOrder->uuid]))
            ->assertForbidden();

        // Clicking create_ticket_url opens creation form for the selected order
        $this->actingAs($resellerA)
            ->get($eligibleRow['create_ticket_url'])
            ->assertOk()
            ->assertSee($eligibleOrder->order_number)
            ->assertSee('TRK-ELIG-1');

        // After creating 1 active ticket: view_ticket_url links to that ticket, and create_ticket_url remains available for other issue types
        /** @var CourierTicketService $ticketService */
        $ticketService = app(CourierTicketService::class);
        $ticket1 = $ticketService->createTicket($resellerA, $eligibleOrder, CourierTicketIssueType::MISSING_ORDER, 'First issue');

        $afterOneRes = $this->actingAs($resellerA)->get(route('orders.index'));
        $rowAfterOne = collect($afterOneRes->viewData('workspaceOrders')['orders'])
            ->keyBy('order_number')
            ->get($eligibleOrder->order_number);

        $this->assertTrue($rowAfterOne['can_create_ticket']);
        $this->assertSame(route('order-follow-ups.create', ['order' => $eligibleOrder->uuid]), $rowAfterOne['create_ticket_url']);
        $this->assertSame(1, $rowAfterOne['active_ticket_count']);
        $this->assertSame($ticket1->reference, $rowAfterOne['active_ticket_reference']);
        $this->assertSame(route('order-follow-ups.show', ['ticket' => $ticket1->uuid]), $rowAfterOne['view_ticket_url']);

        // After all issue types have active tickets: create_ticket_url is hidden and view_ticket_url links to follow-ups search
        $ticketService->createTicket($resellerA, $eligibleOrder, CourierTicketIssueType::DAMAGED_ITEM, 'Second issue');
        $ticketService->createTicket($resellerA, $eligibleOrder, CourierTicketIssueType::WRONG_ITEM, 'Third issue');
        $ticketService->createTicket($resellerA, $eligibleOrder, CourierTicketIssueType::OTHER, 'Fourth issue');

        $afterAllRes = $this->actingAs($resellerA)->get(route('orders.index'));
        $rowAfterAll = collect($afterAllRes->viewData('workspaceOrders')['orders'])
            ->keyBy('order_number')
            ->get($eligibleOrder->order_number);

        $this->assertFalse($rowAfterAll['can_create_ticket']);
        $this->assertNull($rowAfterAll['create_ticket_url']);
        $this->assertSame(4, $rowAfterAll['active_ticket_count']);
        $this->assertSame(
            route('order-follow-ups.index', ['search' => $eligibleOrder->order_number]),
            $rowAfterAll['view_ticket_url']
        );
    }

    /**
     * @return array{0: Courier, 1: CourierService}
     */
    private function createCourierAndService(string $prefix): array
    {
        $code = strtoupper($prefix).'_'.strtoupper(Str::random(4));
        $courier = Courier::query()->create([
            'uuid' => (string) Str::uuid(),
            'code' => $code,
            'name' => $prefix.' Logistics',
            'is_active' => true,
        ]);

        $service = CourierService::query()->create([
            'uuid' => (string) Str::uuid(),
            'courier_id' => $courier->id,
            'code' => $code.'_STD',
            'name' => $prefix.' Standard',
            'is_active' => true,
        ]);

        return [$courier, $service];
    }

    private function createCourierUser(CourierService $service): User
    {
        $role = Role::query()
            ->where('slug', 'courier')
            ->whereHas('portal', fn ($q) => $q->where('code', PortalCode::ADMIN->value))
            ->firstOrFail();

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => null,
            'role_id' => $role->id,
            'email' => 'courier-'.Str::lower(Str::random(6)).'@feeder.local',
            'password' => Hash::make('CourierPass123!'),
            'user_type' => UserType::EMPLOYEE->value,
            'status' => UserStatus::ACTIVE->value,
            'is_master_reseller' => false,
        ]);

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => 'Courier',
            'last_name' => 'Agent',
        ]);

        CourierUserAssignment::query()->create([
            'user_id' => $user->id,
            'courier_service_id' => $service->id,
        ]);

        return $user->fresh(['role.portal', 'profile', 'courierAssignment']);
    }

    private function createResellerUser(): User
    {
        $portal = Portal::query()->where('code', PortalCode::RESELLER->value)->firstOrFail();
        $role = Role::query()->where('portal_id', $portal->id)->where('slug', 'owner')->firstOrFail();

        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Reseller Co '.Str::random(5),
            'phone' => '077'.random_int(1000000, 9999999),
            'status' => 'ACTIVE',
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'role_id' => $role->id,
            'email' => 'reseller-'.Str::lower(Str::random(6)).'@feeder.local',
            'password' => Hash::make('ResellerPass123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'is_master_reseller' => false,
        ]);

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => 'Reseller',
            'last_name' => 'Owner',
        ]);

        return $user->fresh(['company.portal', 'role.portal', 'profile']);
    }

    private function createOrder(
        User $reseller,
        OrderStatus $status,
        ?Courier $courier,
        ?CourierService $service,
        ?string $tracking = null,
    ): Order {
        $market = Market::query()->firstOrFail();
        $currency = Currency::query()->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $countryId = \Feeder\Core\Models\Country::query()->value('id') ?? 1;

        $order = Order::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-'.strtoupper(Str::random(8)),
            'source' => \Feeder\Core\Enums\OrderSource::MANUAL,
            'status' => $status,
            'market_id' => $market->id,
            'currency_id' => $currency->id,
            'market_code_snapshot' => $market->code ?? 'LK',
            'currency_code_snapshot' => $currency->code ?? 'LKR',
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $reseller->id,
            'customer_id' => $customer->id,
            'customer_name_snapshot' => 'Test Customer',
            'primary_phone_snapshot' => '0771234567',
            'primary_phone_country_id' => $countryId,
            'created_by' => $reseller->id,
        ]);

        if ($courier !== null && $service !== null) {
            $cityId = \Feeder\Core\Models\CourierCity::query()->value('id') ?? 1;

            Shipment::query()->create([
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'supplier_id' => $reseller->id,
                'courier_id' => $courier->id,
                'courier_service_id' => $service->id,
                'courier_city_id' => $cityId,
                'currency_id' => $currency->id,
                'tracking_number' => $tracking,
                'status' => ShipmentStatus::IN_TRANSIT,
                'booked_at' => now(),
                'booked_by' => $reseller->id,
            ]);
        }

        return $order->fresh('shipment');
    }
}
