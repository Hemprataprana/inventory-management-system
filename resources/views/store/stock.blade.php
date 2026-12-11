@extends('layouts.panel', ['role' => 'store'])
@section('title', 'My Stock')
@section('heading', 'My Stock')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white">
        <div class="row g-2 align-items-center">
            <div class="col-md-5">
                <input id="search" type="search" class="form-control form-control-sm" placeholder="Search name or SKU...">
            </div>
            <div class="col-6 col-md-3">
                <select id="filterLevel" class="form-select form-select-sm">
                    <option value="">All stock levels</option>
                    <option value="in">In stock</option>
                    <option value="low">Low stock</option>
                    <option value="out">Out of stock</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <button id="clearBtn" class="btn btn-outline-secondary btn-sm w-100" disabled>Clear</button>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Product</th>
                    <th class="d-none d-md-table-cell">Category</th>
                    <th>Quantity</th>
                    <th class="d-none d-sm-table-cell">Price</th>
                </tr>
            </thead>
            <tbody id="stockBody"></tbody>
        </table>
    </div>

    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
        <button id="prevBtn" class="btn btn-outline-secondary btn-sm">Previous</button>
        <span id="pageInfo" class="small text-muted"></span>
        <button id="nextBtn" class="btn btn-outline-secondary btn-sm">Next</button>
    </div>
</div>
@endsection

@push('scripts')
<script>
const state = { page: 1 };
let searchTimer = null, listRequest = null;

function filters() {
    return { q: $('#search').val().trim(), level: $('#filterLevel').val() };
}

function levelBadge(qty, reorder) {
    if (qty === 0) return '<span class="badge bg-danger">Out of stock</span>';
    if (qty <= reorder) return '<span class="badge bg-warning text-dark">Low</span>';
    return '<span class="badge bg-success">In stock</span>';
}

function stockRow(s) {
    const p = s.product, qty = Number(s.quantity);
    return '<tr>' +
        '<td><div class="fw-semibold">' + esc(p.name) + '</div><div class="small text-muted"><code>' + esc(p.sku) + '</code></div></td>' +
        '<td class="d-none d-md-table-cell">' + esc(p.category ? p.category.name : '-') + '</td>' +
        '<td><span class="fw-bold">' + qty + '</span> ' + esc(p.unit) + '<div>' + levelBadge(qty, p.reorder_level) + '</div></td>' +
        '<td class="d-none d-sm-table-cell">' + formatMoney(p.price) + '</td>' +
    '</tr>';
}

function loadStock() {
    const f = filters();
    $('#clearBtn').prop('disabled', !(f.q || f.level));

    if (listRequest) listRequest.abort();
    $('#stockBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/store/stock', $.extend({}, f, { page: state.page }));

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadStock(); return; }

        $('#stockBody').html(res.data.length
            ? res.data.map(stockRow).join('')
            : '<tr><td colspan="4" class="text-center text-muted py-4">No stock yet. Confirm an incoming allocation to see items here.</td></tr>');

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 products');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#stockBody').css('opacity', 1); });
}

Auth.guard('store', function () {
    loadStock();

    $('#search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { state.page = 1; loadStock(); }, 300);
    });
    $('#filterLevel').on('change', function () { state.page = 1; loadStock(); });
    $('#clearBtn').on('click', function () {
        $('#search').val('');
        $('#filterLevel').val('');
        state.page = 1;
        loadStock();
    });
    $('#prevBtn').on('click', function () { state.page--; loadStock(); });
    $('#nextBtn').on('click', function () { state.page++; loadStock(); });
});
</script>
@endpush