@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Reports')
@section('heading', 'Reports')

@section('content')
<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabStock" type="button">Stock report</button>
    </li>
    <li class="nav-item">
        <button class="nav-link" id="storesTabBtn" data-bs-toggle="tab" data-bs-target="#tabStores" type="button">Store-wise report</button>
    </li>
</ul>

<div class="tab-content">
    <!-- Stock report -->
    <div class="tab-pane fade show active" id="tabStock">
        <div class="card shadow-sm">
            <div class="card-header bg-white">
                <div class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <input id="search" type="search" class="form-control form-control-sm" placeholder="Search name or SKU...">
                    </div>
                    <div class="col-6 col-md-2">
                        <select id="filterCategory" class="form-select form-select-sm">
                            <option value="">All categories</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select id="filterLevel" class="form-select form-select-sm">
                            <option value="">All levels</option>
                            <option value="in">In stock</option>
                            <option value="low">Low stock</option>
                            <option value="out">Out of stock</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-5 text-md-end">
                        <button id="xlsxStock" class="btn btn-outline-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>CSV (Excel)</button>
                        <button id="pdfStock" class="btn btn-outline-danger btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</button>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th class="d-none d-md-table-cell">Category</th>
                            <th class="text-end">Warehouse</th>
                            <th class="text-end">In stores</th>
                            <th class="text-end">Total</th>
                            <th class="text-end d-none d-md-table-cell">Value</th>
                            <th>Status</th>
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
    </div>

    <!-- Store-wise report -->
    <div class="tab-pane fade" id="tabStores">
        <div class="card shadow-sm">
            <div class="card-header bg-white">
                <div class="row g-2 align-items-center">
                    <div class="col-6 col-md-2">
                        <input id="fromDate" type="date" class="form-control form-control-sm" title="Movements from">
                    </div>
                    <div class="col-6 col-md-2">
                        <input id="toDate" type="date" class="form-control form-control-sm" title="Movements to">
                    </div>
                    <div class="col-12 col-md-3">
                        <span class="small text-muted">Dates apply to received, sold and damaged columns.</span>
                    </div>
                    <div class="col-12 col-md-5 text-md-end">
                        <button id="xlsxStores" class="btn btn-outline-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>CSV (Excel)</button>
                        <button id="pdfStores" class="btn btn-outline-danger btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</button>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Store</th>
                            <th class="text-end">Items</th>
                            <th class="text-end">Units</th>
                            <th class="text-end d-none d-md-table-cell">Value</th>
                            <th class="text-end">Low</th>
                            <th class="text-end d-none d-md-table-cell">Sold out</th>
                            <th class="text-end">Received</th>
                            <th class="text-end">Sold or used</th>
                            <th class="text-end">Damaged</th>
                        </tr>
                    </thead>
                    <tbody id="storesBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const state = { page: 1 };
let searchTimer = null, listRequest = null, storesLoaded = false;

function stockFilters() {
    return { q: $('#search').val().trim(), category_id: $('#filterCategory').val(), level: $('#filterLevel').val() };
}

function statusBadge2(status) {
    const cls = status === 'Out of stock' ? 'danger' : (status === 'Low' ? 'warning text-dark' : 'success');
    return '<span class="badge bg-' + cls + '">' + esc(status) + '</span>';
}

function stockRow(p) {
    return '<tr>' +
        '<td><div class="fw-semibold">' + esc(p.name) + '</div><div class="small text-muted"><code>' + esc(p.sku) + '</code></div></td>' +
        '<td class="d-none d-md-table-cell">' + esc(p.category || '-') + '</td>' +
        '<td class="text-end">' + p.warehouse_qty + '</td>' +
        '<td class="text-end">' + p.stores_qty + '</td>' +
        '<td class="text-end fw-semibold">' + p.total_qty + ' ' + esc(p.unit) + '</td>' +
        '<td class="text-end d-none d-md-table-cell">' + formatMoney(p.value) + '</td>' +
        '<td>' + statusBadge2(p.status) + '</td>' +
    '</tr>';
}

function loadStock() {
    if (listRequest) listRequest.abort();
    $('#stockBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/admin/reports/stock', $.extend({}, stockFilters(), { page: state.page }));

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadStock(); return; }

        $('#stockBody').html(res.data.length
            ? res.data.map(stockRow).join('')
            : '<tr><td colspan="7" class="text-center text-muted py-4">No products found.</td></tr>');

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 products');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#stockBody').css('opacity', 1); });
}

function loadStores() {
    api('GET', '/admin/reports/stores', { from: $('#fromDate').val(), to: $('#toDate').val() }).done(function (res) {
        if (!res.data.length) {
            $('#storesBody').html('<tr><td colspan="9" class="text-center text-muted py-4">No stores yet.</td></tr>');
            return;
        }

        const t = { items: 0, units: 0, value: 0, low: 0, sold_out: 0, received: 0, sold: 0, written_off: 0 };

        let html = res.data.map(function (s) {
            $.each(t, function (k) { t[k] += s[k]; });
            return '<tr>' +
                '<td>' + esc(s.name) + ' <code>' + esc(s.code) + '</code>' +
                    (s.is_active ? '' : ' <span class="badge bg-secondary">inactive</span>') + '</td>' +
                '<td class="text-end">' + s.items + '</td>' +
                '<td class="text-end">' + s.units + '</td>' +
                '<td class="text-end d-none d-md-table-cell">' + formatMoney(s.value) + '</td>' +
                '<td class="text-end">' + (s.low ? '<span class="badge bg-warning text-dark">' + s.low + '</span>' : 0) + '</td>' +
                '<td class="text-end d-none d-md-table-cell">' + s.sold_out + '</td>' +
                '<td class="text-end">' + s.received + '</td>' +
                '<td class="text-end">' + s.sold + '</td>' +
                '<td class="text-end">' + s.written_off + '</td>' +
            '</tr>';
        }).join('');

        html += '<tr class="table-light fw-bold"><td>Total</td><td class="text-end">' + t.items + '</td><td class="text-end">' + t.units +
            '</td><td class="text-end d-none d-md-table-cell">' + formatMoney(t.value) + '</td><td class="text-end">' + t.low +
            '</td><td class="text-end d-none d-md-table-cell">' + t.sold_out + '</td><td class="text-end">' + t.received +
            '</td><td class="text-end">' + t.sold + '</td><td class="text-end">' + t.written_off + '</td></tr>';

        $('#storesBody').html(html);
    }).fail(showError);
}

Auth.guard('admin', function () {
    api('GET', '/admin/categories').done(function (res) {
        $('#filterCategory').html('<option value="">All categories</option>' + res.data.map(function (c) {
            return '<option value="' + c.id + '">' + esc(c.name) + '</option>';
        }).join(''));
    }).fail(showError);

    loadStock();

    $('#search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { state.page = 1; loadStock(); }, 300);
    });
    $('#filterCategory, #filterLevel').on('change', function () { state.page = 1; loadStock(); });
    $('#prevBtn').on('click', function () { state.page--; loadStock(); });
    $('#nextBtn').on('click', function () { state.page++; loadStock(); });

    $('#storesTabBtn').on('shown.bs.tab', function () {
        if (!storesLoaded) { storesLoaded = true; loadStores(); }
    });
    $('#fromDate, #toDate').on('change', loadStores);

    $('#xlsxStock, #pdfStock').on('click', function () {
        const format = this.id === 'pdfStock' ? 'pdf' : 'csv';
        exportFile('/admin/reports/export/stock', $.extend({}, stockFilters(), { format: format }), 'stock-report.' + format, $(this));
    });

    $('#xlsxStores, #pdfStores').on('click', function () {
        const format = this.id === 'pdfStores' ? 'pdf' : 'csv';
        exportFile('/admin/reports/export/stores', { from: $('#fromDate').val(), to: $('#toDate').val(), format: format },
            'store-report.' + format, $(this));
    });
});
</script>
@endpush