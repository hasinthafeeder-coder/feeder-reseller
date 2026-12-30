@extends('layout_main.app')

@push('styles')
    <style>
        .orders-list-prototype .search-filter-card .search-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            align-items: stretch;
        }

        .orders-list-prototype .search-filter-card .search-input-wrap {
            flex: 1 1 280px;
            position: relative;
        }

        .orders-list-prototype .search-filter-card .search-input-wrap .material-symbols-outlined {
            position: absolute;
            left: 0.7rem;
            top: 50%;
            transform: translateY(-50%);
            font-size: 18px;
            color: #94a3b8;
            pointer-events: none;
        }

        .orders-list-prototype .search-filter-card .search-input-wrap input {
            padding-left: 2.35rem;
        }

        .orders-list-prototype .orders-table {
            width: 100%;
            margin: 0;
            font-size: 13px;
        }

        .orders-list-prototype .orders-table thead th {
            font-size: 11px;
            font-weight: 650;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: var(--feeder-table-header-color, #334155);
            white-space: nowrap;
            border-bottom: 1px solid var(--feeder-table-header-border, rgba(239, 73, 35, 0.16));
            padding: 0.7rem 0.65rem;
            background-color: var(--feeder-table-header-bg, #fde5e0);
        }

        .orders-list-prototype .orders-table tbody td {
            padding: 0.8rem 0.65rem;
            vertical-align: top;
            border-bottom: 1px solid rgba(15, 23, 42, 0.06);
            background-color: #fff;
        }

        .orders-list-prototype .orders-table tbody tr:hover td {
            background-color: #f8fafc;
        }

        .orders-list-prototype .order-number {
            font-weight: 700;
            color: #0f172a;
            line-height: 1.25;
        }

        .orders-list-prototype .order-sub {
            font-size: 12px;
            color: #64748b;
            margin-top: 0.15rem;
            line-height: 1.35;
        }

        .orders-list-prototype .customer-name {
            font-weight: 600;
            color: #0f172a;
            line-height: 1.25;
        }

        .orders-list-prototype .order-action-link {
            color: #ef4923;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
        }

        .orders-list-prototype .order-action-link:hover,
        .orders-list-prototype .order-action-link:focus-visible {
            color: #c53716;
            text-decoration: underline;
        }

        .orders-list-prototype .badge-status {
            display: inline-flex;
            align-items: center;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 0.28rem 0.55rem;
            border-radius: 4px;
            line-height: 1.2;
            white-space: nowrap;
            background: #e9ecef;
            color: #41464b;
        }

        .orders-list-prototype .badge-status.is-pending { background: rgba(239, 73, 35, 0.12); color: #ef4923; }
        .orders-list-prototype .badge-status.is-confirmed { background: #cff4fc; color: #055160; }
        .orders-list-prototype .badge-status.is-cancelled { background: #f8d7da; color: #842029; }

        .orders-list-prototype .results-meta {
            font-size: 12px;
            color: #64748b;
        }

        .orders-list-prototype .orders-pagination {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 1.25rem;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
        }

        .orders-list-prototype .orders-pagination-actions {
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }

        .orders-list-prototype .empty-state {
            text-align: center;
            padding: 2.75rem 1.25rem;
        }

        .orders-list-prototype .empty-state .material-symbols-outlined {
            font-size: 42px;
            color: #ef4923;
            margin-bottom: 0.75rem;
        }

        .orders-list-prototype .empty-state h4 {
            font-size: 17px;
            font-weight: 650;
            margin-bottom: 0.35rem;
        }

        .orders-list-prototype .empty-state p {
            font-size: 14px;
            color: #64748b;
            margin: 0 auto;
            max-width: 440px;
        }
    </style>
    @include('pages.orders.partials.ui-styles')
@endpush

@section('content')
<div class="main-content-container overflow-hidden orders-list-prototype" id="resellerOrderSearchPage">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-2 mt-1">
        <div>
            <h3 class="mb-1">Order Search</h3>
            <p class="fs-15 text-body mb-0">
                Find any order in your company by order number, customer name, contact number or tracking number.
            </p>
        </div>
    </div>

    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb align-items-center mb-0 lh-1">
            <li class="breadcrumb-item">
                <a href="{{ route('dashboard') }}" class="d-flex align-items-center text-decoration-none">
                    <i class="ri-home-8-line fs-15 text-primary me-1"></i>
                    <span class="text-body fs-14 hover">Dashboard</span>
                </a>
            </li>
            <li class="breadcrumb-item active" aria-current="page">
                <span class="text-secondary">Order Search</span>
            </li>
        </ol>
    </nav>

    @if ($errors->has('q'))
        <div class="alert alert-danger" role="alert" id="orderSearchError">
            {{ $errors->first('q') }}
        </div>
    @endif

    <div class="card bg-white rounded-10 border border-white mb-3 search-filter-card">
        <div class="p-20">
            <form method="GET" action="{{ route('orders.search') }}" id="orderSearchForm" role="search">
                <div class="search-row">
                    <div class="search-input-wrap">
                        <span class="material-symbols-outlined">search</span>
                        <label for="orderSearchInput" class="visually-hidden">Search orders</label>
                        <input type="search" class="form-control" id="orderSearchInput" name="q"
                            value="{{ old('q', $searchTerm) }}"
                            minlength="{{ \App\Http\Requests\Order\SearchOrderRequest::MIN_LENGTH }}"
                            maxlength="{{ \App\Http\Requests\Order\SearchOrderRequest::MAX_LENGTH }}"
                            placeholder="Order number, customer name, contact number or tracking number"
                            autocomplete="off" autofocus required>
                    </div>
                    <button type="submit" class="btn btn-primary text-white" id="orderSearchSubmit">
                        <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
                        <span class="btn-label">Search</span>
                    </button>
                    <a href="{{ route('orders.search') }}" class="btn btn-light border" id="orderSearchClear">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card bg-white rounded-10 border border-white mb-4">
        @if ($results === null)
            <div class="empty-state" id="orderSearchPrompt">
                <span class="material-symbols-outlined">manage_search</span>
                <h4>Search all company orders</h4>
                <p>
                    Results include every status, from pending and call-center orders to dispatched,
                    delivered and returned orders.
                </p>
            </div>
        @else
            <div class="p-20 border-bottom">
                <h4 class="fs-18 mb-0">Results</h4>
                <div class="results-meta mt-1" id="orderSearchResultsMeta">
                    @if ($results->total() > 0)
                        Showing {{ number_format($results->firstItem()) }}–{{ number_format($results->lastItem()) }}
                        of {{ number_format($results->total()) }} order(s) for “{{ $searchTerm }}”
                    @else
                        No orders found for “{{ $searchTerm }}”
                    @endif
                </div>
            </div>

            @if ($results->total() === 0)
                <div class="empty-state" id="orderSearchEmpty">
                    <span class="material-symbols-outlined">search_off</span>
                    <h4>No matching orders</h4>
                    <p>
                        Check the order number, tracking number or contact number, or try part of the customer's name.
                    </p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle orders-table" id="orderSearchTable">
                        <thead>
                            <tr>
                                <th scope="col">Order ID</th>
                                <th scope="col">Customer</th>
                                <th scope="col">Contact</th>
                                <th scope="col">Status</th>
                                <th scope="col">Courier / Tracking</th>
                                <th scope="col">Assigned CCA</th>
                                <th scope="col">Created</th>
                                <th scope="col" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($results as $order)
                                <tr>
                                    <td><div class="order-number">{{ $order['orderNumber'] !== '' ? $order['orderNumber'] : '—' }}</div></td>
                                    <td><div class="customer-name">{{ $order['customerName'] }}</div></td>
                                    <td>
                                        <div>{{ $order['customerPhone'] }}</div>
                                        @if ($order['secondaryPhone'] !== '')
                                            <div class="order-sub">{{ $order['secondaryPhone'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge-status is-{{ str_replace('_', '-', $order['status']) }}">{{ $order['statusLabel'] }}</span>
                                    </td>
                                    <td>
                                        @if ($order['trackingId'])
                                            <div>{{ $order['courierName'] ?? '—' }}</div>
                                            <div class="order-sub">{{ $order['trackingId'] }}</div>
                                        @else
                                            <span class="order-sub">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($order['ccaName'])
                                            {{ $order['ccaName'] }}
                                        @else
                                            <span class="order-sub">Unassigned</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="order-sub">{{ $order['createdAt']?->format('Y-m-d H:i') ?? '—' }}</div>
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ $order['showUrl'] }}" class="order-action-link">View</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($results->hasPages())
                    <nav class="orders-pagination" aria-label="Search results pages" id="orderSearchPagination">
                        <div class="results-meta">
                            Page {{ $results->currentPage() }} of {{ $results->lastPage() }}
                        </div>
                        <div class="orders-pagination-actions">
                            @if ($results->onFirstPage())
                                <span class="btn btn-sm btn-light border disabled" aria-disabled="true">Previous</span>
                            @else
                                <a href="{{ $results->previousPageUrl() }}" class="btn btn-sm btn-light border" rel="prev">Previous</a>
                            @endif
                            @if ($results->hasMorePages())
                                <a href="{{ $results->nextPageUrl() }}" class="btn btn-sm btn-light border" rel="next">Next</a>
                            @else
                                <span class="btn btn-sm btn-light border disabled" aria-disabled="true">Next</span>
                            @endif
                        </div>
                    </nav>
                @endif
            @endif
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('orderSearchForm');
        const button = document.getElementById('orderSearchSubmit');

        if (!form || !button) {
            return;
        }

        const spinner = button.querySelector('.spinner-border');
        const label = button.querySelector('.btn-label');

        form.addEventListener('submit', function () {
            button.disabled = true;
            spinner.classList.remove('d-none');
            label.textContent = 'Searching...';
        });

        window.addEventListener('pageshow', function () {
            button.disabled = false;
            spinner.classList.add('d-none');
            label.textContent = 'Search';
        });
    })();
</script>
@endpush
