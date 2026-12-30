@php
    $navbarIdentity = $navbarIdentity ?? [
        'company_name' => '',
        'user_name' => '',
        'logo_url' => asset('assets/images/profile.jpg'),
        'logo_alt' => 'Company logo',
    ];
    $navbarCompanyName = trim((string) ($navbarIdentity['company_name'] ?? ''));
    $navbarUserName = trim((string) ($navbarIdentity['user_name'] ?? ''));
    $navbarLogoUrl = (string) ($navbarIdentity['logo_url'] ?? asset('assets/images/profile.jpg'));
    $navbarLogoAlt = (string) ($navbarIdentity['logo_alt'] ?? 'Company logo');
    $navbarPrimaryLabel = $navbarCompanyName !== '' ? $navbarCompanyName : $navbarUserName;
    $navbarSecondaryLabel = $navbarCompanyName !== '' ? $navbarUserName : '';
@endphp
<li class="header-right-item">
    <div class="dropdown admin-profile">
        <div class="d-flex align-items-center bg-transparent border-0 text-start p-0 cursor dropdown-toggle"
            data-bs-toggle="dropdown" aria-expanded="false">
            <div class="flex-shrink-0 position-relative">
                <img class="rounded-circle admin-img-width-for-mobile header-navbar-logo"
                    src="{{ $navbarLogoUrl }}" alt="{{ $navbarLogoAlt }}" />
                <span
                    class="d-block bg-success-60 border border-2 border-white rounded-circle position-absolute end-0 bottom-0"
                    style="width: 11px; height: 11px"></span>
            </div>
            <div class="header-navbar-identity">
                @if ($navbarPrimaryLabel !== '')
                    <span class="company-name fw-medium text-secondary">{{ $navbarPrimaryLabel }}</span>
                @endif
                @if ($navbarSecondaryLabel !== '')
                    <span class="user-name text-body">{{ $navbarSecondaryLabel }}</span>
                @endif
            </div>
        </div>

        <div class="dropdown-menu border-0 bg-white dropdown-menu-end">
            <div class="d-flex align-items-center info">
                <div class="flex-shrink-0">
                    <img class="rounded-circle admin-img-width-for-mobile header-navbar-logo"
                        src="{{ $navbarLogoUrl }}" alt="{{ $navbarLogoAlt }}" />
                </div>
                <div class="flex-grow-1 ms-10 header-navbar-dropdown-identity">
                    @if ($navbarPrimaryLabel !== '')
                        <h3 class="fw-medium fs-17 mb-0">{{ $navbarPrimaryLabel }}</h3>
                    @endif
                    @if ($navbarSecondaryLabel !== '')
                        <span class="fs-15 fw-medium">{{ $navbarSecondaryLabel }}</span>
                    @endif
                </div>
            </div>
            <ul class="admin-link mb-0 list-unstyled">
                <li>
                    <a href="#"
                        class="dropdown-item admin-item-link d-flex align-items-center text-body"
                        onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                        <i class="material-symbols-outlined">logout</i>
                        <span class="ms-2">Logout</span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</li>
