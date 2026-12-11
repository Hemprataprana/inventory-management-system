@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Damage Reports')
@section('heading', 'Damage and Expiry Reports')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white">
        <div class="row g-2 align-items-center">
            <div class="col-md-3">
                <input id="search" type="search" class="form-control form-control-sm" placeholder="Search product or SKU...">
            </div>
            <div class="col-6 col-md-2">
                <select id="filterStore" class="form-select form-select-sm">
                    <option value="">All stores</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select id="filterType" class="form-select form-select-sm">
                    <option value="">Damaged and expired</option>
                    <option value="damaged">Damaged</option>
                    <option value="expired">Expired</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <input id="fromDate" type="date" class="form-control form-control-sm" title="From date">
            </div>
            <div class="col-6 col-md-2">
                <input id="toDate" type="date" class="form-control form-control-sm" title="To date">
            </div>
            <div class="col-12 col-md-1">
                <button id="clearBtn" class="btn btn-outline-secondary btn-sm w-100" title="Clear filters" disabled>
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>When</th><th>Store</th><th>Product</th><th>Type</th>
                    <th class="text-end">Quantity</th>
                    <th class="d-none d-md-table-cell">Reported by</th>
                    <th class="d-none d-md-table-cell">Note</th>
                </tr>
            </thead>
            <tbody id="reportBody"></tbody>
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
    return {
        q: $('#search').val().trim(),
        store_id: $('#filterStore').val(),
        type: $('#filterType').val(),
        from: $('#fromDate').val(),
        to: $('#toDate').val()
    };
}

function reportRow(r) {
    const badge = r.type === 'expired'
        ? '<span class="badge bg-warning text-dark">Expired</span>'
        : '<span class="badge bg-danger">Damaged</span>';

    return '<tr>' +
        '<td class="text-nowrap small">' + new Date(r.created_at).toLocaleString() + '</td>' +
        '<td>' + esc(r.store ? r.store.name : '-') + '</td>' +
        '<td>' + esc(r.product ? r.product.name : '-') + '<div class="small text-muted"><code>' + esc(r.product ? r.product.sku : '') + '</code></div></td>' +
        '<td>' + badge + '</td>' +
        '<td class="text-end fw-semibold">' + r.quantity + ' ' + esc(r.product ? r.product.unit : '') + '</td>' +
        '<td class="d-none d-md-table-cell">' + esc(r.reporter ? r.reporter.name : '-') + '</td>' +
        '<td class="d-none d-md-table-cell small">' + (r.note ? esc(r.note) : '<span class="text-muted">-</span>') + '</td>' +
    '</tr>';
}

function loadReports() {
    const f = filters();
    $('#clearBtn').prop('disabled', !(f.q || f.store_id || f.type || f.from || f.to));

    if (listRequest) listRequest.abort();
    $('#reportBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/admin/damage-reports', $.extend({}, f, { page: state.page }));

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadReports(); return; }

        $('#reportBody').html(res.data.length
            ? res.data.map(reportRow).join('')
            : '<tr><td colspan="7" class="text-center text-muted py-4">No reports found.</td></tr>');

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 reports');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#reportBody').css('opacity', 1); });
}

Auth.guard('admin', function () {
    api('GET', '/admin/stores').done(function (res) {
        $('#filterStore').html('<option value="">All stores</option>' + res.data.map(function (s) {
            return '<option value="' + s.id + '">' + esc(s.name) + '</option>';
        }).join(''));
    }).fail(showError);

    loadReports();

    $('#search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { state.page = 1; loadReports(); }, 300);
    });
    $('#filterStore, #filterType, #fromDate, #toDate').on('change', function () { state.page = 1; loadReports(); });
    $('#clearBtn').on('click', function () {
        $('#search, #fromDate, #toDate').val('');
        $('#filterStore, #filterType').val('');
        state.page = 1;
        loadReports();
    });
    $('#prevBtn').on('click', function () { state.page--; loadReports(); });
    $('#nextBtn').on('click', function () { state.page++; loadReports(); });
});
</script>
@endpush