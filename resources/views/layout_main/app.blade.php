<!doctype html>
<html lang="zxx">

<head>
    <!-- Required meta tags -->
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <!-- Links Of CSS File -->
    <link rel="stylesheet" href="{{ asset('assets/css/sidebar-menu.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/simplebar.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/prism.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/quill.snow.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/remixicon.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/swiper-bundle.min.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/jsvectormap.min.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}" />

    @include('feeder::branding.head', ['portalName' => \Feeder\Core\Support\Branding\PortalBrand::RESELLER])
    @stack('styles')
    <style>
        #layout-menu .menu-link.active,
        #layout-menu .menu-link.active .title,
        #layout-menu .menu-sub .menu-link.active {
            color: #EF4923;
            font-weight: 600;
        }

        #layout-menu .menu-link.active .menu-icon {
            color: #EF4923;
        }
    </style>
    <link rel="stylesheet" href="{{ asset('assets/css/feeder-theme.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/feeder-branding.css') }}" />
</head>

<body class="bg-body-bg">
    @include('feeder::branding.theme-boot')
    @include('feeder::branding.preloader')

    <!-- Start Sidebar Area -->
    <div class="sidebar-area" id="sidebar-area">
        <div class="logo position-relative d-flex align-items-center justify-content-between">
            @php
                $logoHref = route('dashboard');
                if (
                    auth()->check()
                    && app(\Feeder\Core\Services\Order\CallCenterAgentEligibilityService::class)
                        ->isEligible(auth()->user(), (int) auth()->user()->company_id)
                ) {
                    $logoHref = route('cca.dashboard');
                }
            @endphp
            <a href="{{ $logoHref }}" class="d-block text-decoration-none position-relative">
                <img src="{{ asset('assets/images/logo-icon.png') }}" alt="logo-icon" />
            </a>
            <button
                class="sidebar-burger-menu-close bg-transparent py-3 border-0 opacity-0 z-n1 position-absolute top-50 end-0 translate-middle-y"
                id="sidebar-burger-menu-close">
                <span class="border-1 d-block for-dark-burger"
                    style="
              border-bottom: 1px solid #475569;
              height: 1px;
              width: 25px;
              transform: rotate(45deg);
            "></span>
                <span class="border-1 d-block for-dark-burger"
                    style="
              border-bottom: 1px solid #475569;
              height: 1px;
              width: 25px;
              transform: rotate(-45deg);
            "></span>
            </button>
            <button class="sidebar-burger-menu bg-transparent p-0 border-0" id="sidebar-burger-menu">
                <span class="border-1 d-block for-dark-burger"
                    style="border-bottom: 1px solid #475569; height: 1px; width: 25px"></span>
                <span class="border-1 d-block for-dark-burger"
                    style="
              border-bottom: 1px solid #475569;
              height: 1px;
              width: 25px;
              margin: 6px 0;
            "></span>
                <span class="border-1 d-block for-dark-burger"
                    style="border-bottom: 1px solid #475569; height: 1px; width: 25px"></span>
            </button>
        </div>

        {{-- Thousands hard coded lines were there. loll --}}
        <aside id="layout-menu" class="layout-menu menu-vertical menu active" data-simplebar>
            @php
                $user = auth()->user();

                $menu = app(\Feeder\Core\Authorization\Services\MenuService::class)->getForUser($user);

            @endphp

            <ul class="menu-inner">
                @foreach ($menu->getSections() as $section)
                    <li class="menu-title small text-uppercase">
                        <span class="menu-title-text">{{ $section->getTitle() }}</span>
                    </li>

                    @foreach ($section->getItems() as $item)
                        @if ($item->getTitle() === 'Orders')
                            @include('pages.orders.partials.ui-sidebar-orders')
                        @elseif ($item->hasChildren())
                            @php
                                $isOpen = false;
                                foreach ($item->getChildren() as $child) {
                                    if ($child->getRoute() && Route::has($child->getRoute()) && request()->routeIs($child->getRoute())) {
                                        $isOpen = true;
                                    }
                                }
                            @endphp
                            <li class="menu-item {{ $isOpen ? 'open' : '' }}">
                                <a href="javascript:void(0);" class="menu-link menu-toggle">
                                    @if ($item->getIcon())
                                        <span class="material-symbols-outlined menu-icon">{{ $item->getIcon() }}</span>
                                    @endif

                                    <span class="title">{{ $item->getTitle() }}</span>
                                </a>
                                <ul class="menu-sub">
                                    @foreach ($item->getChildren() as $child)
                                        @if ($child->getRoute() && Route::has($child->getRoute()))
                                            @php
                                                $childActive = request()->routeIs($child->getRoute());
                                            @endphp
                                            <li class="menu-item {{ $childActive ? 'active' : '' }}">
                                                <a href="{{ route($child->getRoute()) }}"
                                                    class="menu-link {{ $childActive ? 'active' : '' }}">
                                                    {{ $child->getTitle() }}
                                                </a>
                                            </li>
                                        @elseif (!$child->getRoute())
                                            <li class="menu-item">
                                                <span class="menu-link">
                                                    {{ $child->getTitle() }}
                                                </span>
                                            </li>
                                        @endif
                                    @endforeach
                                </ul>
                            </li>
                        @elseif ($item->getRoute() && Route::has($item->getRoute()))
                            @php
                                $isActive = request()->routeIs($item->getRoute());
                                $badge = $item->getBadge(auth()->user());
                                $liveBadgeKey = match ($item->getTitle()) {
                                    'Notifications' => 'notifications',
                                    'Meetings' => 'meetings',
                                    default => null,
                                };
                            @endphp
                            <li class="menu-item {{ $isActive ? 'active' : '' }}">
                                <a href="{{ route($item->getRoute()) }}"
                                    class="menu-link {{ $isActive ? 'active' : '' }}"
                                    @if ($liveBadgeKey) data-notification-live-menu="{{ $liveBadgeKey }}" @endif>
                                    @if ($item->getIcon())
                                        <span class="material-symbols-outlined menu-icon">{{ $item->getIcon() }}</span>
                                    @endif

                                    <span class="title">{{ $item->getTitle() }}</span>

                                    <span class="count"
                                        @if ($liveBadgeKey) data-notification-live-badge="{{ $liveBadgeKey }}" @endif
                                        @if ($badge === null) hidden style="display:none;" @endif>
                                        {{ $badge ?? '' }}
                                    </span>
                                </a>
                            </li>
                        @endif
                    @endforeach
                @endforeach

                <li class="menu-item">
                    <a href="#" class="menu-link"
                        onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                        <span class="material-symbols-outlined menu-icon">logout</span>
                        <span class="title">Logout</span>
                    </a>
                </li>

                <form id="logout-form" method="POST" action="{{ route('logout') }}" style="display: none;">
                    @csrf
                </form>
            </ul>
        </aside>
    </div>
    <!-- End Sidebar Area -->


    <div class="container-fluid">
        <div class="main-content d-flex flex-column">
            <!-- Start Header Area -->
            <header class="header-area bg-white mb-4 rounded-10 border border-white" id="header-area">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="left-header-content">
                            <ul
                                class="d-flex align-items-center ps-0 mb-0 list-unstyled justify-content-center justify-content-md-start">
                                <li class="d-xl-none">
                                    <button
                                        class="header-burger-menu bg-transparent p-0 border-0 position-relative top-3"
                                        id="header-burger-menu">
                                        <span class="border-1 d-block for-dark-burger"
                                            style="border-bottom: 1px solid #475569;height: 1px;width: 25px;"></span>
                                        <span class="border-1 d-block for-dark-burger"
                                            style="border-bottom: 1px solid #475569;height: 1px;width: 25px;margin: 6px 0;"></span>
                                        <span class="border-1 d-block for-dark-burger"
                                            style="border-bottom: 1px solid #475569;height: 1px;width: 25px;"></span>
                                    </button>
                                </li>
                                <li>
                                    <form class="src-form position-relative">
                                        <input type="text" class="form-control" placeholder="Search here..." />
                                        <div
                                            class="src-btn position-absolute top-50 start-0 translate-middle-y bg-transparent p-0 border-0">
                                            <span class="material-symbols-outlined">search</span>
                                        </div>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="right-header-content mt-3 mt-md-0">
                            <ul
                                class="d-flex align-items-center justify-content-center justify-content-md-end ps-0 mb-0 list-unstyled">
                                <li class="header-right-item light-dark-item">
                                    <div class="light-dark">
                                        <button class="switch-toggle dark-btn p-0 bg-transparent lh-0 border-0"
                                            id="switch-toggle">
                                            <span class="dark"><i
                                                    class="material-symbols-outlined">dark_mode</i></span>
                                            <span class="light"><i
                                                    class="material-symbols-outlined">light_mode</i></span>
                                        </button>
                                    </div>
                                </li>
                                @include('partials.header-notifications')
                                @include('partials.header-profile')
                            </ul>
                        </div>
                    </div>
                </div>
            </header>
            <!-- End Header Area -->

            {{-- ------------------------------------------------------------------------------- --}}
            {{-- ------------------------------------------------------------------------------- --}}
            {{-- ------------------------------------------------------------------------------- --}}
            <!-- Start Main Content Area -->
            <main>
                @yield('content')
            </main>
            {{-- ------------------------------------------------------------------------------- --}}
            {{-- ------------------------------------------------------------------------------- --}}
            {{-- ------------------------------------------------------------------------------- --}}

            <div class="flex-grow-1"></div>

            <!-- Start Footer Area -->
            <footer class="footer-area bg-white text-center rounded-10 rounded-bottom-0">
                <p class="fs-16 text-body">
                    © 2026 <span class="text-secondary">Feeder Global</span>. All rights reserved.
                </p>
            </footer>
            <!-- End Footer Area -->
        </div>
    </div>

    <style>
        <style>@media (max-width: 767.98px) {

            .top-selling-filter-card,
            .top-selling-filter-row {
                width: 100%;
            }

            .top-selling-filter-hint {
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .top-selling-filter-form {
                width: 100%;
                flex-wrap: wrap !important;
                gap: 0.75rem !important;
            }

            .top-selling-date-field {
                width: 100%;
            }

            .top-selling-date-control,
            .top-selling-filter-input {
                width: 100%;
            }

            .top-selling-filter-actions {
                width: 100%;
                flex-wrap: nowrap !important;
            }

            .top-selling-filter-actions .btn {
                flex: 1 1 50%;
                width: 50%;
                min-width: 0;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                white-space: nowrap;
            }
        }
    </style>
    <!-- Start Main Content Area -->

    <!-- Link Of JS File -->
    <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/sidebar-menu.js') }}"></script>
    <script src="{{ asset('assets/js/quill.min.js') }}"></script>
    <script src="{{ asset('assets/js/data-table.js') }}"></script>
    <script src="{{ asset('assets/js/prism.js') }}"></script>
    <script src="{{ asset('assets/js/clipboard.min.js') }}"></script>
    <script src="{{ asset('assets/js/simplebar.min.js') }}"></script>
    <script src="{{ asset('assets/js/apexcharts.min.js') }}"></script>
    <script src="{{ asset('assets/js/echarts.min.js') }}"></script>
    <script src="{{ asset('assets/js/swiper-bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/fullcalendar.main.js') }}"></script>
    <script src="{{ asset('assets/js/jsvectormap.min.js') }}"></script>
    <script src="{{ asset('assets/js/world-merc.js') }}"></script>
    <script src="{{ asset('assets/js/custom/apexcharts.js') }}"></script>
    <script src="{{ asset('assets/js/custom/echarts.js') }}"></script>
    <script src="{{ asset('assets/js/custom/maps.js') }}"></script>
    <script src="{{ asset('assets/js/custom/custom.js') }}"></script>
    @include('feeder::branding.scripts')
    @include('partials.notification-live')
    @stack('scripts')
</body>

</html>
