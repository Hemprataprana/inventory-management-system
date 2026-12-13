@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Audit Log')
@section('heading', 'Audit Log')
@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white">
        <div class="row g-2 align-items-center">
            <div class="col-md-3">
                <input id="search" type="search" class="form-control form-control-sm" placeholder="Search description or user...">
            </div>
            <div class="col-6 col-md-2">
                <select id="filterArea" class="form-select form-select-sm">
                    <option value="">All areas</option>
                    <option value="auth">Sign-in</option>
                    <option value="user">Users</option>
                    <option value="store">Stores</option>
                    <option value="category">Categories</option>
                    <option value="product">Products</option>
                    <option value="warehouse">Warehouse</option>
                    <option value="allocation">Allocations</option>
                    <option value="request">Requests</option>
                    <option value="stock">Store stock</option>
                    <option value="profile">Profiles</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select id="filterRole" class="form-select form-select-sm">
                    <option value="">Any role</option>
                    <option value="admin">Admin</option>
                    <option value="store">Store</option>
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
                    <th>When</th><th>User</th><th>Event</th>
                    <th class="d-none d-md-table-cell">IP address</th>
                </tr>
            </thead>
            <tbody id="logBody"></tbody>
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
const areaClass = {
    auth: 'secondary', user: 'primary', store: 'info text-dark', category: 'success', product: 'success',
    warehouse: 'dark', allocation: 'warning text-dark', request: 'primary', stock: 'danger', profile: 'secondary'
};
function filters() {
    return {
        q: $('#search').val().trim(),
        area: $('#filterArea').val(),
        role: $('#filterRole').val(),
        from: $('#fromDate').val(),
        to: $('#toDate').val()
    };
}
function logRow(l) {
    const area = l.action.split('.')[0];
    const failed = /login_(failed|denied)/.test(l.action);
    return '<tr>' +
        '<td class="text-nowrap small">' + new Date(l.created_at).toLocaleString() + '</td>' +
        '<td>' + (l.user_name ? esc(l.user_name) + ' <span class="badge bg-light text-dark border">' + esc(l.user_role || '') + '</span>'
                              : '<span class="text-muted">Not signed in</span>') + '</td>' +
        '<td><span class="badge bg-' + (failed ? 'danger' : (areaClass[area] || 'secondary')) + ' me-2">' + esc(area) + '</span>' +
            esc(l.description) + '</td>' +
        '<td class="d-none d-md-table-cell small text-muted">' + esc(l.ip_address || '-') + '</td>' +
    '</tr>';
}
function loadLogs() {
    const f = filters();
    $('#clearBtn').prop('disabled', !(f.q || f.area || f.role || f.from || f.to));
    if (listRequest) listRequest.abort();
    $('#logBody').css('opacity', 0.5);
    const req = listRequest = api('GET', '/admin/audit-logs', $.extend({}, f, { page: state.page }));
    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadLogs(); return; }
        $('#logBody').html(res.data.length
            ? res.data.map(logRow).join('')
            : '<tr><td colspan="4" class="text-center text-muted py-4">No events found.</td></tr>');
        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 events');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#logBody').css('opacity', 1); });
}
Auth.guard('admin', function () {
    loadLogs();
    $('#search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { state.page = 1; loadLogs(); }, 300);
    });
    $('#filterArea, #filterRole, #fromDate, #toDate').on('change', function () { state.page = 1; loadLogs(); });
    $('#clearBtn').on('click', function () {
        $('#search, #fromDate, #toDate').val('');
        $('#filterArea, #filterRole').val('');
        state.page = 1;
        loadLogs();
    });
    $('#prevBtn').on('click', function () { state.page--; loadLogs(); });
    $('#nextBtn').on('click', function () { state.page++; loadLogs(); });
});
</script>
@endpush