@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Stock Requests')
@section('heading', 'Stock Requests')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white">
        <div class="row g-2 align-items-center">
            <div class="col-md-3">
                <input id="search" type="search" class="form-control form-control-sm" placeholder="Search reference...">
            </div>
            <div class="col-6 col-md-2">
                <select id="filterStatus" class="form-select form-select-sm">
                    <option value="pending">Pending</option>
                    <option value="">All status</option>
                    <option value="approved">Approved</option>
                    <option value="partially_approved">Partially approved</option>
                    <option value="fulfilled">Fulfilled</option>
                    <option value="rejected">Rejected</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <select id="filterStore" class="form-select form-select-sm">
                    <option value="">All stores</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select id="filterUrgency" class="form-select form-select-sm">
                    <option value="">Any urgency</option>
                    <option value="high">High</option>
                    <option value="normal">Normal</option>
                    <option value="low">Low</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <button id="clearBtn" class="btn btn-outline-secondary btn-sm w-100">Reset</button>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Reference</th><th>Store</th><th>Urgency</th><th>Items</th><th>Status</th>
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

<div class="modal fade" id="reviewModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><span id="reviewTitle"></span> <span id="reviewStatus" class="ms-2"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-3" id="reviewMeta"></dl>

                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead class="table-light" id="reviewHead"></thead>
                        <tbody id="reviewItems"></tbody>
                    </table>
                </div>
                <div id="approveSummary" class="small mb-3"></div>

                <div id="actionSection" class="border-top pt-3 d-none">
                    <label class="form-label">Note for the store <span class="text-muted">(required only when rejecting)</span></label>
                    <textarea id="adminNote" class="form-control mb-3" rows="2" maxlength="255"></textarea>
                    <button type="button" id="approveBtn" class="btn btn-success">Approve and allocate</button>
                    <button type="button" id="rejectBtn" class="btn btn-outline-danger">Reject request</button>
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
let reviewing = null;
let searchTimer = null, listRequest = null;

const reviewModal = new bootstrap.Modal(document.getElementById('reviewModal'));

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

function filters() {
    return {
        q: $('#search').val().trim(),
        status: $('#filterStatus').val(),
        store_id: $('#filterStore').val(),
        urgency: $('#filterUrgency').val()
    };
}

function reqRow(r) {
    return '<tr>' +
        '<td><code>' + esc(r.reference_no) + '</code></td>' +
        '<td>' + esc(r.store ? r.store.name : '-') + '</td>' +
        '<td>' + badge(urgencyInfo, r.urgency) + '</td>' +
        '<td>' + r.items_count + ' item(s)<div class="small text-muted">' + Number(r.total_quantity || 0) + ' units</div></td>' +
        '<td>' + badge(statusInfo, r.status) + '</td>' +
        '<td class="d-none d-md-table-cell small">' + esc(r.requester ? r.requester.name : '-') + '<br>' + new Date(r.created_at).toLocaleString() + '</td>' +
        '<td class="text-end"><button class="btn btn-' + (r.status === 'pending' ? 'success' : 'outline-primary') +
            ' btn-sm btn-review" data-id="' + r.id + '">' + (r.status === 'pending' ? 'Review' : 'View') + '</button></td>' +
    '</tr>';
}

function loadRequests() {
    const f = filters();

    if (listRequest) listRequest.abort();
    $('#reqBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/admin/stock-requests', $.extend({}, f, { page: state.page }));

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadRequests(); return; }

        $('#reqBody').html(res.data.length
            ? res.data.map(reqRow).join('')
            : '<tr><td colspan="7" class="text-center text-muted py-4">No requests found.</td></tr>');

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 requests');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#reqBody').css('opacity', 1); });
}

/* "Approving N of M units" */
function updateSummary() {
    let approved = 0, requested = 0, over = false;

    $('.approve-qty').each(function () {
        const v = parseInt(this.value, 10) || 0;
        const max = parseInt($(this).attr('max'), 10);
        const avail = parseInt($(this).data('available'), 10);
        approved += v;
        requested += max;
        $(this).toggleClass('is-invalid', v > avail || v > max);
        if (v > avail) over = true;
    });

    let text = 'Approving <strong>' + approved + '</strong> of ' + requested + ' requested units. ';
    text += approved === requested ? 'This is a full approval.' : (approved === 0 ? 'Nothing selected yet.' : 'This is a partial approval.');
    if (over) text += ' <span class="text-danger">Some quantities are higher than the warehouse stock, so the approval will fail.</span>';

    $('#approveSummary').html(text);
}

function openReview(id) {
    api('GET', '/admin/stock-requests/' + id).done(function (res) {
        const r = res.data;
        reviewing = r;
        const pending = r.status === 'pending';

        $('#reviewTitle').text(r.reference_no);
        $('#reviewStatus').html(badge(statusInfo, r.status) + ' ' + badge(urgencyInfo, r.urgency));

        let meta = '<dt class="col-sm-3">Store</dt><dd class="col-sm-9">' + esc(r.store ? r.store.name : '-') + '</dd>' +
            '<dt class="col-sm-3">Requested by</dt><dd class="col-sm-9">' + esc(r.requester ? r.requester.name : '-') +
            ' on ' + new Date(r.created_at).toLocaleString() + '</dd>';
        if (r.note) meta += '<dt class="col-sm-3">Store note</dt><dd class="col-sm-9">' + esc(r.note) + '</dd>';
        if (r.reviewed_at) {
            meta += '<dt class="col-sm-3">Reviewed</dt><dd class="col-sm-9">' + esc(r.reviewer ? r.reviewer.name : '-') +
                ' on ' + new Date(r.reviewed_at).toLocaleString() + '</dd>';
        }
        if (r.admin_note) meta += '<dt class="col-sm-3">Admin note</dt><dd class="col-sm-9">' + esc(r.admin_note) + '</dd>';
        if (r.allocation) {
            meta += '<dt class="col-sm-3">Allocation</dt><dd class="col-sm-9"><a href="/admin/allocations"><code>' +
                esc(r.allocation.reference_no) + '</code></a> (' + esc(r.allocation.status) + ')</dd>';
        }
        $('#reviewMeta').html(meta);

        if (pending) {
            $('#reviewHead').html('<tr><th>Product</th><th class="text-end">Requested</th><th class="text-end">In store now</th>' +
                '<th class="text-end">In warehouse</th><th style="width:150px">Approve</th></tr>');

            $('#reviewItems').html(r.items.map(function (i) {
                const p = i.product || {};
                const avail = p.warehouse_stock ? Number(p.warehouse_stock.quantity) : 0;
                const suggest = Math.min(i.quantity, avail);
                return '<tr>' +
                    '<td>' + esc(p.name) + '<div class="small text-muted"><code>' + esc(p.sku) + '</code></div></td>' +
                    '<td class="text-end">' + i.quantity + ' ' + esc(p.unit) + '</td>' +
                    '<td class="text-end">' + i.store_quantity + '</td>' +
                    '<td class="text-end ' + (avail < i.quantity ? 'text-danger fw-semibold' : '') + '">' + avail +
                        (avail < i.quantity ? '<div class="small">short</div>' : '') + '</td>' +
                    '<td><input type="number" class="form-control form-control-sm approve-qty" data-product="' + i.product_id +
                        '" data-available="' + avail + '" min="0" max="' + i.quantity + '" value="' + suggest + '"></td>' +
                '</tr>';
            }).join(''));
            updateSummary();
        } else {
            const showApproved = ['approved', 'partially_approved', 'fulfilled'].indexOf(r.status) !== -1;
            $('#reviewHead').html('<tr><th>Product</th><th class="text-end">Requested</th>' +
                (showApproved ? '<th class="text-end">Approved</th>' : '') + '</tr>');
            $('#reviewItems').html(r.items.map(function (i) {
                const p = i.product || {};
                return '<tr><td>' + esc(p.name) + '<div class="small text-muted"><code>' + esc(p.sku) + '</code></div></td>' +
                    '<td class="text-end">' + i.quantity + ' ' + esc(p.unit) + '</td>' +
                    (showApproved ? '<td class="text-end fw-semibold">' + i.approved_quantity + ' ' + esc(p.unit) + '</td>' : '') + '</tr>';
            }).join(''));
            $('#approveSummary').text('');
        }

        $('#adminNote').val('');
        $('#actionSection').toggleClass('d-none', !pending);
        reviewModal.show();
    }).fail(showError);
}

function finish(promise) {
    $('#approveBtn, #rejectBtn').prop('disabled', true);

    promise
        .done(function (res) { reviewModal.hide(); toast(res.message); loadRequests(); })
        .fail(showError)
        .always(function () { $('#approveBtn, #rejectBtn').prop('disabled', false); });
}

Auth.guard('admin', function () {
    api('GET', '/admin/stores').done(function (res) {
        $('#filterStore').html('<option value="">All stores</option>' + res.data.map(function (s) {
            return '<option value="' + s.id + '">' + esc(s.name) + '</option>';
        }).join(''));
    }).fail(showError);

    loadRequests();

    $('#search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { state.page = 1; loadRequests(); }, 300);
    });
    $('#filterStatus, #filterStore, #filterUrgency').on('change', function () { state.page = 1; loadRequests(); });
    $('#clearBtn').on('click', function () {
        $('#search').val('');
        $('#filterStatus').val('pending');
        $('#filterStore, #filterUrgency').val('');
        state.page = 1;
        loadRequests();
    });
    $('#prevBtn').on('click', function () { state.page--; loadRequests(); });
    $('#nextBtn').on('click', function () { state.page++; loadRequests(); });

    $('#reqBody').on('click', '.btn-review', function () { openReview($(this).data('id')); });
    $('#reviewItems').on('input', '.approve-qty', updateSummary);

    $('#approveBtn').on('click', function () {
        const items = [];
        $('.approve-qty').each(function () {
            items.push({ product_id: parseInt($(this).data('product'), 10), approved_quantity: parseInt(this.value, 10) || 0 });
        });

        if (!confirm('Approve and create the allocation? Stock leaves the warehouse now.')) return;

        finish(api('POST', '/admin/stock-requests/' + reviewing.id + '/approve', {
            items: items,
            admin_note: $('#adminNote').val()
        }));
    });

    $('#rejectBtn').on('click', function () {
        const reason = $('#adminNote').val().trim();
        if (!reason) { toast('Please write the reason for rejecting in the note box.', 'warning'); return; }
        if (!confirm('Reject this request?')) return;

        finish(api('POST', '/admin/stock-requests/' + reviewing.id + '/reject', { reason: reason }));
    });
});
</script>
@endpush