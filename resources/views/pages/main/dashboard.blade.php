@extends('layout_main.app')

@php
    $dashboardBanners = $dashboardBanners ?? ($notificationBanners ?? collect());
    $newArrivals = $newArrivals ?? null;
@endphp

@section('content')
    <div class="main-content-container overflow-hidden">
        <div id="resellerDashboardBannerMount">
            @if ($dashboardBanners->isNotEmpty())
                <div class="row">
                    <div class="col-12">
                        <div id="resellerNotificationBannerCarousel" class="carousel slide mb-4 position-relative"
                            data-bs-touch="false" data-bs-ride="carousel">
                            <a href="javascript:void(0);"
                                class="position-absolute top-0 end-0 d-inline-flex align-items-center justify-content-center rounded-circle text-white text-decoration-none"
                                style="width: 30px; height: 30px; background-color: #EF4923; margin: 12px; z-index: 3;"
                                aria-label="Close banner"
                                onclick="document.getElementById('resellerNotificationBannerCarousel')?.remove();">
                                <i class="material-symbols-outlined fs-24"
                                    style="font-variation-settings: 'FILL' 1, 'wght' 700, 'GRAD' 0, 'opsz' 24;">close</i>
                            </a>
                            <div class="carousel-inner rounded-10">
                                @foreach ($dashboardBanners as $index => $slide)
                                    @php
                                        $bannerUuid = $slide['banner_file_uuid'] ?? null;
                                        $bannerUrl = $slide['url'] ?? '#';
                                        $bannerTitle = $slide['title'] ?? 'Banner';
                                    @endphp
                                    @continue(! $bannerUuid)
                                    <div class="carousel-item {{ $index === 0 ? 'active' : '' }}" style="height: 170px;">
                                        <a href="{{ $bannerUrl }}"
                                            class="d-block h-100 text-decoration-none"
                                            aria-label="Open {{ $bannerTitle }}">
                                            <img src="{{ route('files.view', $bannerUuid) }}"
                                                class="d-block w-100 h-100 rounded-10"
                                                style="object-fit: cover;"
                                                alt="{{ $bannerTitle }}" />
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                            @if ($dashboardBanners->count() > 1)
                                <button class="carousel-control-prev" type="button"
                                    data-bs-target="#resellerNotificationBannerCarousel" data-bs-slide="prev"
                                    style="background: transparent; opacity: 1; width: 72px;">
                                    <span class="d-flex align-items-center justify-content-center text-white" aria-hidden="true">
                                        <i class="material-symbols-outlined fs-40"
                                            style="font-variation-settings: 'FILL' 1, 'wght' 700, 'GRAD' 0, 'opsz' 48;">chevron_left</i>
                                    </span>
                                    <span class="visually-hidden">Previous</span>
                                </button>
                                <button class="carousel-control-next" type="button"
                                    data-bs-target="#resellerNotificationBannerCarousel" data-bs-slide="next"
                                    style="background: transparent; opacity: 1; width: 72px;">
                                    <span class="d-flex align-items-center justify-content-center text-white" aria-hidden="true">
                                        <i class="material-symbols-outlined fs-40"
                                            style="font-variation-settings: 'FILL' 1, 'wght' 700, 'GRAD' 0, 'opsz' 48;">chevron_right</i>
                                    </span>
                                    <span class="visually-hidden">Next</span>
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Start Orders Overview --}}
        <div class="row">
            <div class="col-xxl-12 col-xxxxxl-12">
                <div class="card bg-white p-40 rounded-10 border-0 mb-4 position-relative z-1 quick-view-bg"
                    style="padding-top: 29px;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-20">
                        <h3 class="text-white fs-26">Orders Overview</h3>

                        <div class="dropdown action-opt text-center">
                            <button class="btn bg-transparent p-0" type="button" data-bs-toggle="dropdown"
                                aria-expanded="false">
                                <i class="material-symbols-outlined fs-20 text-white">more_vert</i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end bg-white border-0 box-shadow">
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Day
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Week
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Month
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Year
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div class="card bg-white rounded-10 border-0"
                        style="box-shadow: 0px 0px 10px 3px rgba(195, 195, 195, 0.5);">
                        <div class="row g-0">
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Call Center</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($ordersOverview['call_center'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-time-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-start border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Confirmed</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($ordersOverview['confirmed'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-check-double-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Printing
                                            </h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($ordersOverview['printing'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-phone-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Packaging</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($ordersOverview['packaging'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-phone-fill d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-end border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Dispatch
                                            </h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($ordersOverview['dispatch'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-close-circle-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Out of Stock</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($ordersOverview['out_of_stock'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-pause-circle-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #FDE5E0; background-color: #EF4923;"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {{-- End Orders Overview --}}


        {{-- Start Call Center Overview --}}
        <div class="row">
            <div class="col-xxl-12 col-xxxxxl-12">
                <div class="card bg-white p-40 rounded-10 border-0 mb-4 position-relative z-1 quick-view-bg"
                    style="padding-top: 29px;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-20">
                        <h3 class="text-white fs-26">Call Center Overview</h3>

                        <div class="dropdown action-opt text-center">
                            <button class="btn bg-transparent p-0" type="button" data-bs-toggle="dropdown"
                                aria-expanded="false">
                                <i class="material-symbols-outlined fs-20 text-white">more_vert</i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end bg-white border-0 box-shadow">
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Day
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Week
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Month
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="javascript:;">
                                        Last Year
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div class="card bg-white rounded-10 border-0"
                        style="box-shadow: 0px 0px 10px 3px rgba(195, 195, 195, 0.5);">
                        <div class="row g-0">
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Pending</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($callCenterOverview['pending'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-time-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-start border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Confirm</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($callCenterOverview['confirm'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-shopping-cart-2-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">First Attempt
                                            </h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($callCenterOverview['first_attempt'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-printer-fill d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Second Attempt</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($callCenterOverview['second_attempt'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-archive-stack-fill d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-end border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Cancel
                                            </h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($callCenterOverview['cancel'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-truck-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Hold</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ number_format((int) ($callCenterOverview['hold'] ?? 0)) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-close-circle-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #FDE5E0; background-color: #EF4923;"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {{-- End Call Center Overview --}}

        {{-- Start Sales Chart and Stats --}}
        <div class="row">
            <div class="col-lg-6">
                @php
                    $totalSalesChart = $totalSalesChart ?? [
                        'year' => (int) date('Y'),
                        'market' => [
                            'id' => 0,
                            'code' => '',
                            'name' => '',
                            'currency_code' => 'Currency unavailable',
                            'currency_label' => 'Currency unavailable',
                        ],
                        'years' => [(int) date('Y')],
                        'months' => [],
                        'totals' => ['orders' => 0, 'sales' => 0.0],
                    ];
                    $totalSalesMarkets = $totalSalesMarkets ?? [];
                    $totalSalesShowMarketSelector = count($totalSalesMarkets) > 1;
                @endphp
                <div class="card bg-white p-20 rounded-10 border border-white mb-4"
                    id="resellerTotalSalesCard"
                    data-total-sales-url="{{ route('dashboard.total-sales') }}"
                    data-initial-year="{{ (int) ($totalSalesChart['year'] ?? date('Y')) }}"
                    data-initial-market-id="{{ (int) ($totalSalesChart['market']['id'] ?? 0) }}">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">Total Sales</h3>
                            <div class="fs-13 text-secondary" id="totalSalesCurrencyLabel">
                                {{ $totalSalesChart['market']['currency_label'] ?? 'Currency unavailable' }}
                                @if (! empty($totalSalesChart['market']['name']))
                                    · {{ $totalSalesChart['market']['name'] }}
                                @endif
                            </div>
                        </div>

                        <div class="d-flex align-items-center flex-wrap gap-2">
                            @if ($totalSalesShowMarketSelector)
                                <div class="dropdown select-dropdown without-border" id="totalSalesMarketDropdown">
                                    <button class="dropdown-toggle bg-transparent text-secondary fs-15"
                                        type="button"
                                        id="totalSalesMarketToggle"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false">
                                        {{ $totalSalesChart['market']['name'] ?? 'Market' }}
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end bg-white border-0 box-shadow rounded-10"
                                        id="totalSalesMarketMenu">
                                        @foreach ($totalSalesMarkets as $marketOption)
                                            <li>
                                                <button type="button"
                                                    class="dropdown-item text-secondary total-sales-market-option"
                                                    data-market-id="{{ (int) $marketOption['id'] }}">
                                                    {{ $marketOption['name'] }} ({{ $marketOption['currency_code'] }})
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="dropdown select-dropdown without-border" id="totalSalesYearDropdown">
                                <button class="dropdown-toggle bg-transparent text-secondary fs-15"
                                    type="button"
                                    id="totalSalesYearToggle"
                                    data-bs-toggle="dropdown"
                                    aria-expanded="false">
                                    Year {{ (int) ($totalSalesChart['year'] ?? date('Y')) }}
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end bg-white border-0 box-shadow rounded-10"
                                    id="totalSalesYearMenu"
                                    data-simplebar>
                                    @foreach (($totalSalesChart['years'] ?? [(int) date('Y')]) as $yearOption)
                                        <li>
                                            <button type="button"
                                                class="dropdown-item text-secondary total-sales-year-option"
                                                data-year="{{ (int) $yearOption }}">
                                                Year {{ (int) $yearOption }}
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div id="totalSalesChartStatus" class="fs-13 text-secondary mt-2" hidden></div>
                    <div id="total_sales_chart"
                        data-live-total-sales="1"
                        style="margin-bottom: -16px; margin-top: -1.5px"></div>
                </div>
            </div>

            <div class="col-lg-6 col-xxl-6 col-xxxl-6">
                <div class="row">
                    <div class="col-md-6  col-lg-12">
                        <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                            <div class="d-flex">
                                <div class="flex-grow-1">
                                    <h3 class="mb-10">Total Sales Amount</h3>
                                    <h2 class="fs-26 fw-medium mb-0 lh-1">{{ $salesSummary['cod'] }}</h2>
                                </div>
                                <div class="flex-shrink-0 ms-3">
                                    <div class="text-center rounded-circle d-block"
                                        style="width: 75px; height: 75px; line-height: 105px; background-color: #EF4923;">
                                        <i class="material-symbols-outlined fs-40"
                                            style="color: #FFFFFF;">point_of_sale</i>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center" style="margin-top: 21px">
                                <p class="mb-0 fs-14">
                                    Company Earnings: {{ $salesSummary['company_earnings'] }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-12">
                        @php
                            $introducerBonusSummary = $introducerBonus ?? [
                                'amount' => 'Unavailable',
                                'orders' => null,
                                'notice' => 'Introducer bonus information is unavailable.',
                            ];
                        @endphp
                        <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                            <div class="d-flex">
                                <div class="flex-grow-1">
                                    <h3 class="mb-10">Ongoing Introducer Bonus</h3>
                                    <h2 class="fs-26 fw-medium mb-0 lh-1">{{ $introducerBonusSummary['amount'] }}</h2>
                                </div>
                                <div class="flex-shrink-0 ms-3">
                                    <div class="text-center rounded-circle d-block"
                                        style="width: 75px; height: 75px; line-height: 105px; background-color: #EF4923;">
                                        <i class="material-symbols-outlined fs-40" style="color: #FFFFFF;">payments</i>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center" style="margin-top: 21px">
                                <p class="mb-0 fs-15">
                                    {{ $introducerBonusSummary['orders'] === null ? 'Orders unavailable' : number_format($introducerBonusSummary['orders']) . ($introducerBonusSummary['orders'] === 1 ? ' Order' : ' Orders') }}
                                </p>
                                <span
                                    class="d-flex align-content-center gap-1 bg-primary bg-opacity-10 border border-primary"
                                    style="padding: 3px 5px"
                                    aria-label="Percentage unavailable" title="Percentage unavailable">
                                    <span class="lh-1 fs-14 text-primary">—</span>
                                </span>
                            </div>
                            <p class="mb-0 fs-13 text-secondary mt-2">{{ $introducerBonusSummary['notice'] }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {{-- End Sales Chart and Stats --}}

        {{-- Monthly Target Progress --}}
        @php
            $introducerBonusTargetProgress = $introducerBonusTarget ?? [
                'available' => false,
                'status' => 'unavailable',
                'message' => 'Monthly target progress is unavailable',
                'eligible_count' => 0,
                'remaining_count' => 0,
                'target' => 0,
                'percent' => 0,
                'bypass_enabled' => false,
            ];
            $introducerBonusTargetPercent = max(0, min(100, (int) ($introducerBonusTargetProgress['percent'] ?? 0)));
            $introducerBonusTargetMessage = (string) ($introducerBonusTargetProgress['message'] ?? 'Monthly target progress is unavailable');
        @endphp
        <div class="row">
            <div class="col-lg-12">
                <div class="rounded-10" style="background:  #EF4923; margin-bottom: 16px; padding: 30px 30px;"
                    data-introducer-bonus-target-status="{{ $introducerBonusTargetProgress['status'] ?? 'unavailable' }}"
                    data-introducer-bonus-target-remaining="{{ (int) ($introducerBonusTargetProgress['remaining_count'] ?? 0) }}"
                    data-introducer-bonus-target-eligible="{{ (int) ($introducerBonusTargetProgress['eligible_count'] ?? 0) }}"
                    data-introducer-bonus-target-percent="{{ $introducerBonusTargetPercent }}">
                    <div class="d-flex justify-content-between mb-10">
                        <h3 class="fs-20 text-white d-block">{{ $introducerBonusTargetMessage }}</h3>
                    </div>
                    <div class="progress rounded-0" role="progressbar"
                        aria-label="Monthly introducer bonus own-order target progress"
                        aria-valuenow="{{ $introducerBonusTargetPercent }}"
                        aria-valuemin="0" aria-valuemax="100" style="height: 10px; background-color: #D74422">
                        <div class="progress-bar rounded-0"
                            style="width: {{ $introducerBonusTargetPercent }}%; height: 10px; background-color: #fff;">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {{-- End Monthly Target Progress --}}

        {{-- Best seller and items --}}
        <div class="row">
            <div class="col-md-6">
                <div class="row">
                    <div class="col-lg-12">
                        @if (($sellersLeaderboard ?? null) !== null)
                            <div id="sellersLeaderboardMount" data-url="{{ route('dashboard.sellers-leaderboard') }}">
                                @include('pages.main.partials.sellers-leaderboard', ['sellersLeaderboard' => $sellersLeaderboard])
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="row">
                    <div class="col-md-12">
                        <div class="card p-20 bg-white rounded-10 border border-white mb-4 position-relative z-1">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-20">
                                <h3>New Arrivals</h3>

                                <span
                                    class="d-flex align-content-center gap-1 bg-success bg-opacity-10 border border-success"
                                    style="padding: 3px 5px">
                                    <i class="material-symbols-outlined fs-14 text-success">trending_up</i>
                                    <span class="lh-1 fs-14 text-success">Last 30 days</span>
                                </span>
                            </div>
                            <div class="d-flex">
                                <h2 class="lh-1 fs-33 fw-medium">{{ $newArrivals === null ? '—' : number_format($newArrivals['count']) }}</h2>
                            </div>
                            <div style="margin-top: 35px">
                                <ul class="p-0 mb-0 list-unstyled d-flex last-child-none global-right-list">
                                    @foreach ($newArrivals['products'] ?? [] as $product)
                                        @php
                                            $imageUuid = $product->primaryImage()?->file_uuid;
                                            $fallbackImage = asset('assets/images/product6.png');
                                        @endphp
                                        <li style="margin-right: -20px">
                                            <a href="{{ route('products.show', $product) }}" title="{{ $product->name }}">
                                                <img src="{{ $imageUuid ? route('files.thumbnail', ['uuid' => $imageUuid, 'size' => 'md']) : $fallbackImage }}"
                                                    class="border border-3 border-white rounded-circle"
                                                    style="width: 65px; height: 65px" alt="{{ $product->name }}"
                                                    onerror="this.onerror=null;this.src={{ Illuminate\Support\Js::from($fallbackImage) }}" />
                                            </a>
                                        </li>
                                    @endforeach
                                    @if ($newArrivals !== null && $newArrivals['count'] > $newArrivals['products']->count())
                                        <li class="border border-3 border-white rounded-circle bg-primary text-center"
                                            style="margin-right: -20px;width: 60px;height: 60px;line-height: 49px; ">
                                            <span class="text-white fs-16 fw-medium">+{{ $newArrivals['count'] - $newArrivals['products']->count() }}</span>
                                        </li>
                                    @endif
                                </ul>
                                @if ($newArrivals === null)
                                    <span class="fs-16 text-body d-block mt-2 mb-10">Product access unavailable</span>
                                @elseif ($newArrivals['count'] === 0)
                                    <span class="fs-16 text-body d-block mt-2 mb-10">No new arrivals in the last 30 days</span>
                                @else
                                    <a href="{{ route('products.index') }}"><span class="fs-16 text-body d-block mt-2 mb-10">Check now</span></a>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="card p-20 bg-white rounded-10 border border-white mb-4 position-relative z-1">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-20">
                                <h3>New Stock</h3>

                                <span
                                    class="d-flex align-content-center gap-1 bg-success bg-opacity-10 border border-success"
                                    style="padding: 3px 5px">
                                    <i class="material-symbols-outlined fs-14 text-success">trending_up</i>
                                    <span class="lh-1 fs-14 text-success">Last 30 days</span>
                                </span>
                            </div>
                            <div class="d-flex">
                                <h2 class="lh-1 fs-33 fw-medium">—</h2>
                            </div>
                            <div style="margin-top: 35px">
                                <ul class="p-0 mb-0 list-unstyled d-flex last-child-none global-right-list"></ul>
                                <span class="fs-16 text-body d-block mt-2 mb-10">Stock update history unavailable</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {{-- End Best seller and items --}}

        {{-- Start My team card --}}
        @php
            $myTeamSummary = $myTeam ?? [
                'team_members' => 0,
                'active_members' => 0,
                'inactive_members' => 0,
                'referral_link' => null,
            ];
            $myTeamReferralLink = filled($myTeamSummary['referral_link'] ?? null)
                ? (string) $myTeamSummary['referral_link']
                : '';
        @endphp
        <div class="row">
            <div class="col-12">
                <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                    <h2 for="inviteLinkInput" class="d-block fs-20 fw-medium mb-4">My Team</h2>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="rounded-10 p-12 h-100 align-items-center ">
                                <h4 class="mb-0 fs-35 fw-semibold">{{ number_format((int) $myTeamSummary['team_members']) }}</h4>
                                <span class="d-block fs-15 text-body mb-1">Team Members</span>

                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="rounded-10 p-12 h-100 align-items-center ">
                                <div class="d-flex align-items-center gap-2">
                                    <h4 class="mb-0 fs-35 fw-semibold text-danger">{{ number_format((int) $myTeamSummary['active_members']) }}</h4>
                                    <a href="javascript:void(0);" class="text-danger" data-bs-toggle="modal"
                                        data-bs-target="#activeMembersModal" aria-label="View active members">
                                        <i class="ri-user-follow-line gap-3 fs-28"></i>
                                    </a>
                                </div>
                                <span class="d-block fs-15 text-body mb-1">Active Members</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="rounded-10 p-12 h-100 align-items-center">
                                <div class="d-flex align-items-center gap-2">
                                    <h4 class="mb-0 fs-35 fw-semibold text-secondary">{{ number_format((int) $myTeamSummary['inactive_members']) }}</h4>
                                    <a href="javascript:void(0);" class="text-secondary" data-bs-toggle="modal"
                                        data-bs-target="#inactiveMembersModal" aria-label="View inactive members">
                                        <i class="ri-user-unfollow-line gap-3 fs-28"></i>
                                    </a>
                                </div>
                                <span class="d-block fs-15 text-body mb-1">Inactive Members</span>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-2 text-center d-flex align-items-center justify-content-start">
                            <label for="inviteLinkInput" class="d-block fs-16 fw-medium">Add more members</label>
                        </div>
                        <div class="col-md-10 ">
                            <div class="input-group">
                                @if ($myTeamReferralLink !== '')
                                    <a id="inviteLinkInput"
                                        href="{{ $myTeamReferralLink }}"
                                        class="form-control text-truncate"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label="Open referral invite link">{{ $myTeamReferralLink }}</a>
                                    <button id="inviteLinkCopyBtn"
                                        class="btn text-white"
                                        type="button"
                                        style="background-color: #EF4923;">
                                        Copy Link
                                    </button>
                                @else
                                    <input id="inviteLinkInput"
                                        type="text"
                                        class="form-control"
                                        value=""
                                        placeholder="Referral link unavailable"
                                        readonly
                                        aria-label="Referral invite link unavailable">
                                    <button id="inviteLinkCopyBtn"
                                        class="btn text-white"
                                        type="button"
                                        style="background-color: #EF4923;"
                                        disabled>
                                        Copy Link
                                    </button>
                                @endif
                            </div>
                            <p id="inviteLinkFeedback" class="fs-13 mb-0 mt-2 d-none" role="status" aria-live="polite"></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script>
            (function() {
                var copyBtn = document.getElementById('inviteLinkCopyBtn');
                var linkEl = document.getElementById('inviteLinkInput');
                var feedback = document.getElementById('inviteLinkFeedback');
                var feedbackTimer = null;

                if (!copyBtn || !linkEl) {
                    return;
                }

                function inviteLinkValue() {
                    if (linkEl.tagName === 'A') {
                        return (linkEl.getAttribute('href') || linkEl.textContent || '').trim();
                    }

                    return (linkEl.value || '').trim();
                }

                function showInviteLinkFeedback(message, isError) {
                    if (!feedback) {
                        return;
                    }

                    feedback.textContent = message;
                    feedback.classList.remove('d-none', 'text-success', 'text-danger');
                    feedback.classList.add(isError ? 'text-danger' : 'text-success');

                    window.clearTimeout(feedbackTimer);
                    feedbackTimer = window.setTimeout(function() {
                        feedback.classList.add('d-none');
                        feedback.textContent = '';
                    }, 2500);
                }

                function fallbackCopy(url, onSuccess, onError) {
                    var textarea = document.createElement('textarea');
                    textarea.value = url;
                    textarea.setAttribute('readonly', '');
                    textarea.style.position = 'fixed';
                    textarea.style.left = '-9999px';
                    document.body.appendChild(textarea);
                    textarea.select();

                    try {
                        var succeeded = document.execCommand('copy');
                        document.body.removeChild(textarea);
                        if (succeeded) {
                            onSuccess();
                        } else {
                            onError();
                        }
                    } catch (error) {
                        document.body.removeChild(textarea);
                        onError();
                    }
                }

                copyBtn.addEventListener('click', function() {
                    var url = inviteLinkValue();
                    if (!url) {
                        showInviteLinkFeedback('No referral link available to copy.', true);
                        return;
                    }

                    function onSuccess() {
                        showInviteLinkFeedback('Link copied to clipboard.', false);
                    }

                    function onError() {
                        showInviteLinkFeedback('Unable to copy automatically. Select the link and press Ctrl+C.', true);
                    }

                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                        navigator.clipboard.writeText(url).then(onSuccess).catch(function() {
                            fallbackCopy(url, onSuccess, onError);
                        });
                        return;
                    }

                    fallbackCopy(url, onSuccess, onError);
                });
            })();
        </script>
        {{-- End My team card --}}

        @php
            $topProducts = $topProducts ?? ['products' => null, 'message' => 'Top selling products are unavailable.'];
        @endphp
        <div class="row">
            <div class="col-xxl-12 col-xxxl-12">
                <div id="top-selling-products" class="card bg-white p-20 rounded-10 border border-white mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap flex-md-nowrap gap-3 mb-20">
                        <h3 class="text-nowrap">Top Selling Products</h3>

                        <form method="get" action="{{ url()->current() }}#top-selling-products"
                            class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center gap-2 justify-content-start justify-content-md-end top-products-filter-controls"
                            style="width: 100%; flex: 1 1 auto;">
                            <style>
                                @media (max-width: 767px) {
                                    input[type="date"].form-control {
                                        width: 100% !important;
                                    }
                                }

                                @media (min-width: 768px) {
                                    input[type="date"].form-control {
                                        width: 160px;
                                    }

                                    input[type="text"].form-control {
                                        width: 220px;
                                    }
                                }
                            </style>
                            @foreach (request()->except(['top_search', 'top_start', 'top_end', 'top_page']) as $key => $value)
                                @if (is_scalar($value))
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                @endif
                            @endforeach
                            <input type="text" name="top_search" value="{{ $topProductFilters['top_search'] ?? '' }}"
                                class="form-control form-control-sm"
                                placeholder="Search products..." />
                            <input type="date" name="top_start" value="{{ $topProductFilters['top_start'] ?? '' }}" class="form-control form-control-sm"
                                aria-label="Top selling products start date" style="min-width: 140px;" />
                            <input type="date" name="top_end" value="{{ $topProductFilters['top_end'] ?? '' }}" class="form-control form-control-sm"
                                aria-label="Top selling products end date" style="min-width: 140px;" />
                            <button type="submit" class="btn btn-primary text-white btn-sm top-products-filter-btn"
                                style="min-width: 88px;">Filter</button>
                            <a href="{{ request()->fullUrlWithoutQuery(['top_search', 'top_start', 'top_end', 'top_page']) }}#top-selling-products"
                                class="btn btn-outline-secondary btn-sm top-products-reset-btn" style="min-width: 88px;">Reset</a>
                        </form>
                    </div>

                    <div class="default-table-area without-header table-top-selling-products">
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col" class="fw-medium text-nowrap"></th>
                                        <th scope="col" class="fw-medium text-nowrap">Name</th>
                                        <th scope="col" class="fw-medium text-nowrap" title="Units with confirmed deliveries">Delivered</th>
                                        <th scope="col" class="fw-medium text-nowrap" title="Units from dated returned orders">Returned</th>
                                        <th scope="col" class="fw-medium text-nowrap">Gross Revenue</th>
                                        <th scope="col" class="fw-medium text-nowrap" title="Delivered units divided by delivered plus eligible failed units; after-hours and duplicate-override returns are excluded">Success Rate</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($topProducts['products']?->items() ?? [] as $row)
                                        @php
                                            $product = $row['product'];
                                            $imageUuid = $product->primaryImage()?->file_uuid;
                                        @endphp
                                        <tr>
                                            <td class="text-body fw-medium text-nowrap" style="padding-right: 0.35rem; width: 40px;">{{ sprintf('%02d', $topProducts['products']->firstItem() + $loop->index) }}.</td>
                                            <td class="text-start" style="padding-left: 0.35rem;">
                                                <a href="{{ route('products.show', $product) }}" class="d-flex align-items-center text-decoration-none">
                                                    <div class="flex-shrink-0">
                                                        <img src="{{ $imageUuid ? route('files.view', $imageUuid) : asset('assets/images/product6.png') }}"
                                                            class="rounded-circle" style="width: 50px; height: 50px" alt="{{ $product->name }}" />
                                                    </div>
                                                    <div class="flex-grow-1 ms-12">
                                                        <h3 class="fw-normal hover-text">{{ $product->name }}</h3>
                                                        <span class="fs-14 text-body fw-normal">{{ number_format($row['delivered']) }} Items Sold</span>
                                                    </div>
                                                </a>
                                            </td>
                                            <td class="text-body">{{ number_format($row['delivered']) }}</td>
                                            <td class="text-body">{{ number_format($row['returned']) }}</td>
                                            <td class="text-body">{{ $row['revenue'] }}</td>
                                            <td class="text-body">{{ number_format($row['success_rate'], 1) }}%</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="text-center text-body">{{ $topProducts['message'] ?? (($topProducts['products']?->total() ?? 0) > 0 ? 'No products on this page.' : 'No eligible product sales for this period.') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if ($topProducts['products'])
                        <div
                            class="d-flex justify-content-center justify-content-sm-between align-items-center text-center flex-wrap gap-2 showing-wrap pt-15">
                            <span class="fs-15">Showing {{ $topProducts['products']->firstItem() ?? 0 }} to {{ $topProducts['products']->lastItem() ?? 0 }} of {{ $topProducts['products']->total() }} entries</span>

                            <nav class="custom-pagination" aria-label="Page navigation example">
                                <ul class="pagination mb-0 justify-content-center">
                                    <li class="page-item {{ $topProducts['products']->onFirstPage() ? 'disabled' : '' }}">
                                        <a class="page-link icon" href="{{ $topProducts['products']->previousPageUrl() }}#top-selling-products" aria-label="Previous"><i class="material-symbols-outlined">west</i></a>
                                    </li>
                                    <li class="page-item">
                                        <span class="page-link active">{{ $topProducts['products']->currentPage() }}</span>
                                    </li>
                                    <li class="page-item {{ $topProducts['products']->hasMorePages() ? '' : 'disabled' }}">
                                        <a class="page-link icon" href="{{ $topProducts['products']->nextPageUrl() }}#top-selling-products" aria-label="Next"><i class="material-symbols-outlined">east</i></a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @php
            $callCenters = $callCenters ?? ['rows' => null, 'message' => 'Call centers are unavailable.'];
            $callCenterFilters = $callCenterFilters ?? [];
            $callCenterRows = $callCenters['rows'] ?? null;
        @endphp
        <div class="row">
            <div class="col-xxl-12 col-xxxl-12">
                <div id="call-centers" class="card bg-white p-20 rounded-10 border border-white mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap flex-md-nowrap gap-3 mb-20">
                        <h3 class="text-nowrap">Call Centers</h3>

                        <form method="get" action="{{ url()->current() }}#call-centers"
                            class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center gap-2 justify-content-start justify-content-md-end top-products-filter-controls"
                            style="width: 100%; flex: 1 1 auto;">
                            @foreach (request()->except(['cc_search', 'cc_start', 'cc_end', 'cc_page']) as $key => $value)
                                @if (is_scalar($value))
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                @endif
                            @endforeach
                            <input type="text" name="cc_search" value="{{ $callCenterFilters['cc_search'] ?? '' }}"
                                class="form-control form-control-sm"
                                placeholder="Search call centers..." />
                            <input type="date" name="cc_start" value="{{ $callCenterFilters['cc_start'] ?? '' }}" class="form-control form-control-sm"
                                aria-label="Call centers start date" style="min-width: 140px;" />
                            <input type="date" name="cc_end" value="{{ $callCenterFilters['cc_end'] ?? '' }}" class="form-control form-control-sm" aria-label="Call centers end date"
                                style="min-width: 140px;" />
                            <button type="submit" class="btn btn-primary text-white btn-sm top-products-filter-btn"
                                style="min-width: 88px;">Filter</button>
                            <a href="{{ request()->fullUrlWithoutQuery(['cc_search', 'cc_start', 'cc_end', 'cc_page']) }}#call-centers"
                                class="btn btn-outline-secondary btn-sm top-products-reset-btn"
                                style="min-width: 88px;">Reset</a>
                        </form>
                    </div>

                    <div class="default-table-area without-header table-top-selling-products">
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col" class="fw-medium text-nowrap">Name</th>
                                        <th scope="col" class="fw-medium text-nowrap">Pending</th>
                                        <th scope="col" class="fw-medium text-nowrap">1st Attempt</th>
                                        <th scope="col" class="fw-medium text-nowrap">2nd Attempt</th>
                                        <th scope="col" class="fw-medium text-nowrap">3rd Attempt</th>
                                        <th scope="col" class="fw-medium text-nowrap">Confirmed</th>
                                        <th scope="col" class="fw-medium text-nowrap">Success Rate</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($callCenterRows?->items() ?? [] as $row)
                                        <tr>
                                            <td class="text-body fw-medium">{{ $row['name'] }}</td>
                                            <td class="text-body">{{ number_format($row['pending']) }}</td>
                                            <td class="text-body">{{ number_format($row['first_attempt']) }}</td>
                                            <td class="text-body">{{ number_format($row['second_attempt']) }}</td>
                                            <td class="text-body">{{ number_format($row['third_attempt']) }}</td>
                                            <td class="text-body">{{ number_format($row['confirmed']) }}</td>
                                            <td class="text-body">{{ $row['success_rate'] === null ? '—' : number_format($row['success_rate'], 1).'%' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="text-center text-body">{{ $callCenters['message'] ?? (($callCenterRows?->total() ?? 0) > 0 ? 'No call centers on this page.' : 'No call centers are configured for your company.') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if ($callCenterRows)
                        <div
                            class="d-flex justify-content-center justify-content-sm-between align-items-center text-center flex-wrap gap-2 showing-wrap pt-15">
                            <span class="fs-15">Showing {{ $callCenterRows->firstItem() ?? 0 }} to {{ $callCenterRows->lastItem() ?? 0 }} of {{ $callCenterRows->total() }} entries</span>

                            <nav class="custom-pagination" aria-label="Call centers pagination">
                                <ul class="pagination mb-0 justify-content-center">
                                    <li class="page-item {{ $callCenterRows->onFirstPage() ? 'disabled' : '' }}">
                                        <a class="page-link icon" href="{{ $callCenterRows->previousPageUrl() }}#call-centers" aria-label="Previous"><i class="material-symbols-outlined">west</i></a>
                                    </li>
                                    <li class="page-item">
                                        <span class="page-link active">{{ $callCenterRows->currentPage() }}</span>
                                    </li>
                                    <li class="page-item {{ $callCenterRows->hasMorePages() ? '' : 'disabled' }}">
                                        <a class="page-link icon" href="{{ $callCenterRows->nextPageUrl() }}#call-centers" aria-label="Next"><i class="material-symbols-outlined">east</i></a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if (($courierPerformance['reason'] ?? null) !== 'forbidden')
            @include('pages.main.partials.courier-performance-card', ['courierPerformance' => $courierPerformance])
        @endif

    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const mount = document.getElementById('sellersLeaderboardMount');
            if (!mount) return;

            let selectedPeriod = mount.querySelector('[data-leaderboard-period]').value;
            let requestSequence = 0;
            mount.addEventListener('change', async function (event) {
                if (!event.target.matches('[data-leaderboard-period]')) return;

                const select = event.target;
                const sequence = ++requestSequence;
                const url = new URL(mount.dataset.url, window.location.origin);
                url.searchParams.set('period', select.value);
                select.disabled = true;
                try {
                    const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!response.ok) throw new Error('Leaderboard request failed');
                    const html = await response.text();
                    if (sequence !== requestSequence) return;
                    mount.innerHTML = html;
                    selectedPeriod = mount.querySelector('[data-leaderboard-period]').value;
                } catch (error) {
                    if (sequence !== requestSequence) return;
                    select.value = selectedPeriod;
                    const message = mount.querySelector('[data-leaderboard-error]');
                    message.textContent = 'Could not refresh the leaderboard. Please try again.';
                    message.hidden = false;
                } finally {
                    if (sequence === requestSequence && select.isConnected) select.disabled = false;
                }
            });
        })();
    </script>
    <script>
        (function () {
            const card = document.getElementById('resellerTotalSalesCard');
            const chartEl = document.getElementById('total_sales_chart');
            if (!card || !chartEl || typeof ApexCharts === 'undefined') {
                return;
            }

            const endpoint = card.dataset.totalSalesUrl || '';
            const yearToggle = document.getElementById('totalSalesYearToggle');
            const yearMenu = document.getElementById('totalSalesYearMenu');
            const marketToggle = document.getElementById('totalSalesMarketToggle');
            const currencyLabel = document.getElementById('totalSalesCurrencyLabel');
            const statusEl = document.getElementById('totalSalesChartStatus');

            let selectedYear = Number(card.dataset.initialYear || new Date().getFullYear());
            let selectedMarketId = Number(card.dataset.initialMarketId || 0);
            let requestSeq = 0;
            let chart = null;

            const initialPayload = @json($totalSalesChart);

            function setStatus(message, isError) {
                if (!statusEl) {
                    return;
                }
                if (!message) {
                    statusEl.hidden = true;
                    statusEl.textContent = '';
                    statusEl.classList.remove('text-danger');
                    statusEl.classList.add('text-secondary');
                    return;
                }
                statusEl.hidden = false;
                statusEl.textContent = message;
                statusEl.classList.toggle('text-danger', !!isError);
                statusEl.classList.toggle('text-secondary', !isError);
            }

            function monthLabels(payload) {
                const months = Array.isArray(payload.months) ? payload.months : [];
                if (months.length === 12) {
                    return months.map((row) => row.label);
                }
                return ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            }

            function ordersSeries(payload) {
                const months = Array.isArray(payload.months) ? payload.months : [];
                return months.length === 12
                    ? months.map((row) => Number(row.orders || 0))
                    : Array(12).fill(0);
            }

            function salesSeries(payload) {
                const months = Array.isArray(payload.months) ? payload.months : [];
                return months.length === 12
                    ? months.map((row) => Number(row.sales || 0))
                    : Array(12).fill(0);
            }

            function renderYearOptions(years) {
                if (!yearMenu) {
                    return;
                }
                yearMenu.innerHTML = '';
                (Array.isArray(years) ? years : []).forEach((year) => {
                    const li = document.createElement('li');
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'dropdown-item text-secondary total-sales-year-option';
                    button.dataset.year = String(year);
                    button.textContent = 'Year ' + year;
                    li.appendChild(button);
                    yearMenu.appendChild(li);
                });
            }

            function updateChrome(payload) {
                selectedYear = Number(payload.year || selectedYear);
                selectedMarketId = Number((payload.market && payload.market.id) || selectedMarketId);

                if (yearToggle) {
                    yearToggle.textContent = 'Year ' + selectedYear;
                }
                if (marketToggle && payload.market && payload.market.name) {
                    marketToggle.textContent = payload.market.name;
                }
                if (currencyLabel) {
                    const marketName = payload.market && payload.market.name ? payload.market.name : '';
                    const currency = payload.market && payload.market.currency_label
                        ? payload.market.currency_label
                        : 'Currency unavailable';
                    currencyLabel.textContent = marketName ? (currency + ' · ' + marketName) : currency;
                }
                renderYearOptions(payload.years || [selectedYear]);
            }

            function chartOptions(payload) {
                return {
                    series: [
                        {
                            name: 'Orders',
                            type: 'line',
                            data: ordersSeries(payload),
                        },
                        {
                            name: 'Sales',
                            type: 'line',
                            data: salesSeries(payload),
                        },
                    ],
                    chart: {
                        height: 282,
                        type: 'line',
                        animations: {
                            speed: 500,
                        },
                        toolbar: {
                            show: false,
                        },
                    },
                    colors: ['#919aa3', '#EF4923'],
                    dataLabels: {
                        enabled: false,
                    },
                    stroke: {
                        curve: 'straight',
                        width: [2, 2],
                    },
                    legend: {
                        position: 'top',
                        fontSize: '14px',
                        fontFamily: 'Outfit',
                        labels: {
                            colors: '#919aa3',
                        },
                        itemMargin: {
                            horizontal: 12,
                            vertical: 0,
                        },
                    },
                    markers: {
                        hover: {
                            sizeOffset: 5,
                        },
                    },
                    xaxis: {
                        categories: monthLabels(payload),
                        axisBorder: {
                            show: false,
                            color: '#e0e0e0',
                        },
                        axisTicks: {
                            show: true,
                            color: '#e0e0e0',
                        },
                        labels: {
                            style: {
                                colors: '#919aa3',
                                fontSize: '14px',
                                fontFamily: 'Outfit',
                            },
                        },
                    },
                    yaxis: [
                        {
                            seriesName: 'Orders',
                            tickAmount: 3,
                            labels: {
                                formatter: function (value) {
                                    return Math.round(Number(value) || 0).toLocaleString();
                                },
                                style: {
                                    colors: '#919aa3',
                                    fontSize: '14px',
                                    fontFamily: 'Outfit',
                                },
                            },
                            title: {
                                text: 'Orders',
                                style: {
                                    color: '#919aa3',
                                    fontSize: '12px',
                                    fontFamily: 'Outfit',
                                },
                            },
                        },
                        {
                            seriesName: 'Sales',
                            opposite: true,
                            tickAmount: 3,
                            labels: {
                                formatter: function (value) {
                                    return Number(value || 0).toLocaleString(undefined, {
                                        maximumFractionDigits: 2,
                                    });
                                },
                                style: {
                                    colors: '#EF4923',
                                    fontSize: '14px',
                                    fontFamily: 'Outfit',
                                },
                            },
                            title: {
                                text: 'Sales',
                                style: {
                                    color: '#EF4923',
                                    fontSize: '12px',
                                    fontFamily: 'Outfit',
                                },
                            },
                        },
                    ],
                    grid: {
                        strokeDashArray: 5,
                        borderColor: '#e0e0e0',
                    },
                };
            }

            function renderChart(payload) {
                updateChrome(payload);
                const options = chartOptions(payload);
                if (chart) {
                    chart.updateOptions(options, true, true);
                    return;
                }
                chart = new ApexCharts(chartEl, options);
                chart.render();
            }

            async function loadChart(year, marketId) {
                if (!endpoint) {
                    setStatus('Total sales endpoint is not configured.', true);
                    return;
                }

                const seq = ++requestSeq;
                setStatus('Loading sales…', false);

                const url = new URL(endpoint, window.location.origin);
                url.searchParams.set('year', String(year));
                if (marketId > 0) {
                    url.searchParams.set('market_id', String(marketId));
                }

                try {
                    const response = await fetch(url.toString(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                    });

                    if (seq !== requestSeq) {
                        return;
                    }

                    if (!response.ok) {
                        throw new Error('Unable to load total sales.');
                    }

                    const body = await response.json();
                    if (seq !== requestSeq) {
                        return;
                    }

                    const payload = body && body.data ? body.data : null;
                    if (!payload) {
                        throw new Error('Total sales response was empty.');
                    }

                    renderChart(payload);
                    setStatus('', false);
                } catch (error) {
                    if (seq !== requestSeq) {
                        return;
                    }
                    setStatus(error && error.message ? error.message : 'Unable to load total sales.', true);
                }
            }

            if (yearMenu) {
                yearMenu.addEventListener('click', function (event) {
                    const button = event.target.closest('.total-sales-year-option');
                    if (!button) {
                        return;
                    }
                    const year = Number(button.dataset.year || 0);
                    if (!year || year === selectedYear) {
                        return;
                    }
                    selectedYear = year;
                    if (yearToggle) {
                        yearToggle.textContent = 'Year ' + year;
                    }
                    loadChart(selectedYear, selectedMarketId);
                });
            }

            card.addEventListener('click', function (event) {
                const button = event.target.closest('.total-sales-market-option');
                if (!button) {
                    return;
                }
                const marketId = Number(button.dataset.marketId || 0);
                if (!marketId || marketId === selectedMarketId) {
                    return;
                }
                selectedMarketId = marketId;
                loadChart(selectedYear, selectedMarketId);
            });

            renderChart(initialPayload);
        })();
    </script>
@endpush
