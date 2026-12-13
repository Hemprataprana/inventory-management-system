<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Inventory System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>

<body class="d-none" id="appBody">
    <nav class="navbar navbar-dark bg-dark px-3">
        <span class="navbar-brand mb-0"><i class="bi bi-box-seam me-2"></i>Inventory System</span>
        <div class="d-flex align-items-center text-white">
            <span class="me-3">
                <a href="/{{ $role }}/profile" class="text-white text-decoration-none" title="My profile">
                    <i class="bi bi-person-circle me-1"></i><span id="navUserName"></span>
                </a>
                <span class="badge bg-secondary ms-1">{{ ucfirst($role) }}</span>
            </span>
            <button id="logoutBtn" class="btn btn-outline-light btn-sm">Logout</button>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <aside class="col-md-3 col-lg-2 bg-white border-end sidebar p-0">
                <div class="list-group list-group-flush">
                    @if ($role === 'admin')
                        <a href="/admin/dashboard"
                            class="list-group-item list-group-item-action {{ request()->is('admin/dashboard') ? 'active' : '' }}">
                            <i class="bi bi-speedometer2 me-2"></i>Dashboard
                        </a>
                        <a href="/admin/users"
                            class="list-group-item list-group-item-action {{ request()->is('admin/users') ? 'active' : '' }}">
                            <i class="bi bi-person-check me-2"></i>User Approvals
                        </a>
                        <a href="/admin/stores"
                            class="list-group-item list-group-item-action {{ request()->is('admin/stores') ? 'active' : '' }}">
                            <i class="bi bi-shop me-2"></i>Stores
                        </a>
                        <a href="/admin/categories"
                            class="list-group-item list-group-item-action {{ request()->is('admin/categories') ? 'active' : '' }}">
                            <i class="bi bi-tags me-2"></i>Categories
                        </a>
                        <a href="/admin/products"
                            class="list-group-item list-group-item-action {{ request()->is('admin/products') ? 'active' : '' }}">
                            <i class="bi bi-box me-2"></i>Products
                        </a>
                        <a href="/admin/warehouse"
                            class="list-group-item list-group-item-action {{ request()->is('admin/warehouse') ? 'active' : '' }}">
                            <i class="bi bi-building me-2"></i>Warehouse
                        </a>
                        <a href="/admin/ledger"
                            class="list-group-item list-group-item-action {{ request()->is('admin/ledger') ? 'active' : '' }}">
                            <i class="bi bi-journal-text me-2"></i>Stock Ledger
                        </a>
                        <a href="/admin/allocations"
                            class="list-group-item list-group-item-action {{ request()->is('admin/allocations') ? 'active' : '' }}">
                            <i class="bi bi-arrow-left-right me-2"></i>Allocations
                        </a>
                        <a href="/admin/requests"
                            class="list-group-item list-group-item-action {{ request()->is('admin/requests') ? 'active' : '' }}">
                            <i class="bi bi-inbox me-2"></i>Stock Requests
                        </a>
                        <a href="/admin/reports"
                            class="list-group-item list-group-item-action {{ request()->is('admin/reports') ? 'active' : '' }}">
                            <i class="bi bi-bar-chart-line me-2"></i>Reports
                        </a>
                        <a href="/admin/audit-log"
                            class="list-group-item list-group-item-action {{ request()->is('admin/audit-log') ? 'active' : '' }}">
                            <i class="bi bi-shield-check me-2"></i>Audit Log
                        </a>
                        <a href="/admin/damage-reports"
                            class="list-group-item list-group-item-action {{ request()->is('admin/damage-reports') ? 'active' : '' }}">
                            <i class="bi bi-exclamation-octagon me-2"></i>Damage Reports
                        </a>

                    @else
                        <a href="/store/dashboard"
                            class="list-group-item list-group-item-action {{ request()->is('store/dashboard') ? 'active' : '' }}">
                            <i class="bi bi-speedometer2 me-2"></i>Dashboard
                        </a>
                        <a href="/store/incoming"
                            class="list-group-item list-group-item-action {{ request()->is('store/incoming') ? 'active' : '' }}">
                            <i class="bi bi-truck me-2"></i>Incoming Stock
                        </a>
                        <a href="/store/requests"
                            class="list-group-item list-group-item-action {{ request()->is('store/requests') ? 'active' : '' }}">
                            <i class="bi bi-send me-2"></i>Restock Requests
                        </a>
                        <a href="/store/stock"
                            class="list-group-item list-group-item-action {{ request()->is('store/stock') ? 'active' : '' }}">
                            <i class="bi bi-boxes me-2"></i>My Stock
                        </a>
                        <a href="/store/history"
                            class="list-group-item list-group-item-action {{ request()->is('store/history') ? 'active' : '' }}">
                            <i class="bi bi-clock-history me-2"></i>History
                        </a>
                    @endif
                </div>
            </aside>

            <main class="col-md-9 col-lg-10 p-4">
                <h4 class="mb-4">@yield('heading')</h4>
                @yield('content')
            </main>
        </div>
    </div>

    <div id="toastArea"></div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ asset('js/app.js') }}"></script>
    @stack('scripts')
</body>

</html>