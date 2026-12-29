@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden" id="resellerCourierPerformancePage">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 mt-1">
            <div>
                <h3 class="mb-1">Courier Performance</h3>
                <p class="fs-15 text-body mb-0">
                    Delivery outcomes for your company's orders
                    @if ($report['available'])
                        in {{ $report['market']['name'] }}, last {{ $report['summary']['period']['days'] }} days.
                    @endif
                </p>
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
                        <span class="text-secondary">Courier Performance</span>
                    </li>
                </ol>
            </nav>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $message)
                    <div>{{ $message }}</div>
                @endforeach
            </div>
        @endif

        @if (! $report['available'])
            <div class="card bg-white rounded-10 border border-white mb-4 p-20">
                <p class="text-body mb-0">No market is configured for your company.</p>
            </div>
        @else
            <div class="card bg-white rounded-10 border border-white mb-4 p-20">
                <form method="GET" action="{{ route('dashboard.courier-performance') }}" class="row g-3 align-items-end">
                    <div class="col-sm-6 col-lg-4">
                        <label for="courierPerformanceMarket" class="form-label">Market</label>
                        <select id="courierPerformanceMarket" name="market_id" class="form-select">
                            @foreach ($report['markets'] as $market)
                                <option value="{{ $market['id'] }}" @selected($market['id'] === $report['market']['id'])>
                                    {{ $market['name'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-4">
                        <label for="courierPerformanceCourier" class="form-label">City breakdown for courier</label>
                        <select id="courierPerformanceCourier" name="courier_id" class="form-select">
                            <option value="">— None —</option>
                            @foreach ($report['courier_options'] as $courier)
                                <option value="{{ $courier['courier_id'] }}" @selected($courier['courier_id'] === $report['selected_courier_id'])>
                                    {{ $courier['courier_name'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-4">
                        <button type="submit" class="btn btn-primary">Apply</button>
                    </div>
                </form>
            </div>

            <div class="card bg-white rounded-10 border border-white mb-4">
                <div class="p-20">
                    <h3 class="mb-0">Couriers</h3>
                </div>
                @if (empty($report['summary']['couriers']))
                    <p class="px-20 text-body">No delivered or returned orders in this period.</p>
                @else
                    <div class="default-table-area mx-minus-1">
                        <div class="table-responsive">
                            <table class="table align-middle" id="courierPerformanceSummaryTable">
                                <thead>
                                    <tr>
                                        <th scope="col" class="fw-medium text-nowrap">Courier</th>
                                        @include('pages.main.partials.courier-performance-metric-headers')
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($report['summary']['couriers'] as $row)
                                        <tr>
                                            <td class="fw-medium text-nowrap">{{ $row['courier_name'] }}</td>
                                            @include('pages.main.partials.courier-performance-metric-cells', ['row' => $row])
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td class="fw-semibold">All couriers</td>
                                        @include('pages.main.partials.courier-performance-metric-cells', ['row' => $report['summary']['totals'], 'isTotal' => true])
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                @endif
                <div class="px-20 pb-20 pt-15">
                    @include('pages.main.partials.courier-performance-note', ['diagnostics' => $report['summary']['diagnostics']])
                </div>
            </div>

            @if ($report['city_breakdown'] !== null)
                <div class="card bg-white rounded-10 border border-white mb-4" id="courierPerformanceCityBreakdown">
                    <div class="p-20">
                        <h3 class="mb-1">Cities — {{ $report['city_breakdown']['courier']['courier_name'] }}</h3>
                        <p class="fs-13 text-body mb-0">Cities are this courier's own delivery areas and are not compared across couriers.</p>
                    </div>
                    <div class="default-table-area mx-minus-1">
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col" class="fw-medium text-nowrap">City</th>
                                        <th scope="col" class="fw-medium text-nowrap">District</th>
                                        @include('pages.main.partials.courier-performance-metric-headers')
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($report['city_breakdown']['cities'] as $row)
                                        <tr>
                                            <td class="fw-medium text-nowrap">{{ $row['label'] }}</td>
                                            <td class="text-body text-nowrap">{{ $row['district_name'] !== '' ? $row['district_name'] : '—' }}</td>
                                            @include('pages.main.partials.courier-performance-metric-cells', ['row' => $row])
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            <div class="card bg-white rounded-10 border border-white mb-4" id="courierPerformanceDistricts">
                <div class="p-20">
                    <h3 class="mb-1">Districts</h3>
                    <p class="fs-13 text-body mb-0">Couriers compared within each district. District names are matched ignoring case and spacing only.</p>
                </div>
                @forelse ($report['districts'] as $district)
                    <div class="px-20 pt-2">
                        <h4 class="fs-16 fw-semibold mb-0">
                            {{ $district['label'] }}
                            <span class="fs-13 text-body fw-normal">
                                · {{ number_format($district['totals']['eligible']) }} delivered or failed
                                @if ($district['totals']['success_rate'] !== null)
                                    · {{ number_format($district['totals']['success_rate'], 1) }}% success
                                @endif
                            </span>
                        </h4>
                    </div>
                    <div class="default-table-area mx-minus-1 mb-3">
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col" class="fw-medium text-nowrap">Courier</th>
                                        @include('pages.main.partials.courier-performance-metric-headers')
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($district['couriers'] as $row)
                                        <tr>
                                            <td class="fw-medium text-nowrap">{{ $row['courier_name'] }}</td>
                                            @include('pages.main.partials.courier-performance-metric-cells', ['row' => $row])
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <p class="px-20 pb-20 text-body mb-0">No delivered or returned orders in this period.</p>
                @endforelse
            </div>
        @endif
    </div>
@endsection
