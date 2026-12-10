@extends('layouts.panel', ['role' => 'store'])
@section('title', 'Dashboard')
@section('heading', 'Store Dashboard')

@section('content')
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Your store</div>
                <div class="fs-4 fw-bold" id="storeName">-</div>
                <div class="text-muted" id="storeAddress"></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Items in stock</div>
                <div class="stat-number" id="statItems">-</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Low stock items</div>
                <div class="stat-number" id="statLow">-</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
Auth.guard('store', function () {
    api('GET', '/store/dashboard')
        .done(function (res) {
            $('#storeName').text(res.store.name + ' (' + res.store.code + ')');
            $('#storeAddress').text(res.store.address || '');
            $('#statItems').text(res.items);
            $('#statLow').text(res.low_stock);
        })
        .fail(showError);
});
</script>
@endpush