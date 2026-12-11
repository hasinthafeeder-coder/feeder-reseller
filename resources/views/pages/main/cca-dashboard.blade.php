@extends('layout_main.app')

@php
    $agent = $dashboard['agent'] ?? [];
    $period = $dashboard['period'] ?? [];
    $workload = $dashboard['workload'] ?? [];
    $performance = $dashboard['performance'] ?? [];
    $pool = $dashboard['pool'] ?? [];
    $commission = $dashboard['commission'] ?? [];
    $permissions = $dashboard['permissions'] ?? [];
    $recentAssignments = $dashboard['recent_assignments'] ?? [];
    $recentActivities = $dashboard['recent_activities'] ?? [];
    $unreadNotifications = (int) ($unreadNotifications ?? 0);

    $canViewOrders = (bool) ($permissions['can_view_orders'] ?? false);
    $canCreateOrders = (bool) ($permissions['can_create_orders'] ?? false);
    $canViewNotifications = (bool) ($permissions['can_view_notifications'] ?? false);
    $ccaId = (int) ($agent['id'] ?? 0);

    $orderUrl = static function (array $params = []) use ($ccaId): string {
        return route('orders.index', array_merge([
            'workspace' => 'call-center',
            'tab' => 'assigned',
            'cca_id' => $ccaId,
        ], $params));
    };

    $poolUrl = route('orders.index', [
        'workspace' => 'call-center',
        'tab' => 'pool',
    ]);

    $statusBadgeClass = static function (?string $status): string {
        return match (strtoupper((string) $status)) {
            'PENDING' => 'cca-badge-pending',
            '1ST_ATTEMPT' => 'cca-badge-1st',
            '2ND_ATTEMPT' => 'cca-badge-2nd',
            '3RD_ATTEMPT' => 'cca-badge-3rd',
            'HOLD' => 'cca-badge-hold',
            'CONFIRMED' => 'cca-badge-confirmed',
            'DELIVERED' => 'cca-badge-delivered',
            'RETURNED' => 'cca-badge-returned',
            'CANCELLED' => 'cca-badge-cancelled',
            default => 'cca-badge-default',
        };
    };

    $kpiCards = [
        [
            'label' => 'Assigned Active Orders',
            'count' => (int) ($workload['total_active'] ?? 0),
            'icon' => 'ri-briefcase-4-line',
            'url' => $canViewOrders ? $orderUrl() : null,
            'accent' => false,
        ],
        [
            'label' => 'Pending Orders',
            'count' => (int) ($workload['pending'] ?? 0),
            'icon' => 'ri-time-line',
            'url' => $canViewOrders ? $orderUrl(['status' => 'PENDING']) : null,
            'accent' => false,
        ],
        [
            'label' => '1st Attempt',
            'count' => (int) ($workload['first_attempt'] ?? 0),
            'icon' => 'ri-phone-line',
            'url' => $canViewOrders ? $orderUrl(['status' => '1ST_ATTEMPT']) : null,
            'accent' => false,
        ],
        [
            'label' => '2nd Attempt',
            'count' => (int) ($workload['second_attempt'] ?? 0),
            'icon' => 'ri-phone-find-line',
            'url' => $canViewOrders ? $orderUrl(['status' => '2ND_ATTEMPT']) : null,
            'accent' => false,
        ],
        [
            'label' => '3rd Attempt',
            'count' => (int) ($workload['third_attempt'] ?? 0),
            'icon' => 'ri-phone-fill',
            'url' => $canViewOrders ? $orderUrl(['status' => '3RD_ATTEMPT']) : null,
            'accent' => false,
        ],
        [
            'label' => 'On Hold',
            'count' => (int) ($workload['hold'] ?? 0),
            'icon' => 'ri-pause-circle-line',
            'url' => $canViewOrders ? $orderUrl(['status' => 'HOLD']) : null,
            'accent' => false,
        ],
        [
            'label' => 'Confirmed Orders',
            'count' => (int) ($workload['confirmed'] ?? 0),
            'icon' => 'ri-check-double-line',
            'url' => $canViewOrders ? $orderUrl(['status' => 'CONFIRMED']) : null,
            'accent' => false,
        ],
        [
            'label' => 'Available Order Pool',
            'count' => (int) ($pool['available_count'] ?? 0),
            'icon' => 'ri-inbox-unarchive-line',
            'url' => $canViewOrders ? $poolUrl : null,
            'accent' => true,
        ],
    ];

    $breakdownRows = [
        ['label' => 'Pending', 'status' => 'PENDING', 'count' => (int) ($workload['pending'] ?? 0)],
        ['label' => '1st Attempt', 'status' => '1ST_ATTEMPT', 'count' => (int) ($workload['first_attempt'] ?? 0)],
        ['label' => '2nd Attempt', 'status' => '2ND_ATTEMPT', 'count' => (int) ($workload['second_attempt'] ?? 0)],
        ['label' => '3rd Attempt', 'status' => '3RD_ATTEMPT', 'count' => (int) ($workload['third_attempt'] ?? 0)],
        ['label' => 'Hold', 'status' => 'HOLD', 'count' => (int) ($workload['hold'] ?? 0)],
        ['label' => 'Confirmed', 'status' => 'CONFIRMED', 'count' => (int) ($workload['confirmed'] ?? 0)],
    ];

    $totalActive = (int) ($workload['total_active'] ?? 0);
    $confirmationRate = $performance['confirmation_rate'] ?? null;
    $confirmationRatePercent = $confirmationRate !== null ? max(0, min(100, (float) $confirmationRate)) : 0;
@endphp

@push('styles')
    <style>
        .cca-kpi-link {
            display: block;
            text-decoration: none;
            color: inherit;
            transition: background-color 0.15s ease;
        }
        .cca-kpi-link:hover {
            background-color: rgba(239, 73, 35, 0.03);
        }
        .cca-kpi-icon {
            width: 56px;
            height: 56px;
            color: #EF4923;
            background-color: rgba(239, 73, 35, 0.14);
        }
        .cca-kpi-icon.is-accent {
            color: #FDE5E0;
            background-color: #EF4923;
        }
        .cca-status-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 500;
            line-height: 1.2;
            white-space: nowrap;
        }
        .cca-badge-pending { background: rgba(239, 73, 35, 0.12); color: #ef4923; }
        .cca-badge-1st { background: #cfe2ff; color: #084298; }
        .cca-badge-2nd { background: #fff3cd; color: #664d03; }
        .cca-badge-3rd { background: rgba(239, 73, 35, 0.12); color: #c0391a; }
        .cca-badge-hold { background: #fff3cd; color: #664d03; }
        .cca-badge-confirmed { background: #cff4fc; color: #055160; }
        .cca-badge-delivered { background: #d1e7dd; color: #0f5132; }
        .cca-badge-returned { background: #fff3cd; color: #664d03; }
        .cca-badge-cancelled { background: #f8d7da; color: #842029; }
        .cca-badge-default { background: #e9ecef; color: #41464b; }
        .cca-finance-icon {
            width: 58px;
            height: 58px;
            background-color: #EF4923;
            color: #FFFFFF;
        }
    </style>
@endpush

@section('content')
    <div class="main-content-container overflow-hidden" id="ccaDashboardPage">
        {{-- Page Header & Breadcrumb (Matches Reseller Portal Standard) --}}
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 mt-1">
            <div>
                <h3 class="mb-1">Call Center Agent Dashboard</h3>
                <p class="fs-15 text-body mb-0">
                    Call Center Agent Workspace &middot; {{ $agent['name'] ?? 'Agent' }} ({{ $agent['company_name'] ?? 'Reseller Company' }}) &middot; {{ $period['label'] ?? '' }}
                </p>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                @if ($canViewOrders)
                    <a href="{{ $orderUrl() }}" class="btn btn-primary text-white d-inline-flex align-items-center gap-1">
                        <i class="ri-headphone-line fs-16"></i>
                        <span>Assigned Orders</span>
                    </a>
                @endif
                @if ($canCreateOrders)
                    <a href="{{ route('orders.create') }}" class="btn btn-light border d-inline-flex align-items-center gap-1">
                        <i class="ri-add-line fs-16"></i>
                        <span>Create Order</span>
                    </a>
                @endif
                @if ($canViewNotifications)
                    <a href="{{ route('notifications.index') }}" class="btn btn-light border d-inline-flex align-items-center gap-1">
                        <i class="ri-notification-3-line fs-16"></i>
                        <span>Notifications</span>
                        @if ($unreadNotifications > 0)
                            <span class="badge bg-danger rounded-pill ms-1">{{ $unreadNotifications }}</span>
                        @endif
                    </a>
                @endif
                <nav aria-label="breadcrumb" class="ms-md-2">
                    <ol class="breadcrumb align-items-center mb-0 lh-1">
                        <li class="breadcrumb-item">
                            <a href="{{ route('cca.dashboard') }}" class="d-flex align-items-center text-decoration-none">
                                <i class="ri-home-8-line fs-15 text-primary me-1"></i>
                                <span class="text-body fs-14 hover">Dashboard</span>
                            </a>
                        </li>
                        <li class="breadcrumb-item active" aria-current="page">
                            <span class="text-secondary">Call Center</span>
                        </li>
                    </ol>
                </nav>
            </div>
        </div>

        {{-- Active Pool-Claim Blocker Alert (Rendered Only When Active) --}}
        @if (! empty($pool['blocking_claim']))
            @php
                $claim = $pool['blocking_claim'];
            @endphp
            <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-3 rounded-10 mb-4" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="ri-error-warning-line fs-22"></i>
                    <div>
                        <div class="fw-semibold fs-14">Active Pool Claim Requires Status Update</div>
                        <div class="fs-13">
                            Order <strong>#{{ $claim['order_number'] }}</strong>
                            @if (! empty($claim['customer_name']))
                                ({{ $claim['customer_name'] }})
                            @endif
                            is currently <strong>{{ $claim['status_label'] }}</strong>. Update its status before claiming another order from the pool.
                        </div>
                    </div>
                </div>
                @if ($canViewOrders && ! empty($claim['uuid']))
                    <a href="{{ route('orders.show', $claim['uuid']) }}" class="btn btn-warning btn-sm fw-medium">
                        Open Claimed Order
                    </a>
                @endif
            </div>
        @endif

        {{-- Assigned Workload Overview (Matches Reseller & Supplier quick-view-bg Pattern) --}}
        <div class="row">
            <div class="col-12">
                <div class="card bg-white p-20 p-md-30 rounded-10 border-0 mb-4 position-relative z-1 quick-view-bg">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-20">
                        <div>
                            <h3 class="text-white fs-24 mb-1">My Call Center Workload</h3>
                            <p class="text-white text-opacity-75 fs-13 mb-0">
                                Current active orders assigned to your account and available company pool.
                            </p>
                        </div>
                        @if ($canViewOrders)
                            <a href="{{ $poolUrl }}" class="btn btn-light btn-sm fw-medium d-inline-flex align-items-center gap-1">
                                <i class="ri-inbox-unarchive-line fs-16"></i>
                                <span>Open Order Pool</span>
                            </a>
                        @endif
                    </div>

                    <div class="card bg-white rounded-10 border-0"
                        style="box-shadow: 0px 0px 10px 3px rgba(195, 195, 195, 0.35);">
                        <div class="row g-0">
                            @foreach ($kpiCards as $index => $kpi)
                                <div class="col-sm-6 col-xl-3 border-bottom border-end border-border-color-90">
                                    @if ($kpi['url'] !== null)
                                        <a href="{{ $kpi['url'] }}" class="cca-kpi-link h-100">
                                    @endif
                                    <div class="p-20 p-md-25 h-100">
                                        <div class="d-flex align-items-center justify-content-between gap-3">
                                            <div class="min-w-0">
                                                <h3 class="mb-2 lh-sm fs-14 text-body fw-medium text-truncate">{{ $kpi['label'] }}</h3>
                                                <h2 class="fs-26 fw-bold mb-0 lh-1 text-dark">{{ number_format($kpi['count']) }}</h2>
                                            </div>
                                            <div class="flex-shrink-0">
                                                <i class="{{ $kpi['icon'] }} d-flex justify-content-center align-items-center fs-26 rounded-1 cca-kpi-icon {{ $kpi['accent'] ? 'is-accent' : '' }}"></i>
                                            </div>
                                        </div>
                                    </div>
                                    @if ($kpi['url'] !== null)
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Current Month Performance & Order Status Breakdown --}}
        <div class="row">
            <div class="col-lg-7">
                <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div>
                            <h3 class="fs-18 mb-1">Current Month Performance</h3>
                            <p class="fs-13 text-body mb-0">Attributed from your recorded order status updates in {{ $period['label'] ?? '' }}.</p>
                        </div>
                        <span class="badge bg-light text-secondary border fs-12 fw-medium">{{ $period['label'] ?? '' }}</span>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="p-3 rounded-10 border h-100">
                                <span class="d-block fs-13 text-body mb-1">Confirmed</span>
                                <h2 class="fs-24 fw-bold text-success mb-0 lh-1">{{ number_format((int) ($performance['confirmed_orders'] ?? 0)) }}</h2>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-3 rounded-10 border h-100">
                                <span class="d-block fs-13 text-body mb-1">Cancelled</span>
                                <h2 class="fs-24 fw-bold text-danger mb-0 lh-1">{{ number_format((int) ($performance['cancelled_orders'] ?? 0)) }}</h2>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-3 rounded-10 border h-100">
                                <span class="d-block fs-13 text-body mb-1">Call Attempts</span>
                                <h2 class="fs-24 fw-bold text-dark mb-0 lh-1">{{ number_format((int) ($performance['attempt_actions'] ?? 0)) }}</h2>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-3 rounded-10 border h-100">
                                <span class="d-block fs-13 text-body mb-1">Orders Touched</span>
                                <h2 class="fs-24 fw-bold text-dark mb-0 lh-1">{{ number_format((int) ($performance['orders_touched'] ?? 0)) }}</h2>
                            </div>
                        </div>
                    </div>

                    {{-- Confirmation Rate Progress Bar (Matches Feeder theme-basic / Monthly Target Progress) --}}
                    <div class="p-20 rounded-10 theme-basic mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <span class="fs-14 text-white fw-medium">Confirmation Rate (Confirmed / Decided Orders)</span>
                            <span class="fs-18 fw-bold text-white">
                                {{ $confirmationRate !== null ? number_format((float) $confirmationRate, 1).'%' : 'N/A' }}
                            </span>
                        </div>
                        <div class="progress rounded-0 mb-2 sales-overview-progress" role="progressbar"
                            aria-label="Current month confirmation rate"
                            aria-valuenow="{{ $confirmationRatePercent }}"
                            aria-valuemin="0" aria-valuemax="100"
                            style="height: 8px; background-color: rgba(255, 255, 255, 0.28);">
                            <div class="progress-bar rounded-0 bg-white" style="width: {{ $confirmationRatePercent }}%;"></div>
                        </div>
                        <div class="d-flex justify-content-between flex-wrap gap-2 fs-13 text-white text-opacity-75">
                            <span>Delivered (Attributed): <strong class="text-white">{{ number_format((int) ($performance['delivered_orders'] ?? 0)) }}</strong></span>
                            <span>Returned (Attributed): <strong class="text-white">{{ number_format((int) ($performance['returned_orders'] ?? 0)) }}</strong></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div>
                            <h3 class="fs-18 mb-1">Order Status Breakdown</h3>
                            <p class="fs-13 text-body mb-0">Active assigned orders by status.</p>
                        </div>
                        <span class="badge bg-light text-secondary border fs-12 fw-medium">
                            Total: {{ number_format($totalActive) }}
                        </span>
                    </div>

                    <div class="d-flex flex-column gap-3">
                        @foreach ($breakdownRows as $row)
                            @php
                                $pct = $totalActive > 0 ? round(($row['count'] / $totalActive) * 100, 1) : 0;
                            @endphp
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($canViewOrders)
                                            <a href="{{ $orderUrl(['status' => $row['status']]) }}" class="text-decoration-none">
                                                <span class="cca-status-badge {{ $statusBadgeClass($row['status']) }}">{{ $row['label'] }}</span>
                                            </a>
                                        @else
                                            <span class="cca-status-badge {{ $statusBadgeClass($row['status']) }}">{{ $row['label'] }}</span>
                                        @endif
                                    </div>
                                    <span class="fs-14 fw-medium text-dark">
                                        {{ number_format($row['count']) }}
                                        <span class="fs-12 text-secondary">({{ $pct }}%)</span>
                                    </span>
                                </div>
                                <div class="progress rounded-0" style="height: 6px; background-color: #f1f5f9;">
                                    <div class="progress-bar rounded-0" role="progressbar"
                                        style="width: {{ $pct }}%; background-color: #EF4923;"
                                        aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- Commission & Earnings Section (Matches Reseller Financial Summary Card Pattern) --}}
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h4 class="fs-16 mb-0">Commission &amp; Earnings</h4>
                <p class="fs-13 text-body mb-0">Commission becomes eligible only after courier delivery confirmation and reseller approval.</p>
            </div>
            <span class="badge bg-light text-secondary border fs-12 fw-medium">
                {{ $commission['status_message'] ?? 'Commission tracking not yet enabled' }}
            </span>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-12 col-md-6 col-xxl-3">
                <article class="card bg-white p-20 rounded-10 border border-white h-100 d-flex flex-column justify-content-between">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div class="flex-grow-1 min-w-0">
                            <h3 class="fs-15 mb-2 text-body fw-medium">Configured Per-Order Rate</h3>
                            @if ($commission['configured_rate'] !== null)
                                <h2 class="fs-26 fw-medium mb-1 lh-1 text-dark">{{ $commission['configured_rate'] }}</h2>
                            @else
                                <span class="badge bg-light text-secondary border fs-12 fw-medium">Not configured</span>
                            @endif
                        </div>
                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0 cca-finance-icon" aria-hidden="true">
                            <i class="material-symbols-outlined fs-28">payments</i>
                        </div>
                    </div>
                    <p class="mb-0 fs-13 text-body mt-3">
                        @if ($commission['configured_rate'] !== null)
                            Configured rate only &mdash; not an earnings balance.
                        @else
                            Contact your reseller owner to configure a per-order rate.
                        @endif
                    </p>
                </article>
            </div>

            <div class="col-12 col-md-6 col-xxl-3">
                <article class="card bg-white p-20 rounded-10 border border-white h-100 d-flex flex-column justify-content-between"
                    title="Commission tracking has not been enabled yet.">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div class="flex-grow-1 min-w-0">
                            <h3 class="fs-15 mb-2 text-body fw-medium">Pending Earnings</h3>
                            <span class="badge bg-light text-secondary border fs-12 fw-medium">Not available yet</span>
                        </div>
                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0 cca-finance-icon" aria-hidden="true">
                            <i class="material-symbols-outlined fs-28">pending_actions</i>
                        </div>
                    </div>
                    <p class="mb-0 fs-13 text-body mt-3">Commission tracking is not yet enabled.</p>
                </article>
            </div>

            <div class="col-12 col-md-6 col-xxl-3">
                <article class="card bg-white p-20 rounded-10 border border-white h-100 d-flex flex-column justify-content-between"
                    title="Commission tracking has not been enabled yet.">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div class="flex-grow-1 min-w-0">
                            <h3 class="fs-15 mb-2 text-body fw-medium">Approved &amp; Paid Earnings</h3>
                            <span class="badge bg-light text-secondary border fs-12 fw-medium">Not available yet</span>
                        </div>
                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0 cca-finance-icon" aria-hidden="true">
                            <i class="material-symbols-outlined fs-28">paid</i>
                        </div>
                    </div>
                    <p class="mb-0 fs-13 text-body mt-3">Commission tracking is not yet enabled.</p>
                </article>
            </div>

            <div class="col-12 col-md-6 col-xxl-3">
                <article class="card bg-white p-20 rounded-10 border border-white h-100 d-flex flex-column justify-content-between"
                    title="Commission tracking has not been enabled yet.">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div class="flex-grow-1 min-w-0">
                            <h3 class="fs-15 mb-2 text-body fw-medium">Commission History</h3>
                            <span class="badge bg-light text-secondary border fs-12 fw-medium">Not available yet</span>
                        </div>
                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0 cca-finance-icon" aria-hidden="true">
                            <i class="material-symbols-outlined fs-28">receipt_long</i>
                        </div>
                    </div>
                    <p class="mb-0 fs-13 text-body mt-3">Commission tracking is not yet enabled.</p>
                </article>
            </div>
        </div>

        {{-- Recent Assignments & Recent Order Activity Tables --}}
        <div class="row">
            <div class="col-lg-6">
                <div class="card bg-white rounded-10 border border-white mb-4">
                    <div class="p-20 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h4 class="fs-16 mb-0">Recent Assignments</h4>
                            <p class="fs-13 text-body mb-0">Latest orders assigned to your account.</p>
                        </div>
                        @if ($canViewOrders)
                            <a href="{{ $orderUrl() }}" class="btn btn-light border btn-sm">View All</a>
                        @endif
                    </div>

                    @if (empty($recentAssignments))
                        <div class="p-20 text-center">
                            <i class="ri-inbox-line fs-28 text-secondary d-block mb-2"></i>
                            <p class="fs-14 text-body mb-0">No recent order assignments recorded for your account.</p>
                        </div>
                    @else
                        <div class="default-table-area mx-minus-1">
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col" class="fw-medium">Order</th>
                                            <th scope="col" class="fw-medium">Status</th>
                                            <th scope="col" class="fw-medium">Origin</th>
                                            <th scope="col" class="fw-medium text-end">Assigned</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($recentAssignments as $item)
                                            <tr>
                                                <td>
                                                    @if ($canViewOrders && ! empty($item['order_uuid']))
                                                        <a href="{{ route('orders.show', $item['order_uuid']) }}" class="fw-medium text-decoration-none text-dark hover">
                                                            #{{ $item['order_number'] }}
                                                        </a>
                                                    @else
                                                        <span class="fw-medium">#{{ $item['order_number'] }}</span>
                                                    @endif
                                                    <div class="fs-12 text-secondary">{{ $item['customer_name'] }}</div>
                                                </td>
                                                <td>
                                                    <span class="cca-status-badge {{ $statusBadgeClass($item['status'] ?? null) }}">
                                                        {{ $item['status_label'] }}
                                                    </span>
                                                </td>
                                                <td class="fs-13 text-body text-capitalize">{{ str_replace('_', ' ', (string) $item['origin']) }}</td>
                                                <td class="fs-12 text-secondary text-end">{{ $item['assigned_at_human'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card bg-white rounded-10 border border-white mb-4">
                    <div class="p-20 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h4 class="fs-16 mb-0">Recent Activity</h4>
                            <p class="fs-13 text-body mb-0">Latest order status transitions recorded by you.</p>
                        </div>
                        <span class="badge bg-light text-secondary border fs-12 fw-medium">Status History</span>
                    </div>

                    @if (empty($recentActivities))
                        <div class="p-20 text-center">
                            <i class="ri-history-line fs-28 text-secondary d-block mb-2"></i>
                            <p class="fs-14 text-body mb-0">No recent order activity recorded by your account.</p>
                        </div>
                    @else
                        <div class="default-table-area mx-minus-1">
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col" class="fw-medium">Order</th>
                                            <th scope="col" class="fw-medium">Transition</th>
                                            <th scope="col" class="fw-medium text-end">When</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($recentActivities as $act)
                                            <tr>
                                                <td>
                                                    @if ($canViewOrders && ! empty($act['order_uuid']))
                                                        <a href="{{ route('orders.show', $act['order_uuid']) }}" class="fw-medium text-decoration-none text-dark hover">
                                                            #{{ $act['order_number'] }}
                                                        </a>
                                                    @else
                                                        <span class="fw-medium">#{{ $act['order_number'] }}</span>
                                                    @endif
                                                    <div class="fs-12 text-secondary">{{ $act['customer_name'] }}</div>
                                                </td>
                                                <td>
                                                    <span class="fs-12 text-secondary">{{ $act['from_label'] }}</span>
                                                    <i class="ri-arrow-right-line mx-1 text-secondary"></i>
                                                    <span class="cca-status-badge {{ $statusBadgeClass($act['to_status'] ?? null) }}">
                                                        {{ $act['to_label'] }}
                                                    </span>
                                                </td>
                                                <td class="fs-12 text-secondary text-end">{{ $act['created_at_human'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
