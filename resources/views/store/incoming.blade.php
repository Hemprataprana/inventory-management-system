@extends('layouts.panel', ['role' => 'store'])
@section('title', 'Incoming Stock')
@section('heading', 'Incoming Stock')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap gap-2 align-items-center">
        <label for="filterStatus" class="fw-semibold mb-0">Show</label>
        <select id="filterStatus" class="form-select form-select-sm w-auto">
            <option value="pending">Waiting for my confirmation</option>
            <option value="">All</option>
            <option value="received">Received</option>
            <option value="cancelled">Cancelled</option>
            <option value="rejected">Rejected</option>
        </select>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Reference</th><th>Items</th><th>Status</th>
                    <th class="d-none d-md-table-cell">Sent by</th>
                    <th class="d-none d-md-table-cell">Sent on</th>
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

                <div id="actionSection" class="border-top pt-3 d-none">
                    <div class="alert alert-info py-2 small">
                        Check the delivery against this list before confirming. Confirming adds <strong>all</strong> items to your stock.
                    </div>
                    <label class="form-label">Reason (only needed if you reject)</label>
                    <textarea id="rejectReason" class="form-control mb-2" rows="2" maxlength="255" placeholder="e.g. Wrong items delivered"></textarea>
                    <button type="button" id="receiveBtn" class="btn btn-success">Confirm receipt</button>
                    <button type="button" id="rejectBtn" class="btn btn-outline-danger">Reject allocation</button>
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
let viewing = null;
let listRequest = null;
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

function allocRow(a) {
    return '<tr>' +
        '<td><code>' + esc(a.reference_no) + '</code></td>' +
        '<td>' + a.items_count + ' item(s)<div class="small text-muted">' + Number(a.total_quantity || 0) + ' units</div></td>' +
        '<td>' + allocBadge(a.status) + '</td>' +
        '<td class="d-none d-md-table-cell">' + esc(a.allocator ? a.allocator.name : '-') + '</td>' +
        '<td class="d-none d-md-table-cell small">' + new Date(a.created_at).toLocaleString() + '</td>' +
        '<td class="text-end"><button class="btn btn-' + (a.status === 'pending' ? 'success' : 'outline-primary') +
            ' btn-sm btn-view" data-id="' + a.id + '">' + (a.status === 'pending' ? 'Review' : 'View') + '</button></td>' +
    '</tr>';
}

function loadAllocations() {
    if (listRequest) listRequest.abort();
    $('#allocBody').css('opacity', 0.5);

    const req = listRequest = api('GET', '/store/allocations', { status: $('#filterStatus').val(), page: state.page });

    req.done(function (res) {
        if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadAllocations(); return; }

        $('#allocBody').html(res.data.length
            ? res.data.map(allocRow).join('')
            : '<tr><td colspan="6" class="text-center text-muted py-4">Nothing here.</td></tr>');

        $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 allocations');
        $('#prevBtn').prop('disabled', res.current_page <= 1);
        $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
    })
    .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
    .always(function () { if (req === listRequest) $('#allocBody').css('opacity', 1); });
}

function openDetails(id) {
    api('GET', '/store/allocations/' + id).done(function (res) {
        const a = res.data;
        viewing = a;

        $('#viewTitle').text(a.reference_no);
        $('#viewStatus').html(allocBadge(a.status));

        let meta = '<dt class="col-sm-3">Sent by</dt><dd class="col-sm-9">' + esc(a.allocator ? a.allocator.name : '-') +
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

        $('#rejectReason').val('');
        $('#actionSection').toggleClass('d-none', a.status !== 'pending');
        viewModal.show();
    }).fail(showError);
}

function closeAction(url, payload) {
    $('#receiveBtn, #rejectBtn').prop('disabled', true);

    api('POST', url, payload)
        .done(function (res) { viewModal.hide(); toast(res.message); loadAllocations(); })
        .fail(showError)
        .always(function () { $('#receiveBtn, #rejectBtn').prop('disabled', false); });
}

Auth.guard('store', function () {
    loadAllocations();

    $('#filterStatus').on('change', function () { state.page = 1; loadAllocations(); });
    $('#prevBtn').on('click', function () { state.page--; loadAllocations(); });
    $('#nextBtn').on('click', function () { state.page++; loadAllocations(); });

    $('#allocBody').on('click', '.btn-view', function () { openDetails($(this).data('id')); });

    $('#receiveBtn').on('click', function () {
        if (!confirm('Confirm that you received all items in this allocation?')) return;
        closeAction('/store/allocations/' + viewing.id + '/receive');
    });

    $('#rejectBtn').on('click', function () {
        const reason = $('#rejectReason').val().trim();
        if (!reason) { toast('Please enter a reason for rejecting.', 'warning'); return; }
        if (!confirm('Reject this allocation? The stock goes back to the warehouse.')) return;
        closeAction('/store/allocations/' + viewing.id + '/reject', { reason: reason });
    });
});
</script>
@endpush