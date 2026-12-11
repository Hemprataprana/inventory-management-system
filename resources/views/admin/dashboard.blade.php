@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Dashboard')
@section('heading', 'Admin Dashboard')
@section('content')
    @php
        $cards = [
            ['id' => 'statStores', 'label' => 'Stores', 'icon' => 'shop', 'link' => '/admin/stores'],
            ['id' => 'statStoreUsers', 'label' => 'Active store users', 'icon' => 'people', 'link' => '/admin/users?status=approved'],
            ['id' => 'statPending', 'label' => 'Pending approvals', 'icon' => 'hourglass-split', 'link' => '/admin/users?status=pending'],
            ['id' => 'statProducts', 'label' => 'Products', 'icon' => 'box', 'link' => '/admin/products'],
            ['id' => 'statCategories', 'label' => 'Categories', 'icon' => 'tags', 'link' => '/admin/categories'],
        ];
    @endphp
    <div class="row g-3">
        @foreach ($cards as $c)
            <div class="col-6 col-lg-4">
                <a href="{{ $c['link'] }}" class="text-decoration-none text-dark">
                    <div class="card stat-card shadow-sm h-100">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="text-muted small">{{ $c['label'] }}</div>
                                <div class="stat-number" id="{{ $c['id'] }}">-</div>
                            </div>
                            <i class="bi bi-{{ $c['icon'] }} fs-1 text-primary"></i>
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
@endsection
@push('scripts')
    <script>
        Auth.guard('admin', function () {
            api('GET', '/admin/dashboard')
                .done(function (s) {
                    $('#statStores').text(s.stores);
                    $('#statStoreUsers').text(s.store_users);
                    $('#statPending').text(s.pending_users);
                    $('#statProducts').text(s.products);
                    $('#statCategories').text(s.categories);
                })
                .fail(showError);
        });
    </script>
@endpush