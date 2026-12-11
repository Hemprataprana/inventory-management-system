@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Allocations')
@section('heading', 'Stock Allocations')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white">
        <div class="row g-2 align-items-center">
            <div class="col-md-3">
                <input id="search" type="search" class="form-control form-control-sm" placeholder="Search reference...">
            </div>
            <div class="col-6 col-md-2">
                <select id="filterStatus" class="form-select form-select-sm">
                    <option value="">All status</option>
                    <option value="pending">Pending</option>
                    <option value="received">Received</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <select id="filterStore" class="form-select form-select-sm">
                    <option value="">All stores</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <button id="clearBtn" class="btn btn-outline-secondary btn-sm w-100" disabled>Clear</button>
            </div>
            <div class="col-6 col-md-2">
                <button id="newBtn" class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg me-1"></i>New allocation</button>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Reference</th><th>Store</th><th>Items</th><th>Status</th>
                    <th class="d-none d-md-table-cell">Created by</th>
                    <th class="d-none d-md-table-cell">Created</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="allocBody"></tbody>
        </table>
    </div>

    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
        <button id="prevBtn" class="btn btn-outline-secondary btn-sm">Previous</button>
        <span id="pageInfo" class="small text-muted"></span>
        <button id="nextBtn" class="btn btn-outline-secondary btn-sm">Next</button>
    </div>
</div>

<!-- New allocation -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New allocation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="allocError" class="alert alert-danger d-none"></div>

                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label">Send to store</label>
                        <select id="allocStore" class="form-select"></select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label">Note (optional)</label>
                        <input id="allocNote" type="text" class="form-control" maxlength="500">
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
                            <tr><th>Product</th><th>Available</th><th style="width:160px">Quantity</th><th style="width:60px"></th></tr>
                        </thead>
                        <tbody id="linesBody"></tbody>
                    </table>
                </div>
                <div class="small text-muted">Stock is deducted from the warehouse immediately and held as <strong>pending</strong> until the store confirms receipt.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="createSubmit" class="btn btn-primary">Create allocation</button>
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
                        <thead class="table-light"><tr><th>Product</th><th>SKU</th><th class="text-end">Quantity</th></tr></thead>
                        <tbody id="viewItems"></tbody>
                    </table>
                </div>
                <div id="cancelSection" class="border-top pt-3 d-none">
                    <label class="form-label">Cancel this allocation (stock returns to the warehouse)</label>
                    <textarea id="cancelReason" class="form-control mb-2" rows="2" maxlength="255" placeholder="Reason for cancelling"></textarea>
                    <button type="button" id="cancelBtn" class="btn btn-outline-danger btn-sm">Cancel allocation</button>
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
let searchTimer = null, productTimer = null, listRequest = null;

const createModal = new bootstrap.Modal(document.getElementById('createModal'));
const viewModal = new bootstrap.Modal(document.getElementById('viewModal'));

const statusInfo = {
    pending:   { label: 'Pending',   cls: 'warning text-dark' },
    received:  { label: 'Received',  cls: 'success' },
    cancelled: { label: 'Cancelled', cls: 'secondary' },
    rejected:  { label: 'Rejected',  cls: 'danger' }
};

function allocBadge(status) {
    const s = statusInfo[status] || { label: status, cls: 'secondary' };
    return '<span class="badge bg-' + s.cls + '">' + esc(s.label) + '</span>';
}

function filters() {
    return { q: $('#search').val().trim(), status: $('#filterStatus').val(), store_id: $('#filterStore').val() };
}

function allocRow(a) {
    return '<tr>' +
        '<td><code>' + esc(a.reference_no) + '</code></td>' +
        '<td>' + esc(a.store ? a.store.name : '-') + '</td>' +
        '<td>' + a.items_count + ' item(s)<div class="small text-muted">' + Number(a.total_quantity || 0) + ' units</div></td>' +
        '<td>' + allocBadge(a.status) + '</td>' +
        '<td class="d-none d-md-table-cell">' + esc(a.allocator ? a.allocator.name : '-') + '</td>' +
        '<td class="d-none d-md-table-cell small">' + new Date(a.created_at).toLocaleString() + '</td>' +
        '<td class="text-end"><button class="btn btn-outline-primary btn-sm btn-view" data-id="' + a.id + '">View</button></td>' +
    '</tr>';
}

function loadAllocations() {
    const f = filters();
    $('#clearBtn').prop('disabled', !(f.q || f.status || f.store_id));

    if (listRequest) listRequest.abort();
    $('#allocBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/admin/allocations', $.extend({}, f, { page: state.page }));

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadAllocations(); return; }

        $('#allocBody').html(res.data.length
            ? res.data.map(allocRow).join('')
            : '<tr><td colspan="7" class="text-center text-muted py-4">No allocations found.</td></tr>');

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 allocations');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#allocBody').css('opacity', 1); });
}

function loadStores() {
    api('GET', '/admin/stores').done(function (res) {
        const all = res.data.map(function (s) {
            return '<option value="' + s.id + '">' + esc(s.name) + '</option>';
        }).join('');
        const active = res.data.filter(function (s) { return s.is_active; }).map(function (s) {
            return '<option value="' + s.id + '">' + esc(s.name) + ' (' + esc(s.code) + ')</option>';
        }).join('');

        $('#filterStore').html('<option value="">All stores</option>' + all);
        $('#allocStore').html(active || '<option value="">No active stores</option>');
    }).fail(showError);
}

/* ---------- New allocation: product lines ---------- */
function renderLines() {
    if (!lines.length) {
        $('#linesBody').html('<tr><td colspan="4" class="text-center text-muted py-3">Search above and click a product to add it.</td></tr>');
        return;
    }
    $('#linesBody').html(lines.map(function (l, i) {
        return '<tr>' +
            '<td>' + esc(l.name) + '<div class="small text-muted"><code>' + esc(l.sku) + '</code></div></td>' +
            '<td>' + l.available + ' ' + esc(l.unit) + '</td>' +
            '<td><input type="number" class="form-control form-control-sm line-qty" data-index="' + i + '" min="1" max="' + l.available + '" value="' + esc(l.quantity) + '">' +
                '<div class="invalid-feedback">Only ' + l.available + ' available.</div></td>' +
            '<td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm line-remove" data-index="' + i + '"><i class="bi bi-trash"></i></button></td>' +
        '</tr>';
    }).join(''));
}

function searchProducts() {
    api('GET', '/admin/allocation-products', { q: $('#productSearch').val().trim() }).done(function (res) {
        if (!res.data.length) {
            $('#productResults').html('<div class="list-group-item text-muted">No products with available stock.</div>').removeClass('d-none');
            return;
        }
        $('#productResults').html(res.data.map(function (p) {
            const qty = p.warehouse_stock ? p.warehouse_stock.quantity : 0;
            return '<button type="button" class="list-group-item list-group-item-action result-item" ' +
                'data-id="' + p.id + '" data-name="' + esc(p.name) + '" data-sku="' + esc(p.sku) + '" ' +
                'data-unit="' + esc(p.unit) + '" data-available="' + qty + '">' +
                '<span class="fw-semibold">' + esc(p.name) + '</span> <code>' + esc(p.sku) + '</code>' +
                '<span class="float-end badge bg-success">' + qty + ' ' + esc(p.unit) + '</span></button>';
        }).join('')).removeClass('d-none');
    }).fail(showError);
}

function openCreate() {
    lines = [];
    $('#allocError').addClass('d-none');
    $('#allocNote').val('');
    $('#productSearch').val('');
    $('#productResults').addClass('d-none');
    renderLines();
    createModal.show();
}

function submitCreate() {
    $('#allocError').addClass('d-none');

    if (!lines.length) { $('#allocError').removeClass('d-none').text('Add at least one product.'); return; }

    const payload = {
        store_id: parseInt($('#allocStore').val(), 10) || '',
        note: $('#allocNote').val(),
        items: lines.map(function (l) { return { product_id: l.product_id, quantity: parseInt(l.quantity, 10) || 0 }; })
    };

    const $btn = $('#createSubmit').prop('disabled', true);

    api('POST', '/admin/allocations', payload)
        .done(function (res) { createModal.hide(); toast(res.message); loadAllocations(); })
        .fail(function (xhr) {
            if (xhr.status === 401) { showError(xhr); return; }
            $('#allocError').removeClass('d-none').text(errorMessage(xhr));
        })
        .always(function () { $btn.prop('disabled', false); });
}

/* ---------- Details ---------- */
function openDetails(id) {
    api('GET', '/admin/allocations/' + id).done(function (res) {
        const a = res.data;
        viewing = a;

        $('#viewTitle').text(a.reference_no);
        $('#viewStatus').html(allocBadge(a.status));

        let meta = '<dt class="col-sm-3">Store</dt><dd class="col-sm-9">' + esc(a.store ? a.store.name : '-') + '</dd>' +
            '<dt class="col-sm-3">Created by</dt><dd class="col-sm-9">' + esc(a.allocator ? a.allocator.name : '-') +
            ' on ' + new Date(a.created_at).toLocaleString() + '</dd>';
        if (a.note) meta += '<dt class="col-sm-3">Note</dt><dd class="col-sm-9">' + esc(a.note) + '</dd>';
        if (a.closed_at) {
            meta += '<dt class="col-sm-3">Closed</dt><dd class="col-sm-9">' + esc(a.closer ? a.closer.name : '-') +
                ' on ' + new Date(a.closed_at).toLocaleString() + '</dd>';
        }
        if (a.status_note) meta += '<dt class="col-sm-3">Reason</dt><dd class="col-sm-9">' + esc(a.status_note) + '</dd>';
        $('#viewMeta').html(meta);

        $('#viewItems').html(a.items.map(function (i) {
            return '<tr><td>' + esc(i.product ? i.product.name : '-') + '</td>' +
                '<td><code>' + esc(i.product ? i.product.sku : '') + '</code></td>' +
                '<td class="text-end">' + i.quantity + ' ' + esc(i.product ? i.product.unit : '') + '</td></tr>';
        }).join(''));

        $('#cancelReason').val('');
        $('#cancelSection').toggleClass('d-none', a.status !== 'pending');
        viewModal.show();
    }).fail(showError);
}

Auth.guard('admin', function () {
    loadStores();
    loadAllocations();

    $('#search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { state.page = 1; loadAllocations(); }, 300);
    });
    $('#filterStatus, #filterStore').on('change', function () { state.page = 1; loadAllocations(); });
    $('#clearBtn').on('click', function () {
        $('#search').val('');
        $('#filterStatus, #filterStore').val('');
        state.page = 1;
        loadAllocations();
    });
    $('#prevBtn').on('click', function () { state.page--; loadAllocations(); });
    $('#nextBtn').on('click', function () { state.page++; loadAllocations(); });

    $('#newBtn').on('click', openCreate);
    $('#createSubmit').on('click', submitCreate);

    /* product picker */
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
                unit: $b.attr('data-unit'), available: parseInt($b.attr('data-available'), 10), quantity: 1
            });
            renderLines();
        }
        $('#productSearch').val('');
        $('#productResults').addClass('d-none');
    });

    $('#linesBody').on('input', '.line-qty', function () {
        const i = $(this).data('index'), v = parseInt(this.value, 10);
        lines[i].quantity = isNaN(v) ? '' : v;
        $(this).toggleClass('is-invalid', !isNaN(v) && v > lines[i].available);
    });
    $('#linesBody').on('click', '.line-remove', function () {
        lines.splice($(this).data('index'), 1);
        renderLines();
    });

    /* details and cancel */
    $('#allocBody').on('click', '.btn-view', function () { openDetails($(this).data('id')); });

    $('#cancelBtn').on('click', function () {
        const reason = $('#cancelReason').val().trim();
        if (!reason) { toast('Please enter a reason for cancelling.', 'warning'); return; }
        if (!confirm('Cancel this allocation? The stock will go back to the warehouse.')) return;

        api('POST', '/admin/allocations/' + viewing.id + '/cancel', { reason: reason })
            .done(function (res) { viewModal.hide(); toast(res.message); loadAllocations(); })
            .fail(showError);
    });
});
</script>
@endpush