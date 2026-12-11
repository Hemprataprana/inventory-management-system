@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Warehouse Stock')
@section('heading', 'Warehouse Stock')

@section('content')
@php
    $cards = [
        ['key' => 'units', 'label' => 'Units in warehouse', 'icon' => 'boxes'],
        ['key' => 'value', 'label' => 'Stock value',        'icon' => 'currency-rupee'],
        ['key' => 'low',   'label' => 'Low stock products', 'icon' => 'exclamation-triangle'],
        ['key' => 'out',   'label' => 'Out of stock',       'icon' => 'x-octagon'],
    ];
@endphp

<div class="row g-3 mb-4">
    @foreach ($cards as $c)
        <div class="col-6 col-lg-3">
            <div class="card stat-card shadow-sm h-100" id="card-{{ $c['key'] }}">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">{{ $c['label'] }}</div>
                        <div class="stat-number" id="stat-{{ $c['key'] }}">-</div>
                    </div>
                    <i class="bi bi-{{ $c['icon'] }} fs-1 text-primary"></i>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white">
        <div class="row g-2 align-items-center">
            <div class="col-md-4">
                <input id="search" type="search" class="form-control form-control-sm" placeholder="Search name or SKU...">
            </div>
            <div class="col-6 col-md-3">
                <select id="filterCategory" class="form-select form-select-sm">
                    <option value="">All categories</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <select id="filterStock" class="form-select form-select-sm">
                    <option value="">All stock levels</option>
                    <option value="in">In stock</option>
                    <option value="low">Low stock</option>
                    <option value="out">Out of stock</option>
                </select>
            </div>
            <div class="col-12 col-md-2">
                <button id="clearBtn" class="btn btn-outline-secondary btn-sm w-100" disabled>Clear filters</button>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Product</th>
                    <th class="d-none d-md-table-cell">Category</th>
                    <th>In warehouse</th>
                    <th class="d-none d-sm-table-cell">In stores</th>
                    <th class="d-none d-lg-table-cell">Value</th>
                    <th class="text-end">Actions</th>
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

<!-- Receive stock modal -->
<div class="modal fade" id="receiveModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="receiveForm" class="modal-content" novalidate>
            <div class="modal-header">
                <h5 class="modal-title">Receive stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="border rounded p-2 mb-3 bg-light">
                    <div class="fw-semibold" id="receiveProduct"></div>
                    <div class="small text-muted" id="receiveCurrent"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Quantity received</label>
                    <input type="number" name="quantity" class="form-control" min="1" step="1">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Supplier (optional)</label>
                    <input type="text" name="supplier" class="form-control" maxlength="255">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Batch number (optional)</label>
                    <input type="text" name="batch_no" class="form-control" maxlength="50">
                    <div class="invalid-feedback"></div>
                </div>
                <div>
                    <label class="form-label">Note (optional)</label>
                    <textarea name="note" class="form-control" rows="2" maxlength="500"></textarea>
                    <div class="invalid-feedback"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Add stock</button>
            </div>
        </form>
    </div>
</div>

<!-- Adjust stock modal -->
<div class="modal fade" id="adjustModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="adjustForm" class="modal-content" novalidate>
            <div class="modal-header">
                <h5 class="modal-title">Adjust stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="border rounded p-2 mb-3 bg-light">
                    <div class="fw-semibold" id="adjustProduct"></div>
                    <div class="small text-muted" id="adjustCurrent"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Type of adjustment</label>
                    <select name="direction" class="form-select">
                        <option value="in">Increase (add to warehouse)</option>
                        <option value="out">Decrease (remove from warehouse)</option>
                    </select>
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Quantity</label>
                    <input type="number" name="quantity" class="form-control" min="1" step="1">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Reason (required)</label>
                    <textarea name="reason" class="form-control" rows="2" maxlength="500"
                              placeholder="e.g. Stock count correction, damaged in storage"></textarea>
                    <div class="invalid-feedback"></div>
                </div>
                <div id="adjustPreview" class="small"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning">Apply adjustment</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
const state = { page: 1 };
let rowsById = {};
let selected = null;
let searchTimer = null;
let listRequest = null;

const receiveModal = new bootstrap.Modal(document.getElementById('receiveModal'));
const adjustModal  = new bootstrap.Modal(document.getElementById('adjustModal'));

function qtyOf(p) {
    return Number(p.warehouse_stock ? p.warehouse_stock.quantity : 0);
}

function filters() {
    return {
        q: $('#search').val().trim(),
        category_id: $('#filterCategory').val(),
        stock: $('#filterStock').val()
    };
}

function levelBadge(p) {
    const qty = qtyOf(p);
    if (qty === 0) return '<span class="badge bg-danger">Out of stock</span>';
    if (qty <= p.reorder_level) return '<span class="badge bg-warning text-dark">Low</span>';
    return '<span class="badge bg-success">In stock</span>';
}

function stockRow(p) {
    const qty = qtyOf(p);
    const inStores = Number(p.stores_quantity || 0);
    const historyUrl = '/admin/ledger?product_id=' + p.id + '&name=' + encodeURIComponent(p.name);

    return '<tr>' +
        '<td><div class="fw-semibold">' + esc(p.name) + '</div>' +
            '<div class="small text-muted"><code>' + esc(p.sku) + '</code>' +
            (p.is_active ? '' : ' &middot; <span class="text-danger">inactive</span>') + '</div></td>' +
        '<td class="d-none d-md-table-cell">' + esc(p.category ? p.category.name : '-') + '</td>' +
        '<td><span class="fw-bold">' + qty + '</span> ' + esc(p.unit) + '<div>' + levelBadge(p) + '</div>' +
            '<div class="small text-muted">Reorder at ' + p.reorder_level + '</div></td>' +
        '<td class="d-none d-sm-table-cell">' + inStores + ' ' + esc(p.unit) + '</td>' +
        '<td class="d-none d-lg-table-cell">' + formatMoney(qty * Number(p.price)) + '</td>' +
        '<td class="text-end text-nowrap">' +
            '<button class="btn btn-success btn-sm btn-receive" data-id="' + p.id + '">Receive</button> ' +
            '<button class="btn btn-outline-warning btn-sm btn-adjust" data-id="' + p.id + '">Adjust</button> ' +
            '<a class="btn btn-outline-secondary btn-sm" href="' + historyUrl + '">History</a>' +
        '</td>' +
    '</tr>';
}

function loadSummary() {
    api('GET', '/admin/warehouse/summary').done(function (s) {
        $('#stat-units').text(s.units.toLocaleString('en-IN'));
        $('#stat-value').text(formatMoney(s.value));
        $('#stat-low').text(s.low);
        $('#stat-out').text(s.out);
        $('#card-low').toggleClass('stat-warning', s.low > 0);
        $('#card-out').toggleClass('stat-danger', s.out > 0);
    }).fail(showError);
}

function loadStock() {
    const f = filters();
    $('#clearBtn').prop('disabled', !(f.q || f.category_id || f.stock));

    if (listRequest) listRequest.abort();
    $('#stockBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/admin/warehouse/stock', $.extend({}, f, { page: state.page }));

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadStock(); return; }

        rowsById = {};
        if (!res.data.length) {
            $('#stockBody').html('<tr><td colspan="6" class="text-center text-muted py-4">No products found.</td></tr>');
        } else {
            $('#stockBody').html(res.data.map(function (p) {
                rowsById[p.id] = p;
                return stockRow(p);
            }).join(''));
        }

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 products');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#stockBody').css('opacity', 1); });
}

function loadCategories() {
    api('GET', '/admin/categories').done(function (res) {
        $('#filterCategory').html('<option value="">All categories</option>' + res.data.map(function (c) {
            return '<option value="' + c.id + '">' + esc(c.name) + '</option>';
        }).join(''));
    }).fail(showError);
}

function refreshAll() { loadStock(); loadSummary(); }

function updateAdjustPreview() {
    const $f = $('#adjustForm');
    const qty = parseInt($f.find('[name=quantity]').val(), 10);
    const dir = $f.find('[name=direction]').val();
    const $btn = $f.find('button[type=submit]');

    if (!qty || qty < 1) { $('#adjustPreview').text(''); $btn.prop('disabled', false); return; }

    const current = qtyOf(selected);
    const result = dir === 'in' ? current + qty : current - qty;

    if (result < 0) {
        $('#adjustPreview').html('<span class="text-danger">Not enough stock. Only ' + current + ' available.</span>');
        $btn.prop('disabled', true);
    } else {
        $('#adjustPreview').html('New warehouse quantity will be <strong>' + result + '</strong>.');
        $btn.prop('disabled', false);
    }
}

function submitForm($f, url, payload, modal) {
    clearFieldErrors($f);
    const $btn = $f.find('button[type=submit]').prop('disabled', true);

    api('POST', url, payload)
        .done(function (res) { modal.hide(); toast(res.message); refreshAll(); })
        .fail(function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) showFieldErrors($f, xhr.responseJSON.errors);
            else showError(xhr);
        })
        .always(function () { $btn.prop('disabled', false); });
}

Auth.guard('admin', function () {
    loadCategories();
    loadSummary();

    const p = new URLSearchParams(window.location.search);
    if (['in', 'low', 'out'].includes(p.get('stock'))) $('#filterStock').val(p.get('stock'));
    loadStock();

    $('#search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { state.page = 1; loadStock(); }, 300);
    });
    $('#filterCategory, #filterStock').on('change', function () { state.page = 1; loadStock(); });
    $('#clearBtn').on('click', function () {
        $('#search').val('');
        $('#filterCategory, #filterStock').val('');
        state.page = 1;
        loadStock();
    });
    $('#prevBtn').on('click', function () { state.page--; loadStock(); });
    $('#nextBtn').on('click', function () { state.page++; loadStock(); });

    /* receive */
    $('#stockBody').on('click', '.btn-receive', function () {
        selected = rowsById[$(this).data('id')];
        const $f = $('#receiveForm');
        clearFieldErrors($f);
        $f[0].reset();
        $('#receiveProduct').text(selected.name + ' (' + selected.sku + ')');
        $('#receiveCurrent').text('Current warehouse quantity: ' + qtyOf(selected) + ' ' + selected.unit);
        receiveModal.show();
    });

    $('#receiveForm').on('submit', function (e) {
        e.preventDefault();
        const $f = $(this);
        submitForm($f, '/admin/warehouse/receive', {
            product_id: selected.id,
            quantity: parseInt($f.find('[name=quantity]').val(), 10) || '',
            supplier: $f.find('[name=supplier]').val(),
            batch_no: $f.find('[name=batch_no]').val(),
            note: $f.find('[name=note]').val()
        }, receiveModal);
    });

    /* adjust */
    $('#stockBody').on('click', '.btn-adjust', function () {
        selected = rowsById[$(this).data('id')];
        const $f = $('#adjustForm');
        clearFieldErrors($f);
        $f[0].reset();
        $('#adjustProduct').text(selected.name + ' (' + selected.sku + ')');
        $('#adjustCurrent').text('Current warehouse quantity: ' + qtyOf(selected) + ' ' + selected.unit);
        $('#adjustPreview').text('');
        $f.find('button[type=submit]').prop('disabled', false);
        adjustModal.show();
    });

    $('#adjustForm [name=quantity], #adjustForm [name=direction]').on('input change', updateAdjustPreview);

    $('#adjustForm').on('submit', function (e) {
        e.preventDefault();
        const $f = $(this);
        submitForm($f, '/admin/warehouse/adjust', {
            product_id: selected.id,
            direction: $f.find('[name=direction]').val(),
            quantity: parseInt($f.find('[name=quantity]').val(), 10) || '',
            reason: $f.find('[name=reason]').val()
        }, adjustModal);
    });
});
</script>
@endpush