<div class="row">
    <div class="col-xxl-12 col-xxxxl-12">
        <div class="card bg-white rounded-10 border border-white mb-4" id="resellerCourierPerformanceCard">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-20">
                <div>
                    <h3 class="mb-1">Couriers</h3>
                    @if ($courierPerformance['available'] ?? false)
                        <span class="fs-13 text-body">
                            {{ $courierPerformance['market']['name'] }} ·
                            Last {{ $courierPerformance['period']['days'] }} days
                        </span>
                    @endif
                </div>

                @if ($courierPerformance['available'] ?? false)
                    <a href="{{ route('dashboard.courier-performance', ['market_id' => $courierPerformance['market']['id']]) }}"
                        class="btn btn-outline-primary btn-sm">
                        View details
                    </a>
                @endif
            </div>

            @if (! ($courierPerformance['available'] ?? false))
                <div class="px-20 pb-20">
                    <p class="text-body mb-0">
                        {{ ($courierPerformance['reason'] ?? null) === 'no_market'
                            ? 'No market is configured for your company.'
                            : 'Courier performance is unavailable.' }}
                    </p>
                </div>
            @elseif (empty($courierPerformance['couriers']))
                <div class="px-20 pb-20">
                    <p class="text-body mb-2">No delivered or returned orders in this period.</p>
                    @include('pages.main.partials.courier-performance-note', ['diagnostics' => $courierPerformance['diagnostics']])
                </div>
            @else
                <div class="default-table-area mx-minus-1 table-recent-orders">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th scope="col" class="fw-medium text-nowrap">Courier</th>
                                    @include('pages.main.partials.courier-performance-metric-headers')
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($courierPerformance['couriers'] as $row)
                                    <tr>
                                        <td class="fw-medium text-nowrap">{{ $row['courier_name'] }}</td>
                                        @include('pages.main.partials.courier-performance-metric-cells', ['row' => $row])
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="px-20 pb-20 pt-15">
                    @if ($courierPerformance['courier_count'] > count($courierPerformance['couriers']))
                        <p class="fs-13 text-body mb-2">
                            Showing {{ count($courierPerformance['couriers']) }} of {{ $courierPerformance['courier_count'] }} couriers.
                        </p>
                    @endif
                    @include('pages.main.partials.courier-performance-note', ['diagnostics' => $courierPerformance['diagnostics']])
                </div>
            @endif
        </div>
    </div>
</div>
