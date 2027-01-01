@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-2 mt-1">
            <div>
                <h3 class="mb-1">Report an Issue</h3>
                <p class="fs-15 text-body mb-0">
                    Order <strong>{{ $order->order_number }}</strong> ·
                    Tracking <strong>{{ $order->shipment?->tracking_number ?: 'N/A' }}</strong> ·
                    Courier <strong>{{ $order->shipment?->courier?->name }} — {{ $order->shipment?->service?->name }}</strong>
                </p>
            </div>
            <a href="{{ route('orders.show', $order->uuid) }}" class="btn btn-light border">Back to Order</a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger mb-3">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card bg-white rounded-10 border border-white mb-4">
            <div class="p-20">
                <form method="POST" action="{{ route('order-follow-ups.store', $order->uuid) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="label fs-14 mb-2" for="issue_type">Issue Type <span class="text-danger">*</span></label>
                        <select class="form-select form-control @error('issue_type') is-invalid @enderror"
                            id="issue_type" name="issue_type" required>
                            <option value="">Select an issue type</option>
                            @foreach ($issueTypes as $val => $label)
                                <option value="{{ $val }}" @selected(old('issue_type') === $val) @disabled(in_array($val, $activeIssueTypes, true))>
                                    {{ $label }}{{ in_array($val, $activeIssueTypes, true) ? ' (Active ticket already exists)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('issue_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="label fs-14 mb-2" for="description">Description (Optional)</label>
                        <textarea class="form-control @error('description') is-invalid @enderror"
                            id="description" name="description" rows="4"
                            placeholder="Describe the issue clearly to help the courier investigate quickly.">{{ old('description') }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-4">
                        <label class="label fs-14 mb-2" for="attachments">
                            Photo / Evidence Attachments (Optional, up to {{ $maxAttachments }} files. Images max 2 MB each; PDF max {{ round($maxAttachmentSizeKb / 1024, 1) }} MB each)
                        </label>
                        <input type="file" class="form-control @error('attachments') is-invalid @enderror"
                            id="attachments" name="attachments[]" multiple accept="image/jpeg,image/png,image/webp,image/gif,.pdf"
                            data-image-upload-validate
                            data-allow-pdf="1"
                            data-pdf-max-bytes="{{ $maxAttachmentSizeKb * 1024 }}"
                            data-image-allowed-types="image/jpeg,image/png,image/webp,image/gif"
                            data-image-type-message="Attachments must be JPG, PNG, WEBP, GIF, or PDF files."
                            data-image-size-message="Image attachments must be 2 MB or smaller.">
                        @error('attachments')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <button type="submit" class="btn btn-primary text-white">Submit Issue Ticket</button>
                    <a href="{{ route('orders.show', $order->uuid) }}" class="btn btn-light border ms-2">Cancel</a>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @include('partials.image-upload-client-validation')
@endpush
