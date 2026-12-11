@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-2 mt-1">
            <div>
                <h3 class="mb-1">Order Follow-ups</h3>
                <p class="fs-15 text-body mb-0">Track reported courier delivery issues, review proposed resolutions, and confirm or reopen tickets.</p>
            </div>
        </div>

        @if (session('status'))
            <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                {{ session('status') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="card bg-white rounded-10 border border-white mb-4">
            <div class="p-20 border-bottom">
                <form method="GET" action="{{ route('order-follow-ups.index') }}" class="row g-3 align-items-end">
                    <div class="col-12 col-md-3">
                        <label class="label fs-14 mb-2" for="followUpSearch">Search</label>
                        <input type="text" class="form-control" id="followUpSearch" name="search"
                            value="{{ $filters['search'] ?? '' }}" placeholder="Ticket ref, order #, tracking #">
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="label fs-14 mb-2" for="followUpStatus">Status</label>
                        <select class="form-select form-control" id="followUpStatus" name="status">
                            <option value="">All statuses</option>
                            @foreach ($statuses as $val => $label)
                                <option value="{{ $val }}" @selected(($filters['status'] ?? '') === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="label fs-14 mb-2" for="followUpIssueType">Issue Type</label>
                        <select class="form-select form-control" id="followUpIssueType" name="issue_type">
                            <option value="">All types</option>
                            @foreach ($issueTypes as $val => $label)
                                <option value="{{ $val }}" @selected(($filters['issue_type'] ?? '') === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4 d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary text-white">Filter</button>
                        <a href="{{ route('order-follow-ups.index') }}" class="btn btn-light border">Clear</a>
                    </div>
                </form>
            </div>

            @if ($tickets->isEmpty())
                <div class="p-20 text-center py-5">
                    <h4 class="fs-18 fw-medium mb-2">No order follow-up tickets</h4>
                    <p class="fs-15 text-body mb-0">You can report an issue from any eligible dispatched order.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Ticket Ref</th>
                                <th>Order #</th>
                                <th>Tracking #</th>
                                <th>Courier Service</th>
                                <th>Issue Type</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Latest Update</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tickets as $ticket)
                                <tr>
                                    <td>
                                        <a href="{{ route('order-follow-ups.show', $ticket->uuid) }}" class="fw-semibold text-decoration-none">
                                            {{ $ticket->reference }}
                                        </a>
                                    </td>
                                    <td>{{ $ticket->order?->order_number ?? '—' }}</td>
                                    <td>{{ $ticket->tracking_number ?: '—' }}</td>
                                    <td>{{ $ticket->courier?->name }} — {{ $ticket->courierService?->name }}</td>
                                    <td>{{ $ticket->issue_type->label() }}</td>
                                    <td>
                                        <span class="badge {{ $ticket->status->badgeClass() }} px-2 py-1">
                                            {{ $ticket->status->label() }}
                                        </span>
                                    </td>
                                    <td>{{ $ticket->created_at?->format('M j, Y g:i A') }}</td>
                                    <td>{{ $ticket->last_activity_at?->diffForHumans() ?? '—' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('order-follow-ups.show', $ticket->uuid) }}" class="btn btn-sm btn-outline-primary">View</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="px-20 py-3">
                    {{ $tickets->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
