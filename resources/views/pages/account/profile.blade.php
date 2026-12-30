@extends('layout_main.app')

@php
    $profile = $profile ?? [];
    $company = $company ?? [];
    $markets = $markets ?? ['home_country' => 'N/A', 'allowed_markets' => 'N/A'];
    $referral = $referral ?? ['visible' => false];
    $isCallCenterAgent = (bool) ($isCallCenterAgent ?? false);
    $ccaStatistics = is_array($ccaStatistics ?? null) ? $ccaStatistics : null;
    $resellerStatistics = is_array($resellerStatistics ?? null) ? $resellerStatistics : null;
    $orders = is_array($resellerStatistics['orders'] ?? null) ? $resellerStatistics['orders'] : [];
    $callCenter = is_array($resellerStatistics['call_center'] ?? null) ? $resellerStatistics['call_center'] : [];
    $team = is_array($resellerStatistics['team'] ?? null) ? $resellerStatistics['team'] : [];
    $sales = is_array($resellerStatistics['sales'] ?? null) ? $resellerStatistics['sales'] : [];
    $workload = is_array($ccaStatistics['workload'] ?? null) ? $ccaStatistics['workload'] : [];
    $performance = is_array($ccaStatistics['performance'] ?? null) ? $ccaStatistics['performance'] : [];
@endphp

@section('content')
    <div class="main-content-container overflow-hidden" id="resellerMyProfilePage">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 mt-1">
            <div>
                <h3 class="mb-1">My Profile</h3>
                <p class="fs-15 text-body mb-0">Account details and live statistics for your reseller portal account.</p>
            </div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb align-items-center mb-0 lh-1">
                    <li class="breadcrumb-item">
                        <a href="{{ route('dashboard') }}" class="d-flex align-items-center text-decoration-none">
                            <i class="ri-home-8-line fs-15 text-primary me-1"></i>
                            <span class="text-body fs-14 hover">Dashboard</span>
                        </a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">
                        <span class="text-secondary">My Profile</span>
                    </li>
                </ol>
            </nav>
        </div>

        <div class="row">
            <div class="col-xxl-4">
                <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                    <h3 class="mb-20">Profile Information</h3>
                    <div class="d-flex align-items-center mb-3">
                        <div class="flex-shrink-0">
                            <img src="{{ $profile['photo_url'] ?? asset('assets/images/profile.jpg') }}"
                                class="rounded-circle border border-3 reseller-profile-photo"
                                alt="{{ $profile['full_name'] ?? 'Profile' }}">
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="fs-18 mb-1">{{ $profile['full_name'] ?? 'N/A' }}</h3>
                            <span class="fs-16 me-2">{{ $profile['phone'] ?? 'N/A' }}</span>
                            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                                <span class="badge bg-primary-subtle text-primary border border-primary border-opacity-10">
                                    {{ $profile['role_label'] ?? 'Reseller' }}
                                </span>
                                <span class="{{ $profile['status_class'] ?? 'text-secondary bg-secondary' }} bg-opacity-10 fs-15 fw-normal d-inline-block default-badge">
                                    {{ $profile['status_label'] ?? 'N/A' }}
                                </span>
                            </div>
                        </div>
                    </div>
                    <hr class="my-3">
                    <ul class="p-0 mb-0 list-unstyled last-child-none">
                        <li class="mb-10 fs-16 d-flex justify-content-between gap-2">Email:
                            <span class="text-secondary text-end">{{ $profile['email'] ?? 'N/A' }}</span>
                        </li>
                        <li class="mb-10 fs-16 d-flex justify-content-between gap-2">NIC:
                            <span class="text-secondary text-end">{{ $profile['nic'] ?? 'N/A' }}</span>
                        </li>
                        <li class="mb-10 fs-16 d-flex justify-content-between gap-2">Address:
                            <span class="text-secondary text-end">{{ $profile['address'] ?? 'N/A' }}</span>
                        </li>
                        <li class="mb-0 fs-16 d-flex justify-content-between gap-2">Join Date:
                            <span class="text-secondary text-end">{{ $profile['joined_label'] ?? 'N/A' }}</span>
                        </li>
                    </ul>
                </div>

                <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                    <h3 class="mb-20">Company Information</h3>
                    <div class="d-flex align-items-center mb-3">
                        <div class="flex-shrink-0">
                            <img src="{{ $company['logo_url'] ?? asset('assets/images/profile.jpg') }}"
                                class="rounded-circle border border-3 reseller-profile-photo"
                                alt="{{ $company['name'] ?? 'Company' }} logo">
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="fs-18 mb-1">{{ $company['name'] ?? 'N/A' }}</h3>
                            <span class="fs-16 me-2">{{ $company['phone'] ?? 'N/A' }}</span>
                            <span class="{{ $company['status_class'] ?? 'text-secondary bg-secondary' }} bg-opacity-10 mt-2 fs-15 fw-normal d-inline-block default-badge">
                                {{ $company['status_label'] ?? 'N/A' }}
                            </span>
                        </div>
                    </div>
                    <hr class="my-3">
                    <ul class="p-0 mb-0 list-unstyled last-child-none">
                        <li class="mb-10 fs-16 d-flex justify-content-between gap-2">Email:
                            <span class="text-secondary text-end">{{ $company['email'] ?? 'N/A' }}</span>
                        </li>
                        <li class="mb-10 fs-16 d-flex justify-content-between gap-2">Address:
                            <span class="text-secondary text-end">{{ $company['address'] ?? 'N/A' }}</span>
                        </li>
                        <li class="mb-10 fs-16 d-flex justify-content-between gap-2">BR:
                            <span class="text-secondary text-end">{{ $company['registration_number'] ?? 'N/A' }}</span>
                        </li>
                        <li class="mb-0 fs-16 d-flex justify-content-between gap-2">Classification:
                            <span class="text-secondary text-end">{{ $company['classification_label'] ?? 'N/A' }}</span>
                        </li>
                    </ul>
                </div>

                <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                    <h3 class="mb-20">Market & Country</h3>
                    <ul class="p-0 mb-0 list-unstyled last-child-none">
                        <li class="mb-10 fs-16 d-flex justify-content-between gap-2">
                            <span>Home Country</span>
                            <span class="text-secondary text-end">{{ $markets['home_country'] ?? 'N/A' }}</span>
                        </li>
                        <li class="mb-0 fs-16 d-flex justify-content-between gap-2">
                            <span>Allowed Markets</span>
                            <span class="text-secondary text-end">{{ $markets['allowed_markets'] ?? 'N/A' }}</span>
                        </li>
                    </ul>
                </div>

                @if (! empty($referral['visible']))
                    <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                        <h3 class="mb-20">Referral</h3>
                        <ul class="p-0 mb-0 list-unstyled last-child-none">
                            <li class="mb-10 fs-16 d-flex justify-content-between gap-2">Code:
                                <span class="text-secondary text-end">{{ $referral['code'] ?? 'N/A' }}</span>
                            </li>
                            <li class="mb-10 fs-16 d-flex justify-content-between gap-2">Status:
                                <span class="{{ $referral['status_class'] ?? 'text-secondary bg-secondary' }} bg-opacity-10 fs-15 fw-normal d-inline-block default-badge">
                                    {{ $referral['status_label'] ?? 'N/A' }}
                                </span>
                            </li>
                            <li class="mb-0 fs-16">
                                <span class="d-block mb-2">Referral link</span>
                                @if (! empty($referral['link']))
                                    <a href="{{ $referral['link'] }}" class="text-primary text-break">{{ $referral['link'] }}</a>
                                @else
                                    <span class="text-secondary">N/A</span>
                                @endif
                            </li>
                        </ul>
                    </div>
                @endif
            </div>

            <div class="col-xxl-8">
                @if ($isCallCenterAgent)
                    <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                        <h3 class="mb-1">Call Center Statistics</h3>
                        <p class="fs-14 text-body mb-20">
                            Workload and performance for your assigned call center work{{ ! empty($ccaStatistics['period_label']) ? ' in '.$ccaStatistics['period_label'] : '' }}.
                        </p>
                        @if ($ccaStatistics === null)
                            <p class="fs-15 text-body mb-0">Call center statistics are not available for this account.</p>
                        @else
                            <div class="row g-3 mb-4">
                                @foreach ([
                                    ['label' => 'Active workload', 'value' => $workload['total_active'] ?? 0],
                                    ['label' => 'Pending', 'value' => $workload['pending'] ?? 0],
                                    ['label' => 'First attempt', 'value' => $workload['first_attempt'] ?? 0],
                                    ['label' => 'Second attempt', 'value' => $workload['second_attempt'] ?? 0],
                                    ['label' => 'Third attempt', 'value' => $workload['third_attempt'] ?? 0],
                                    ['label' => 'Hold', 'value' => $workload['hold'] ?? 0],
                                    ['label' => 'Confirmed', 'value' => $workload['confirmed'] ?? 0],
                                    ['label' => 'Pool available', 'value' => $ccaStatistics['pool_available_count'] ?? 0],
                                ] as $stat)
                                    <div class="col-6 col-md-3">
                                        <div class="reseller-profile-stat">
                                            <span class="fs-13 text-body d-block mb-1">{{ $stat['label'] }}</span>
                                            <h2 class="fs-24 fw-bold mb-0 lh-1">{{ number_format((int) $stat['value']) }}</h2>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <h4 class="fs-16 mb-3">Current month performance</h4>
                            <div class="row g-3">
                                @foreach ([
                                    ['label' => 'Confirmed', 'value' => $performance['confirmed_orders'] ?? 0, 'class' => 'text-success'],
                                    ['label' => 'Cancelled', 'value' => $performance['cancelled_orders'] ?? 0, 'class' => 'text-danger'],
                                    ['label' => 'Delivered', 'value' => $performance['delivered_orders'] ?? 0, 'class' => 'text-success'],
                                    ['label' => 'Returned', 'value' => $performance['returned_orders'] ?? 0, 'class' => 'text-warning'],
                                    ['label' => 'Orders touched', 'value' => $performance['orders_touched'] ?? 0, 'class' => ''],
                                    ['label' => 'Attempt actions', 'value' => $performance['attempt_actions'] ?? 0, 'class' => ''],
                                ] as $stat)
                                    <div class="col-6 col-md-4">
                                        <div class="reseller-profile-stat">
                                            <span class="fs-13 text-body d-block mb-1">{{ $stat['label'] }}</span>
                                            <h2 class="fs-24 fw-bold mb-0 lh-1 {{ $stat['class'] }}">{{ number_format((int) $stat['value']) }}</h2>
                                        </div>
                                    </div>
                                @endforeach
                                <div class="col-6 col-md-4">
                                    <div class="reseller-profile-stat">
                                        <span class="fs-13 text-body d-block mb-1">Confirmation rate</span>
                                        <h2 class="fs-24 fw-bold mb-0 lh-1 text-info">
                                            {{ isset($performance['confirmation_rate']) && $performance['confirmation_rate'] !== null
                                                ? number_format((float) $performance['confirmation_rate'], 1).'%'
                                                : '—' }}
                                        </h2>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4">
                                    <div class="reseller-profile-stat">
                                        <span class="fs-13 text-body d-block mb-1">Commission / order</span>
                                        <h2 class="fs-24 fw-bold mb-0 lh-1">
                                            {{ filled($ccaStatistics['commission_rate'] ?? null) ? 'LKR '.$ccaStatistics['commission_rate'] : '—' }}
                                        </h2>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                        <h3 class="mb-1">Orders Overview</h3>
                        <p class="fs-14 text-body mb-20">Current order workflow counts for your company.</p>
                        <div class="row g-3">
                            @foreach ([
                                ['label' => 'Call Center', 'value' => $orders['call_center'] ?? 0],
                                ['label' => 'Confirmed', 'value' => $orders['confirmed'] ?? 0],
                                ['label' => 'Printing', 'value' => $orders['printing'] ?? 0],
                                ['label' => 'Packaging', 'value' => $orders['packaging'] ?? 0],
                                ['label' => 'Dispatch', 'value' => $orders['dispatch'] ?? 0],
                                ['label' => 'Out of Stock', 'value' => $orders['out_of_stock'] ?? 0],
                            ] as $stat)
                                <div class="col-6 col-md-4">
                                    <div class="reseller-profile-stat">
                                        <span class="fs-13 text-body d-block mb-1">{{ $stat['label'] }}</span>
                                        <h2 class="fs-24 fw-bold mb-0 lh-1">{{ number_format((int) $stat['value']) }}</h2>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                        <h3 class="mb-1">Call Center Overview</h3>
                        <p class="fs-14 text-body mb-20">Company-wide call center order counts.</p>
                        <div class="row g-3">
                            @foreach ([
                                ['label' => 'Pending', 'value' => $callCenter['pending'] ?? 0],
                                ['label' => 'Confirm', 'value' => $callCenter['confirm'] ?? 0],
                                ['label' => 'First Attempt', 'value' => $callCenter['first_attempt'] ?? 0],
                                ['label' => 'Second Attempt', 'value' => $callCenter['second_attempt'] ?? 0],
                                ['label' => 'Cancel', 'value' => $callCenter['cancel'] ?? 0],
                                ['label' => 'Hold', 'value' => $callCenter['hold'] ?? 0],
                            ] as $stat)
                                <div class="col-6 col-md-4">
                                    <div class="reseller-profile-stat">
                                        <span class="fs-13 text-body d-block mb-1">{{ $stat['label'] }}</span>
                                        <h2 class="fs-24 fw-bold mb-0 lh-1">{{ number_format((int) $stat['value']) }}</h2>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                        <h3 class="mb-1">Team & Sales</h3>
                        <p class="fs-14 text-body mb-20">Direct team membership and Sri Lanka sales totals used on the dashboard.</p>
                        <div class="row g-3">
                            <div class="col-6 col-md-4">
                                <div class="reseller-profile-stat">
                                    <span class="fs-13 text-body d-block mb-1">Team Members</span>
                                    <h2 class="fs-24 fw-bold mb-0 lh-1">{{ number_format((int) ($team['team_members'] ?? 0)) }}</h2>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="reseller-profile-stat">
                                    <span class="fs-13 text-body d-block mb-1">Active Members</span>
                                    <h2 class="fs-24 fw-bold mb-0 lh-1 text-success">{{ number_format((int) ($team['active_members'] ?? 0)) }}</h2>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="reseller-profile-stat">
                                    <span class="fs-13 text-body d-block mb-1">Inactive Members</span>
                                    <h2 class="fs-24 fw-bold mb-0 lh-1">{{ number_format((int) ($team['inactive_members'] ?? 0)) }}</h2>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="reseller-profile-stat">
                                    <span class="fs-13 text-body d-block mb-1">COD</span>
                                    <h2 class="fs-20 fw-bold mb-0 lh-1">{{ $sales['cod'] ?? 'Unavailable' }}</h2>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="reseller-profile-stat">
                                    <span class="fs-13 text-body d-block mb-1">Company Earnings</span>
                                    <h2 class="fs-20 fw-bold mb-0 lh-1">{{ $sales['company_earnings'] ?? 'Unavailable' }}</h2>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="reseller-profile-stat">
                                    <span class="fs-13 text-body d-block mb-1">New products (30 days)</span>
                                    <h2 class="fs-24 fw-bold mb-0 lh-1">{{ number_format((int) ($resellerStatistics['product_arrivals'] ?? 0)) }}</h2>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if (! empty($resellerStatistics['show_finance']))
                        <div class="mb-2">
                            <h3 class="mb-1">Financial Overview</h3>
                            <p class="fs-14 text-body mb-3">Lifetime settlement totals for each active market. LKR and MYR stay separate.</p>
                        </div>
                        @include('pages.finance.partials.market-summary', [
                            'overviewMarkets' => $resellerStatistics['overviewMarkets'] ?? collect(),
                            'overviewMarketsUnavailable' => $resellerStatistics['overviewMarketsUnavailable'] ?? false,
                            'marketSummaries' => $resellerStatistics['marketSummaries'] ?? [],
                            'cards' => [
                                [
                                    'id' => 'profile-total-earnings-card',
                                    'amount_key' => 'total_earnings',
                                    'title' => 'Total earnings',
                                    'icon' => 'payments',
                                    'caption' => 'Stored gross earnings total for this market.',
                                    'foot' => 'Your account',
                                ],
                                [
                                    'id' => 'profile-total-deductions-card',
                                    'amount_key' => 'total_deductions',
                                    'title' => 'Total deductions',
                                    'icon' => 'receipt_long',
                                    'caption' => 'Stored debt deductions plus applied transfer fees for this market.',
                                    'foot' => 'By currency',
                                ],
                                [
                                    'id' => 'profile-total-paid-card',
                                    'amount_key' => 'total_paid',
                                    'title' => 'Total paid',
                                    'icon' => 'paid',
                                    'caption' => 'Stored amount paid. An invoice offset is not cash.',
                                    'foot' => 'Cash payments only',
                                ],
                                [
                                    'id' => 'profile-outstanding-card',
                                    'amount_key' => 'outstanding',
                                    'title' => 'Outstanding balance',
                                    'icon' => 'account_balance',
                                    'caption' => 'Stored outstanding balance for this market.',
                                    'foot' => 'By currency',
                                ],
                            ],
                        ])
                    @endif
                @endif
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        #resellerMyProfilePage .reseller-profile-photo {
            width: 75px;
            height: 75px;
            object-fit: cover;
        }

        #resellerMyProfilePage .reseller-profile-stat {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 16px;
            height: 100%;
            background: #fff;
        }

        [data-theme="dark"] #resellerMyProfilePage .reseller-profile-stat,
        [data-bs-theme="dark"] #resellerMyProfilePage .reseller-profile-stat {
            border-color: rgba(255, 255, 255, 0.12);
            background: #131920;
        }

        [data-theme="dark"] #resellerMyProfilePage .reseller-profile-stat h2,
        [data-bs-theme="dark"] #resellerMyProfilePage .reseller-profile-stat h2 {
            color: #f8fafc;
        }

        [data-theme="dark"] #resellerMyProfilePage .finance-today-card h3,
        [data-bs-theme="dark"] #resellerMyProfilePage .finance-today-card h3,
        [data-theme="dark"] #resellerMyProfilePage .finance-today-card .text-body,
        [data-bs-theme="dark"] #resellerMyProfilePage .finance-today-card .text-body {
            color: #e2e8f0;
        }
    </style>
@endpush
