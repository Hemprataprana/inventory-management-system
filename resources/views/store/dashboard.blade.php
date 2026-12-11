@extends('layouts.panel', ['role' => 'store'])
@section('title', 'Dashboard')
@section('heading', 'Store Dashboard')

@section('content')
<div id="incomingAlert" class="alert alert-warning d-none">
    <i class="bi bi-truck me-1"></i><span id="incomingText"></span>
    <a href="/store/incoming" class="alert-link">Review now</a>
</div>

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
    <div class="col-4 col-lg-2">
        <a href="/store/incoming" class="text-decoration-none text-dark">
            <div class="card stat-card shadow-sm h-100" id="cardIncoming">
                <div class="card-body">
                    <div class="text-muted small">Incoming</div>
                    <div class="stat-number" id="statIncoming">-</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-4 col-lg-2">
        <a href="/store/stock" class="text-decoration-none text-dark">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Items in stock</div>
                    <div class="stat-number" id="statItems">-</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-4 col-lg-2">
        <a href="/store/stock?level=low" class="text-decoration-none text-dark">
            <div class="card stat-card shadow-sm h-100" id="cardLow">
                <div class="card-body">
                    <div class="text-muted small">Low stock</div>
                    <div class="stat-number" id="statLow">-</div>
                </div>
            </div>
        </a>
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
            $('#statIncoming').text(res.incoming);
            $('#statItems').text(res.items);
            $('#statLow').text(res.low_stock);
            $('#cardIncoming').toggleClass('stat-warning', res.incoming > 0);
            $('#cardLow').toggleClass('stat-danger', res.low_stock > 0);

            if (res.incoming > 0) {
                $('#incomingText').text(res.incoming + (res.incoming === 1
                    ? ' allocation is waiting for your confirmation.'
                    : ' allocations are waiting for your confirmation.'));
                $('#incomingAlert').removeClass('d-none');
            }
        })
        .fail(showError);
});
</script>
@endpush