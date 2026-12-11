@extends('layouts.panel', ['role' => 'store'])
@section('title', 'Restock Requests')
@section('heading', 'Restock Requests')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <label for="filterStatus" class="fw-semibold mb-0">Status</label>
            <select id="filterStatus" class="form-select form-select-sm w-auto">
                <option value="">All</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="partially_approved">Partially approved</option>
                <option value="fulfilled">Fulfilled</option>
                <option value="rejected">Rejected</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>
        <button id="newBtn" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New request</button>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Reference</th><th>Items</th><th>Urgency</th><th>Status</th>
                    <th class="d-none d-md-table-cell">Requested</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="reqBody"></tbody>
        </table>
    </div>

    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
        <button id="prevBtn" class="btn btn-outline-secondary btn-sm">Previous</button>
        <span id="pageInfo" class="small text-muted"></span>
        <button id="nextBtn" class="btn btn-outline-secondary btn-sm">Next</button>
    </div>
</div>

<!-- New request -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New restock request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="reqError" class="alert alert-danger d-none"></div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Urgency</label>
                        <select id="reqUrgency" class="form-select">
                            <option value="low">Low</option>
                            <option value="normal" selected>Normal</option>
                            <option value="high">High</option>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Note (optional)</label>
                        <input id="reqNote" type="text" class="form-control" maxlength="500" placeholder="e.g. Festival week, expecting more customers">
                    </div>
                </div>

                <label class="form-label">Add products</label>
                <div class="position-relative mb-3" id="productSearchWrap">
                    <input id="productSearch" type="search" class="form-control" placeholder="Search product name or SKU, then click to add..." autocomplete="off">
                    <div id="productResults" class="list-group position-absolute w-100 shadow result-list d-none"></div>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead class="table-light">
                            <tr><th>Product</th><th>In my store now</th><th style="width:160px">Quantity needed</th><th style="width:60px"></th></tr>
                        </thead>
                        <tbody id="linesBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="createSubmit" class="btn btn-primary">Send request</button>
            </div>
        </div>
    </div>
</div>

<!-- Details -->
<div class="modal fade" id="viewModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><span id="viewTitle"></span> <span id="viewStatus" class="ms-2"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-3" id="viewMeta"></dl>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead class="table-light" id="viewHead"></thead>
                        <tbody id="viewItems"></tbody>
                    </table>
                </div>
                <div id="cancelSection" class="border-top pt-3 d-none">
                    <button type="button" id="cancelBtn" class="btn btn-outline-danger btn-sm">Cancel this request</button>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const state = { page: 1 };
let lines = [];
let viewing = null;
let productTimer = null, listRequest = null;

const createModal = new bootstrap.Modal(document.getElementById('createModal'));
const viewModal = new bootstrap.Modal(document.getElementById('viewModal'));

const statusInfo = {
    pending:            { label: 'Pending',            cls: 'warning text-dark' },
    approved:           { label: 'Approved',           cls: 'success' },
    partially_approved: { label: 'Partially approved', cls: 'info text-dark' },
    fulfilled:          { label: 'Fulfilled',          cls: 'primary' },
    rejected:           { label: 'Rejected',           cls: 'danger' },
    cancelled:          { label: 'Cancelled',          cls: 'secondary' }
};
const urgencyInfo = {
    low:    { label: 'Low',    cls: 'secondary' },
    normal: { label: 'Normal', cls: 'info text-dark' },
    high:   { label: 'High',   cls: 'danger' }
};

function badge(map, key) {
    const s = map[key] || { label: key, cls: 'secondary' };
    return '<span class="badge bg-' + s.cls + '">' + esc(s.label) + '</span>';
}

function reqRow(r) {
    return '<tr>' +
        '<td><code>' + esc(r.reference_no) + '</code></td>' +
        '<td>' + r.items_count + ' item(s)<div class="small text-muted">' + Number(r.total_quantity || 0) + ' units</div></td>' +
        '<td>' + badge(urgencyInfo, r.urgency) + '</td>' +
        '<td>' + badge(statusInfo, r.status) + '</td>' +
        '<td class="d-none d-md-table-cell small">' + new Date(r.created_at).toLocaleString() + '</td>' +
        '<td class="text-end"><button class="btn btn-outline-primary btn-sm btn-view" data-id="' + r.id + '">View</button></td>' +
    '</tr>';
}

function loadRequests() {
    if (listRequest) listRequest.abort();
    $('#reqBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/store/stock-requests', { status: $('#filterStatus').val(), page: state.page });

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadRequests(); return; }

        $('#reqBody').html(res.data.length
            ? res.data.map(reqRow).join('')
            : '<tr><td colspan="6" class="text-center text-muted py-4">No requests yet. Click "New request" when stock runs low.</td></tr>');

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 requests');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#reqBody').css('opacity', 1); });
}

/* ---------- New request ---------- */
function renderLines() {
    if (!lines.length) {
        $('#linesBody').html('<tr><td colspan="4" class="text-center text-muted py-3">Search above and click a product to add it.</td></tr>');
        return;
    }
    $('#linesBody').html(lines.map(function (l, i) {
        return '<tr>' +
            '<td>' + esc(l.name) + '<div class="small text-muted"><code>' + esc(l.sku) + '</code></div></td>' +
            '<td>' + l.in_store + ' ' + esc(l.unit) + '</td>' +
            '<td><input type="number" class="form-control form-control-sm line-qty" data-index="' + i + '" min="1" value="' + esc(l.quantity) + '"></td>' +
            '<td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm line-remove" data-index="' + i + '"><i class="bi bi-trash"></i></button></td>' +
        '</tr>';
    }).join(''));
}

function searchProducts() {
    api('GET', '/store/request-products', { q: $('#productSearch').val().trim() }).done(function (res) {
        if (!res.data.length) {
            $('#productResults').html('<div class="list-group-item text-muted">No products found.</div>').removeClass('d-none');
            return;
        }
        $('#productResults').html(res.data.map(function (p) {
            return '<button type="button" class="list-group-item list-group-item-action result-item" ' +
                'data-id="' + p.id + '" data-name="' + esc(p.name) + '" data-sku="' + esc(p.sku) + '" ' +
                'data-unit="' + esc(p.unit) + '" data-instore="' + p.in_store + '">' +
                '<span class="fw-semibold">' + esc(p.name) + '</span> <code>' + esc(p.sku) + '</code>' +
                '<span class="float-end small text-muted">You have ' + p.in_store + ' ' + esc(p.unit) + '</span></button>';
        }).join('')).removeClass('d-none');
    }).fail(showError);
}

function openCreate() {
    lines = [];
    $('#reqError').addClass('d-none');
    $('#reqUrgency').val('normal');
    $('#reqNote').val('');
    $('#productSearch').val('');
    $('#productResults').addClass('d-none');
    renderLines();
    createModal.show();
}

function submitCreate() {
    $('#reqError').addClass('d-none');
    if (!lines.length) { $('#reqError').removeClass('d-none').text('Add at least one product.'); return; }

    const payload = {
        urgency: $('#reqUrgency').val(),
        note: $('#reqNote').val(),
        items: lines.map(function (l) { return { product_id: l.product_id, quantity: parseInt(l.quantity, 10) || 0 }; })
    };

    const $btn = $('#createSubmit').prop('disabled', true);

    api('POST', '/store/stock-requests', payload)
        .done(function (res) { createModal.hide(); toast(res.message); loadRequests(); })
        .fail(function (xhr) {
            if (xhr.status === 401) { showError(xhr); return; }
            $('#reqError').removeClass('d-none').text(errorMessage(xhr));
        })
        .always(function () { $btn.prop('disabled', false); });
}

/* ---------- Details ---------- */
function openDetails(id) {
    api('GET', '/store/stock-requests/' + id).done(function (res) {
        const r = res.data;
        viewing = r;

        $('#viewTitle').text(r.reference_no);
        $('#viewStatus').html(badge(statusInfo, r.status) + ' ' + badge(urgencyInfo, r.urgency));

        let meta = '<dt class="col-sm-3">Requested</dt><dd class="col-sm-9">' + esc(r.requester ? r.requester.name : '-') +
            ' on ' + new Date(r.created_at).toLocaleString() + '</dd>';
        if (r.note) meta += '<dt class="col-sm-3">Your note</dt><dd class="col-sm-9">' + esc(r.note) + '</dd>';
        if (r.reviewed_at) {
            meta += '<dt class="col-sm-3">Reviewed</dt><dd class="col-sm-9">' + esc(r.reviewer ? r.reviewer.name : '-') +
                ' on ' + new Date(r.reviewed_at).toLocaleString() + '</dd>';
        }
        if (r.admin_note) meta += '<dt class="col-sm-3">Admin note</dt><dd class="col-sm-9">' + esc(r.admin_note) + '</dd>';
        if (r.allocation) {
            meta += '<dt class="col-sm-3">Allocation</dt><dd class="col-sm-9"><code>' + esc(r.allocation.reference_no) + '</code> (' + esc(r.allocation.status) + ')' +
                (r.allocation.status === 'pending' ? ' &mdash; <a href="/store/incoming">confirm it on Incoming Stock</a>' : '') + '</dd>';
        }
        $('#viewMeta').html(meta);

        const showApproved = ['approved', 'partially_approved', 'fulfilled'].indexOf(r.status) !== -1;
        $('#viewHead').html('<tr><th>Product</th><th>SKU</th><th class="text-end">Requested</th>' +
            (showApproved ? '<th class="text-end">Approved</th>' : '') + '</tr>');
        $('#viewItems').html(r.items.map(function (i) {
            const unit = esc(i.product ? i.product.unit : '');
            return '<tr><td>' + esc(i.product ? i.product.name : '-') + '</td>' +
                '<td><code>' + esc(i.product ? i.product.sku : '') + '</code></td>' +
                '<td class="text-end">' + i.quantity + ' ' + unit + '</td>' +
                (showApproved ? '<td class="text-end fw-semibold">' + i.approved_quantity + ' ' + unit + '</td>' : '') + '</tr>';
        }).join(''));

        $('#cancelSection').toggleClass('d-none', r.status !== 'pending');
        viewModal.show();
    }).fail(showError);
}

Auth.guard('store', function () {
    loadRequests();

    $('#filterStatus').on('change', function () { state.page = 1; loadRequests(); });
    $('#prevBtn').on('click', function () { state.page--; loadRequests(); });
    $('#nextBtn').on('click', function () { state.page++; loadRequests(); });

    $('#newBtn').on('click', openCreate);
    $('#createSubmit').on('click', submitCreate);

    $('#productSearch').on('input focus', function () {
        clearTimeout(productTimer);
        productTimer = setTimeout(searchProducts, 250);
    });
    $(document).on('click', function (e) {
        if (!$(e.target).closest('#productSearchWrap').length) $('#productResults').addClass('d-none');
    });
    $('#productResults').on('click', '.result-item', function () {
        const $b = $(this), id = parseInt($b.data('id'), 10);

        if (!lines.some(function (l) { return l.product_id === id; })) {
            lines.push({
                product_id: id, name: $b.attr('data-name'), sku: $b.attr('data-sku'),
                unit: $b.attr('data-unit'), in_store: parseInt($b.attr('data-instore'), 10), quantity: 1
            });
            renderLines();
        }
        $('#productSearch').val('');
        $('#productResults').addClass('d-none');
    });

    $('#linesBody').on('input', '.line-qty', function () {
        const v = parseInt(this.value, 10);
        lines[$(this).data('index')].quantity = isNaN(v) ? '' : v;
    });
    $('#linesBody').on('click', '.line-remove', function () {
        lines.splice($(this).data('index'), 1);
        renderLines();
    });

    $('#reqBody').on('click', '.btn-view', function () { openDetails($(this).data('id')); });

    $('#cancelBtn').on('click', function () {
        if (!confirm('Cancel this request?')) return;

        api('POST', '/store/stock-requests/' + viewing.id + '/cancel')
            .done(function (res) { viewModal.hide(); toast(res.message); loadRequests(); })
            .fail(showError);
    });
});
</script>
@endpush