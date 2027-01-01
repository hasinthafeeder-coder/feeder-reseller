@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 mt-1">
            <div>
                <h3 class="mb-1">BizBot Integration</h3>
                <p class="fs-15 text-body mb-0">Issue an API key and secret for this reseller company. Paste them into BizBot to connect. The secret is shown only once.</p>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! empty($issuedSecret))
            <div class="card bg-white border-0 rounded-3 mb-4">
                <div class="card-body p-4">
                    <h4 class="mb-3">Copy these credentials now</h4>
                    <p class="mb-2"><strong>API key:</strong> <code>{{ $issuedKey }}</code></p>
                    <p class="mb-0"><strong>API secret:</strong> <code>{{ $issuedSecret }}</code></p>
                </div>
            </div>
        @endif

        <div class="card bg-white border-0 rounded-3 mb-4">
            <div class="card-body p-4">
                <h4 class="mb-3">API credentials</h4>
                @if ($credential)
                    <p class="mb-2"><strong>API key:</strong> <code>{{ $credential->api_key }}</code></p>
                    <p class="mb-3 text-body">Status: active. The secret is stored hashed and cannot be displayed again.</p>
                    <form method="POST" action="{{ route('integrations.bizbot.rotate') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-primary">Rotate secret</button>
                    </form>
                    <form method="POST" action="{{ route('integrations.bizbot.revoke-credentials') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger">Revoke credentials</button>
                    </form>
                @else
                    <p class="mb-3">No active API key exists for this company.</p>
                    <form method="POST" action="{{ route('integrations.bizbot.issue') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">Issue API key and secret</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="card bg-white border-0 rounded-3">
            <div class="card-body p-4">
                <h4 class="mb-3">Connection</h4>
                @if ($grant)
                    <p class="mb-2">Connected. Grant UUID: <code>{{ $grant->uuid }}</code></p>
                    <p class="mb-3">External tenant: {{ $grant->external_tenant_id ?: '—' }}</p>
                    <form method="POST" action="{{ route('integrations.bizbot.revoke-grant') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger">Revoke connection</button>
                    </form>
                @else
                    <p class="mb-0">Not connected. After issuing credentials, connect from BizBot using the API key and secret.</p>
                @endif
            </div>
        </div>
    </div>
@endsection
