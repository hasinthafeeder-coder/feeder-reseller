{{-- Reseller Orders navigation under the ORDERS section (no extra Orders wrapper). --}}
@php
    extract(require resource_path('views/pages/orders/partials/ui-urls-data.php'));

    $orderUiActor = auth()->user();
    $orderUiIsCca = $orderUiActor !== null
        && app(\Feeder\Core\Services\Order\CallCenterAgentEligibilityService::class)
            ->isEligible($orderUiActor, (int) $orderUiActor->company_id);
    $orderUiCanView = $orderUiActor?->hasPermission('orders.view') === true;
    $orderUiCanCreate = $orderUiActor?->hasPermission('orders.create') === true;
    // Spreadsheet import + post-import assignment is reseller-owner workflow, not CCA.
    $orderUiCanImport = $orderUiCanCreate && ! $orderUiIsCca;

    $orderUiIsCreate = request()->routeIs('orders.create') && ! request()->filled('ui_screen');
    $orderUiIsCompleted = ($orderUiIsCompletedList ?? false) || $orderUiWorkspace === 'archived';
    $orderUiIsArchived = ($orderUiIsArchivedList ?? false) || $orderUiWorkspace === 'archived-orders';
    $orderUiIsOngoing = request()->routeIs('orders.index')
        && ! $orderUiIsArchitectureList
        && ! $orderUiIsCompleted
        && ! $orderUiIsArchived;
    $orderUiIsCallCenter = $orderUiWorkspace === 'call-center';
    $orderUiIsImport = $orderUiWorkspace === 'import';
    $orderUiIsNew = $orderUiWorkspace === 'new';
@endphp
@if ($orderUiCanCreate || $orderUiCanImport)
<li class="menu-item after-sub-menu {{ $orderUiIsNew || $orderUiIsCreate || $orderUiIsImport ? 'open' : '' }}">
    <a href="javascript:void(0);" class="menu-link menu-toggle">
        <span class="material-symbols-outlined menu-icon">add_shopping_cart</span>
        <span class="title">New Orders</span>
    </a>
    <ul class="menu-sub">
        @if ($orderUiCanCreate)
        <li class="menu-item">
            <a href="{{ $orderUiUrls['create'] }}" class="menu-link {{ $orderUiIsCreate ? 'active' : '' }}">
                Create Order
            </a>
        </li>
        @endif
        @if ($orderUiCanImport)
        <li class="menu-item">
            <a href="{{ $orderUiUrls['import'] }}" class="menu-link {{ $orderUiIsImport ? 'active' : '' }}">
                Import Orders
            </a>
        </li>
        @endif
    </ul>
</li>
@endif
@if ($orderUiCanView)
@php
    $orderUiActiveGroupOpen = $orderUiIsCallCenter
        || request()->routeIs('orders.show')
        || ($orderUiIsOngoing && ! $orderUiIsImport && ! $orderUiIsNew && ! $orderUiIsCallCenter);
@endphp
<li class="menu-item after-sub-menu {{ $orderUiActiveGroupOpen ? 'open' : '' }}">
    <a href="javascript:void(0);" class="menu-link menu-toggle">
        <span class="material-symbols-outlined menu-icon">shopping_cart</span>
        <span class="title">Active Orders</span>
    </a>
    <ul class="menu-sub">
        <li class="menu-item">
            <a href="{{ $orderUiUrls['call_center'] }}" class="menu-link {{ $orderUiIsCallCenter ? 'active' : '' }}">
                Call Center Orders
            </a>
        </li>
        <li class="menu-item">
            <a href="{{ $orderUiUrls['ongoing'] }}" class="menu-link {{ ($orderUiIsOngoing && ! $orderUiIsImport && ! $orderUiIsNew && ! $orderUiIsCallCenter) || request()->routeIs('orders.show') ? 'active' : '' }}">
                Ongoing Orders
            </a>
        </li>
    </ul>
</li>
<li class="menu-item after-sub-menu {{ $orderUiIsCompleted || $orderUiIsArchived ? 'open' : '' }}">
    <a href="javascript:void(0);" class="menu-link menu-toggle">
        <span class="material-symbols-outlined menu-icon">task_alt</span>
        <span class="title">Complete Orders</span>
    </a>
    <ul class="menu-sub">
        <li class="menu-item">
            <a href="{{ $orderUiUrls['completed'] }}" class="menu-link {{ $orderUiIsCompleted ? 'active' : '' }}">
                Completed Orders
            </a>
        </li>
        <li class="menu-item">
            <a href="{{ $orderUiUrls['archived'] }}" class="menu-link {{ $orderUiIsArchived ? 'active' : '' }}">
                Achieved Orders
            </a>
        </li>
    </ul>
</li>
@endif
