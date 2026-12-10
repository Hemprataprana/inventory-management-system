@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'User Approvals')
@section('heading', 'Store User Approvals')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <label for="statusFilter" class="fw-semibold mb-0">Status</label>
            <select id="statusFilter" class="form-select form-select-sm w-auto">
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
                <option value="blocked">Blocked</option>
                <option value="">All</option>
            </select>
        </div>
        <span id="totalInfo" class="text-muted small"></span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Name</th><th>Email</th><th>Phone</th><th>Store</th>
                    <th>Status</th><th>Registered</th><th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="usersBody"></tbody>
        </table>
    </div>

    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
        <button id="prevBtn" class="btn btn-outline-secondary btn-sm">Previous</button>
        <span id="pageInfo" class="small text-muted"></span>
        <button id="nextBtn" class="btn btn-outline-secondary btn-sm">Next</button>
    </div>
</div>

<!-- Approve modal -->
<div class="modal fade" id="approveModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Approve user</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="mb-2">Approving: <strong id="approveName"></strong></p>
                <label class="form-label">Assign to store</label>
                <select id="approveStore" class="form-select"></select>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button id="approveConfirm" class="btn btn-success">Approve</button>
            </div>
        </div>
    </div>
</div>

<!-- Reject modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Reject user</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="mb-2">Rejecting: <strong id="rejectName"></strong></p>
                <label class="form-label">Reason</label>
                <textarea id="rejectReason" class="form-control" rows="3" maxlength="255"></textarea>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button id="rejectConfirm" class="btn btn-danger">Reject</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let page = 1;
let selectedId = null;
const approveModal = new bootstrap.Modal(document.getElementById('approveModal'));
const rejectModal  = new bootstrap.Modal(document.getElementById('rejectModal'));
let usersById = {};

function actionButtons(u) {
    const id = u.id;
    const approve = '<button class="btn btn-success btn-sm btn-approve" data-id="' + id + '">Approve</button>';
    if (u.status === 'pending') {
        return approve + ' <button class="btn btn-outline-danger btn-sm btn-reject" data-id="' + id + '">Reject</button>';
    }
    if (u.status === 'approved') {
        return '<button class="btn btn-outline-warning btn-sm btn-block" data-id="' + id + '">Block</button>';
    }
    if (u.status === 'blocked') {
        return '<button class="btn btn-outline-success btn-sm btn-unblock" data-id="' + id + '">Unblock</button>';
    }
    return approve;   // rejected users can be approved later
}

function loadUsers() {
    $('#usersBody').html('<tr><td colspan="7" class="text-center py-4">Loading...</td></tr>');

    api('GET', '/admin/users', { status: $('#statusFilter').val(), page: page })
        .done(function (res) {
            usersById = {};
            if (!res.data.length) {
                $('#usersBody').html('<tr><td colspan="7" class="text-center text-muted py-4">No users found.</td></tr>');
            } else {
                const rows = res.data.map(function (u) {
                    usersById[u.id] = u;
                    return '<tr>' +
                        '<td>' + esc(u.name) + '</td>' +
                        '<td>' + esc(u.email) + '</td>' +
                        '<td>' + esc(u.phone || '-') + '</td>' +
                        '<td>' + esc(u.store ? u.store.name : '-') + '</td>' +
                        '<td>' + statusBadge(u.status) + '</td>' +
                        '<td>' + new Date(u.created_at).toLocaleDateString() + '</td>' +
                        '<td class="text-end">' + actionButtons(u) + '</td>' +
                    '</tr>';
                });
                $('#usersBody').html(rows.join(''));
            }
            $('#totalInfo').text(res.total + ' user(s)');
            $('#pageInfo').text('Page ' + res.current_page + ' of ' + Math.max(res.last_page, 1));
            $('#prevBtn').prop('disabled', res.current_page <= 1);
            $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
        })
        .fail(showError);
}

function loadStoresForApprove() {
    api('GET', '/admin/stores', { active: 1 }).done(function (res) {
        if (!res.data.length) {
            $('#approveStore').html('<option value="">No active stores. Create one first.</option>');
            return;
        }
        $('#approveStore').html(res.data.map(function (s) {
            return '<option value="' + s.id + '">' + esc(s.name) + ' (' + esc(s.code) + ')</option>';
        }).join(''));
    }).fail(showError);
}

function userAction(id, action, message) {
    api('POST', '/admin/users/' + id + '/' + action)
        .done(function (res) { toast(res.message); loadUsers(); })
        .fail(showError);
}

Auth.guard('admin', function () {
    const q = new URLSearchParams(window.location.search).get('status');
    if (['pending', 'approved', 'rejected', 'blocked', ''].includes(q)) {
        $('#statusFilter').val(q);
    }

    loadUsers();
    loadStoresForApprove();

    $('#statusFilter').on('change', function () { page = 1; loadUsers(); });
    $('#prevBtn').on('click', function () { page--; loadUsers(); });
    $('#nextBtn').on('click', function () { page++; loadUsers(); });

    $('#usersBody').on('click', '.btn-approve', function () {
        selectedId = $(this).data('id');
        $('#approveName').text(usersById[selectedId].name);
        approveModal.show();
    });

    $('#usersBody').on('click', '.btn-reject', function () {
        selectedId = $(this).data('id');
        $('#rejectName').text(usersById[selectedId].name);
        $('#rejectReason').val('');
        rejectModal.show();
    });

    $('#usersBody').on('click', '.btn-block', function () {
        const id = $(this).data('id');
        if (confirm('Block ' + usersById[id].name + '? They will be logged out immediately.')) {
            userAction(id, 'block');
        }
    });

    $('#usersBody').on('click', '.btn-unblock', function () {
        userAction($(this).data('id'), 'unblock');
    });

    $('#approveConfirm').on('click', function () {
        const storeId = $('#approveStore').val();
        if (!storeId) { toast('Please select a store.', 'warning'); return; }

        api('POST', '/admin/users/' + selectedId + '/approve', { store_id: parseInt(storeId, 10) })
            .done(function (res) { approveModal.hide(); toast(res.message); loadUsers(); })
            .fail(showError);
    });

    $('#rejectConfirm').on('click', function () {
        const reason = $('#rejectReason').val().trim();
        if (!reason) { toast('Please enter a reason.', 'warning'); return; }

        api('POST', '/admin/users/' + selectedId + '/reject', { reason: reason })
            .done(function (res) { rejectModal.hide(); toast(res.message); loadUsers(); })
            .fail(showError);
    });
});
</script>
@endpush