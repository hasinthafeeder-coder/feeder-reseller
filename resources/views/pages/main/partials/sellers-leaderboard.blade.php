<div class="card bg-white p-20 rounded-10 border border-white mb-4" id="sellersLeaderboardCard">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-20">
        <div>
            <h3>Sellers Leaderboard</h3>
            <span class="fs-14 text-body">Sri Lanka &middot; Delivered COD orders</span>
        </div>
        <label class="text-secondary fs-15">
            <span class="visually-hidden">Leaderboard period</span>
            <select class="form-select" data-leaderboard-period>
                <option value="month" @selected($sellersLeaderboard['period'] === 'month')>This Month</option>
                <option value="all" @selected($sellersLeaderboard['period'] === 'all')>All Time</option>
            </select>
        </label>
    </div>

    <p class="text-danger" data-leaderboard-error role="alert" hidden></p>
    @if (! $sellersLeaderboard['available'])
        <p class="text-body mb-0">Sri Lanka market data is unavailable for your company.</p>
    @elseif ($sellersLeaderboard['entries'] === [])
        <p class="text-body mb-0">No eligible orders for this period.</p>
    @else
        <div class="default-table-area table-top-sellers">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr><th scope="col">Rank</th><th scope="col">Company / Reseller</th><th scope="col">Order Count</th><th scope="col">COD Value (LKR)</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($sellersLeaderboard['entries'] as $entry)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <img src="{{ $entry['logo_uuid'] ? route('files.thumbnail', ['uuid' => $entry['logo_uuid'], 'size' => 'md']) : asset('assets/images/profile.jpg') }}"
                                            class="rounded-circle" style="width: 50px; height: 50px; object-fit: cover;"
                                            alt="{{ $entry['company_name'] }} logo">
                                        <div class="ms-12">
                                            <h3 class="fw-normal mb-1">{{ $entry['company_name'] }}</h3>
                                            <span class="fs-14 text-body">{{ $entry['reseller_name'] }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ number_format($entry['orders']) }}</td>
                                <td>{{ $entry['cod'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
