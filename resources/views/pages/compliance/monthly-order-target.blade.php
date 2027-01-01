@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 mt-1">
            <h3 class="mb-0">Account Suspended — Monthly Order Target Fine</h3>
        </div>

        @if (session('success'))
            <div class="alert alert-success" role="alert">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <p class="mb-3">
                Your reseller account is temporarily suspended because the monthly eligible-order target was missed.
                Upload proof of fine payment below. Uploading a receipt does <strong>not</strong> reactivate the account
                automatically — an administrator must approve the receipt or manually reactivate the account.
            </p>

            @if ($company?->suspension_reason)
                <p class="text-muted fs-14 mb-0">
                    Suspension reason: {{ $company->suspension_reason->label() }}
                </p>
            @endif
        </div>

        @if (! $obligation)
            <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                <p class="mb-0 text-muted">
                    No unpaid monthly order-target fine was found for your company. Contact Feeder support if you believe this is an error.
                </p>
            </div>
        @else
            <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                <h5 class="mb-3">Fine details</h5>
                <ul class="list-unstyled mb-0">
                    <li class="mb-2"><strong>Month:</strong> {{ $obligation->periodLabel() }}</li>
                    <li class="mb-2"><strong>Market:</strong> {{ $obligation->market?->name ?? $obligation->market_code_snapshot }}</li>
                    <li class="mb-2"><strong>Required target:</strong> {{ number_format((int) $obligation->target_count_snapshot) }} eligible orders</li>
                    <li class="mb-2"><strong>Eligible delivered orders:</strong> {{ number_format((int) $obligation->eligible_order_count) }}</li>
                    <li class="mb-2">
                        <strong>Fine amount:</strong>
                        {{ $obligation->currency_code_snapshot }}
                        {{ number_format((float) $obligation->fine_amount_snapshot, 2) }}
                    </li>
                </ul>
            </div>

            <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                <h5 class="mb-3">Receipt submission</h5>

                @if ($latestReceipt)
                    <div class="mb-3">
                        <div><strong>Status:</strong> {{ $latestReceipt->review_status?->label() ?? $latestReceipt->review_status }}</div>
                        <div class="text-muted fs-14">Submitted {{ $latestReceipt->submitted_at?->format('M d, Y H:i') }}</div>
                        @if ($latestReceipt->file_uuid)
                            <div class="mt-1">
                                <a href="{{ route('files.download', $latestReceipt->file_uuid) }}">Download submitted receipt</a>
                            </div>
                        @endif
                        @if ($latestReceipt->review_status?->value === 'REJECTED' && $latestReceipt->rejection_remark)
                            <div class="alert alert-danger mt-3 mb-0">
                                <strong>Rejection remark:</strong> {{ $latestReceipt->rejection_remark }}
                            </div>
                        @endif
                    </div>
                @endif

                @php
                    $canUpload = ! $latestReceipt
                        || $latestReceipt->review_status?->value === 'REJECTED';
                @endphp

                @if ($canUpload)
                    <form action="{{ route('compliance.upload') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Payment receipt (PDF up to 10 MB; JPG or JPEG images up to 2 MB)</label>
                            <input type="file" name="receipt" class="form-control" accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" required
                                data-image-upload-validate
                                data-allow-pdf="1"
                                data-image-allowed-types="image/jpeg"
                                data-image-type-message="Receipt images must be JPG or JPEG files."
                                data-image-size-message="Receipt images must be 2 MB or smaller.">
                        </div>
                        <button type="submit" class="btn btn-primary text-white">
                            {{ $latestReceipt ? 'Upload replacement receipt' : 'Upload receipt' }}
                        </button>
                    </form>
                @elseif ($latestReceipt?->review_status?->value === 'PENDING_REVIEW')
                    <p class="text-muted mb-0">Your receipt is pending admin review.</p>
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary">Log out</button>
        </form>
    </div>
@endsection

@push('scripts')
    @include('partials.image-upload-client-validation')
@endpush
