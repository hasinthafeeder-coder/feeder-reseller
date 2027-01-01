@extends('layout_main.app')

@section('content')
    @php
        $actorName = static function ($user): string {
            if ($user === null) {
                return 'System';
            }
            $name = trim(($user->profile?->first_name ?? '').' '.($user->profile?->last_name ?? ''));

            return $name !== '' ? $name : ($user->email ?? 'User #'.$user->id);
        };
    @endphp
    <div class="main-content-container overflow-hidden">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3 mt-1">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <h3 class="mb-0">{{ $ticket->reference }}</h3>
                    <span class="badge {{ $ticket->status->badgeClass() }} px-3 py-2">{{ $ticket->status->label() }}</span>
                    @if ($ticket->resolved_by_admin)
                        <span class="badge bg-dark text-white px-2 py-1">Administratively Closed</span>
                    @endif
                </div>
                <p class="fs-15 text-body mb-0">
                    {{ $ticket->issue_type->label() }} · Order <strong>{{ $ticket->order?->order_number }}</strong>
                    · Tracking <strong>{{ $ticket->tracking_number ?: 'N/A' }}</strong>
                </p>
            </div>
            <a href="{{ route('order-follow-ups.index') }}" class="btn btn-light border">Back to Order Follow-ups</a>
        </div>

        @if (session('status'))
            <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                {{ session('status') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger mb-3">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Action Required Banner when Courier Proposes Resolution --}}
        @if ($canAcceptResolution || $canReopen)
            <div class="card bg-warning bg-opacity-10 border border-warning rounded-10 mb-4">
                <div class="p-20">
                    <h5 class="mb-2">Courier Proposed a Resolution — Your Confirmation Required</h5>
                    <p class="mb-3">{{ $ticket->latest_proposed_resolution }}</p>

                    <div class="row g-3">
                        @if ($canAcceptResolution)
                            <div class="col-12 col-md-6">
                                <form method="POST" action="{{ route('order-follow-ups.accept-resolution', $ticket->uuid) }}" class="bg-white p-3 rounded border">
                                    @csrf
                                    <h6 class="text-success mb-2">Accept Resolution</h6>
                                    <div class="mb-2">
                                        <input type="text" class="form-control form-control-sm" name="note"
                                            placeholder="Optional confirmation note">
                                    </div>
                                    <button type="submit" class="btn btn-success text-white btn-sm">Accept Resolution &amp; Resolve Ticket</button>
                                </form>
                            </div>
                        @endif

                        @if ($canReopen)
                            <div class="col-12 col-md-6">
                                <form method="POST" action="{{ route('order-follow-ups.reopen', $ticket->uuid) }}" enctype="multipart/form-data" class="bg-white p-3 rounded border">
                                    @csrf
                                    <h6 class="text-danger mb-2">Reopen Ticket</h6>
                                    <div class="mb-2">
                                        <textarea class="form-control form-control-sm" name="reason" rows="2" required
                                            placeholder="Explain why further action is needed (required)"></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-danger text-white btn-sm">Reopen Ticket</button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-12 col-lg-8">
                {{-- Original Issue --}}
                <div class="card bg-white rounded-10 border border-white mb-4">
                    <div class="p-20 border-bottom">
                        <h5 class="mb-0">Original Issue</h5>
                    </div>
                    <div class="p-20">
                        <p class="mb-2"><strong>Issue Type:</strong> {{ $ticket->issue_type->label() }}</p>
                        <p class="mb-3">{{ $ticket->description ?: 'No additional description provided.' }}</p>
                        @if ($ticket->initialAttachments->isNotEmpty())
                            <div class="border-top pt-3">
                                <h6 class="fs-14 mb-2">Attachments</h6>
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach ($ticket->initialAttachments as $attachment)
                                        <a href="{{ route('order-follow-ups.attachments.show', [$ticket->uuid, $attachment->uuid]) }}"
                                            target="_blank" class="btn btn-sm btn-outline-secondary">
                                            {{ $attachment->original_name }} ({{ $attachment->formattedSize() }})
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Proposed Resolutions History --}}
                @if ($ticket->resolutions->isNotEmpty())
                    <div class="card bg-white rounded-10 border border-white mb-4">
                        <div class="p-20 border-bottom">
                            <h5 class="mb-0">Proposed Resolutions</h5>
                        </div>
                        <div class="p-20">
                            @foreach ($ticket->resolutions as $res)
                                <div class="border rounded p-3 mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <strong>Attempt #{{ $res->attempt_number }}</strong>
                                        <span class="badge bg-secondary bg-opacity-10 text-dark">{{ $res->outcome->label() }}</span>
                                    </div>
                                    <p class="mb-2">{{ $res->summary }}</p>
                                    <div class="fs-12 text-muted">Proposed {{ $res->proposed_at?->format('M j, Y g:i A') }}</div>
                                    @if ($res->response_note)
                                        <div class="mt-2 p-2 bg-light rounded fs-13">
                                            <strong>Your Response:</strong> {{ $res->response_note }}
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Conversation --}}
                <div class="card bg-white rounded-10 border border-white mb-4">
                    <div class="p-20 border-bottom">
                        <h5 class="mb-0">Conversation &amp; Courier Updates</h5>
                    </div>
                    <div class="p-20">
                        @forelse ($ticket->comments as $comment)
                            <div class="border-bottom pb-3 mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div>
                                        <strong>{{ $actorName($comment->author) }}</strong>
                                        <span class="badge bg-light text-dark border ms-1">{{ $comment->author_role }}</span>
                                        <span class="badge bg-info bg-opacity-10 text-info ms-1">{{ $comment->comment_type->label() }}</span>
                                    </div>
                                    <small class="text-muted">{{ $comment->created_at?->format('M j, Y g:i A') }}</small>
                                </div>
                                <p class="mb-2">{{ $comment->body }}</p>
                                @if ($comment->attachments->isNotEmpty())
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach ($comment->attachments as $att)
                                            <a href="{{ route('order-follow-ups.attachments.show', [$ticket->uuid, $att->uuid]) }}"
                                                target="_blank" class="btn btn-sm btn-outline-secondary">
                                                {{ $att->original_name }} ({{ $att->formattedSize() }})
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @empty
                            <p class="text-muted mb-0">No updates posted yet.</p>
                        @endforelse
                    </div>
                </div>

                @if ($canComment)
                    <div class="card bg-white rounded-10 border border-white mb-4">
                        <div class="p-20 border-bottom">
                            <h5 class="mb-0">Add Follow-up Comment</h5>
                        </div>
                        <div class="p-20">
                            <form method="POST" action="{{ route('order-follow-ups.comments.store', $ticket->uuid) }}" enctype="multipart/form-data">
                                @csrf
                                <div class="mb-3">
                                    <textarea class="form-control" name="body" rows="3" required placeholder="Write a comment...">{{ old('body') }}</textarea>
                                </div>
                                <div class="mb-3">
                                    <input type="file" class="form-control" name="attachments[]" multiple accept="image/jpeg,image/png,image/webp,image/gif,.pdf"
                                        data-image-upload-validate
                                        data-allow-pdf="1"
                                        data-pdf-max-bytes="{{ ($maxAttachmentSizeKb ?? 5120) * 1024 }}"
                                        data-image-allowed-types="image/jpeg,image/png,image/webp,image/gif"
                                        data-image-type-message="Attachments must be JPG, PNG, WEBP, GIF, or PDF files."
                                        data-image-size-message="Image attachments must be 2 MB or smaller.">
                                    <div class="fs-12 text-body mt-1">Images up to 2 MB each. PDF up to {{ round(($maxAttachmentSizeKb ?? 5120) / 1024, 1) }} MB each.</div>
                                </div>
                                <button type="submit" class="btn btn-primary text-white">Post Comment</button>
                            </form>
                        </div>
                    </div>
                @endif
            </div>

            <div class="col-12 col-lg-4">
                <div class="card bg-white rounded-10 border border-white mb-4">
                    <div class="p-20 border-bottom">
                        <h5 class="mb-0">Order &amp; Tracking Details</h5>
                    </div>
                    <div class="p-20">
                        <dl class="row mb-0 fs-14">
                            <dt class="col-5 text-muted">Order #</dt>
                            <dd class="col-7 fw-medium">{{ $ticket->order?->order_number ?? '—' }}</dd>
                            <dt class="col-5 text-muted">Tracking #</dt>
                            <dd class="col-7 fw-medium">{{ $ticket->tracking_number ?: '—' }}</dd>
                            <dt class="col-5 text-muted">Courier</dt>
                            <dd class="col-7">{{ $ticket->courier?->name }} — {{ $ticket->courierService?->name }}</dd>
                            <dt class="col-5 text-muted">Created</dt>
                            <dd class="col-7">{{ $ticket->created_at?->format('M j, Y g:i A') }}</dd>
                            @if ($ticket->resolved_at)
                                <dt class="col-5 text-muted">Resolved At</dt>
                                <dd class="col-7">{{ $ticket->resolved_at->format('M j, Y g:i A') }}</dd>
                            @endif
                        </dl>
                    </div>
                </div>

                <div class="card bg-white rounded-10 border border-white mb-4">
                    <div class="p-20 border-bottom">
                        <h5 class="mb-0">Status History</h5>
                    </div>
                    <div class="p-20">
                        @foreach ($ticket->statusHistories as $history)
                            <div class="border-start border-2 ps-3 pb-3">
                                <div class="fw-medium fs-14">
                                    {{ $history->from_status ? $history->from_status->label().' → ' : '' }}{{ $history->to_status->label() }}
                                </div>
                                <div class="fs-12 text-muted">
                                    {{ $actorName($history->actor) }} ({{ $history->actor_role }}) · {{ $history->created_at?->format('M j, Y g:i A') }}
                                </div>
                                @if ($history->note)
                                    <div class="fs-13 mt-1">{{ $history->note }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @include('partials.image-upload-client-validation')
@endpush
