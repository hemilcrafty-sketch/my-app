    <style>
        /* Custom styles for the sidebar */
        .selectSubMenu {
            color: #fff;
            background-color: rgb(169 169 169 / 40%);
        }

        .left-side-bar.open {
            left: -281px;
        }
    </style>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
    <div class="header">
        <div class="header-left d-flex align-items-center gap-3">
            <div class="menu-icon" id="sidebarToggleBtn" title="Toggle Menu">
                <i class="fas fa-bars"></i>
            </div>
            <div class="d-none d-sm-block">
                <span class="fw-semibold" style="font-size: 14px; color: #0f172a;">Payment Gateway Kit</span>
            </div>
        </div>
        <div class="header-right d-flex align-items-center gap-3">
            <span class="status-live-pill">
                <span class="status-live-dot"></span>
                Sandbox Ready
            </span>
            @auth
                <span class="d-none d-md-inline text-muted" style="font-size: 13px;">
                    <i class="fas fa-user-circle me-1"></i>{{ Auth::user()->email }}
                </span>
                <form method="POST" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger">
                        <i class="fas fa-sign-out-alt me-1"></i>Logout
                    </button>
                </form>
            @endauth
        </div>
    </div>
<div class="left-side-bar">
    <div class="brand-logo">
        <a href="{{ route('payment_configuration.index') }}">
            <span class="brand-badge"><i class="fas fa-bolt"></i></span>
            <span>Payment Kit</span>
        </a>
        <div class="close-sidebar d-lg-none" id="sidebarCloseBtn" style="cursor:pointer;">
            <i class="fas fa-times text-white"></i>
        </div>
    </div>
    <div class="menu-block customscroll">
        <div class="sidebar-menu">
            <div class="sidebar-section-label">Configuration</div>
            <ul id="accordion-menu">
                    <li>
                        <a href="{{ route('payment_configuration.index') }}"
                            class="dropdown-toggle no-arrow {{ Route::currentRouteName() == 'payment_configuration.index' ? 'selectSubMenu' : '' }}">
                            <span class="micon bi bi-gear"></span><span class="mtext">Payment Configuration</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('plans.index') }}"
                            class="dropdown-toggle no-arrow {{ Route::currentRouteName() == 'plans.index' ? 'selectSubMenu' : '' }}">
                            <span class="micon bi bi-layers"></span><span class="mtext">Plans</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sub_plans.index') }}"
                            class="dropdown-toggle no-arrow {{ Route::currentRouteName() == 'sub_plans.index' ? 'selectSubMenu' : '' }}">
                            <span class="micon bi bi-card-checklist"></span><span class="mtext">Sub Plans</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('offer_packages.index') }}"
                            class="dropdown-toggle no-arrow {{ Route::currentRouteName() == 'offer_packages.index' ? 'selectSubMenu' : '' }}">
                            <span class="micon bi bi-gift"></span><span class="mtext">Offer Packages</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('templates.index') }}"
                            class="dropdown-toggle no-arrow {{ Route::currentRouteName() == 'templates.index' ? 'selectSubMenu' : '' }}">
                            <span class="micon bi bi-file-earmark-richtext"></span><span class="mtext">Templates</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('promo_codes.index') }}"
                            class="dropdown-toggle no-arrow {{ Route::currentRouteName() == 'promo_codes.index' ? 'selectSubMenu' : '' }}">
                            <span class="micon bi bi-tag"></span><span class="mtext">Promo Codes</span>
                        </a>
                    </li>
            </ul>
            <div class="sidebar-section-label">Testing</div>
            <ul>
                    <li>
                        <a href="{{ route('checkout.index') }}"
                            class="dropdown-toggle no-arrow {{ Route::currentRouteName() == 'checkout.index' ? 'selectSubMenu' : '' }}">
                            <span class="micon bi bi-cart-check"></span><span class="mtext">Test Checkout</span>
                        </a>
                    </li>
            </ul>
        </div>
    </div>
</div>
<div class="mobile-menu-overlay" id="mobileMenuOverlay"></div>
<script>
    let isPreviewMode = @json($previewMode ?? false);
    let APP_BASE_URL = @json(config('app.url'));
</script>
