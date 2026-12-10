@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Stores')
@section('heading', 'Stores')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <input id="search" type="search" class="form-control form-control-sm w-auto" placeholder="Search stores...">
        <button id="addBtn" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add store</button>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th><th>Name</th><th>Code</th><th>Address</th><th>Phone</th>
                    <th>Users</th><th>Status</th><th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="storesBody"></tbody>
        </table>
    </div>
</div>

<!-- Create / edit modal -->
<div class="modal fade" id="storeModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="storeForm" class="modal-content" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="storeModalTitle">Add store</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="storeId">

                <div class="mb-3">
                    <label class="form-label">Store name</label>
                    <input type="text" name="name" class="form-control">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Store code</label>
                    <input type="text" name="code" class="form-control" placeholder="e.g. ST-NOI">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <input type="text" name="address" class="form-control">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_active" id="isActive" checked>
                    <label class="form-check-label" for="isActive">Active</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let stores = [];
const storeModal = new bootstrap.Modal(document.getElementById('storeModal'));

function render() {
    const q = $('#search').val().toLowerCase();
    const list = stores.filter(function (s) {
        return (s.name + ' ' + s.code + ' ' + (s.address || '')).toLowerCase().includes(q);
    });

    if (!list.length) {
        $('#storesBody').html('<tr><td colspan="8" class="text-center text-muted py-4">No stores found.</td></tr>');
        return;
    }

    $('#storesBody').html(list.map(function (s, i) {
        return '<tr>' +
            '<td>' + (i + 1) + '</td>' +
            '<td>' + esc(s.name) + '</td>' +
            '<td><code>' + esc(s.code) + '</code></td>' +
            '<td>' + esc(s.address || '-') + '</td>' +
            '<td>' + esc(s.phone || '-') + '</td>' +
            '<td>' + s.users_count + '</td>' +
            '<td>' + (s.is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-secondary">Inactive</span>') + '</td>' +
            '<td class="text-end">' +
                '<button class="btn btn-outline-primary btn-sm btn-edit" data-id="' + s.id + '">Edit</button> ' +
                '<button class="btn btn-outline-danger btn-sm btn-delete" data-id="' + s.id + '">Delete</button>' +
            '</td>' +
        '</tr>';
    }).join(''));
}

function loadStores() {
    api('GET', '/admin/stores')
        .done(function (res) { stores = res.data; render(); })
        .fail(showError);
}

function findStore(id) {
    return stores.find(function (s) { return s.id === id; });
}

Auth.guard('admin', function () {
    loadStores();

    $('#search').on('input', render);

    $('#addBtn').on('click', function () {
        clearFieldErrors($('#storeForm'));
        $('#storeForm')[0].reset();
        $('#storeId').val('');
        $('#isActive').prop('checked', true);
        $('#storeModalTitle').text('Add store');
        storeModal.show();
    });

    $('#storesBody').on('click', '.btn-edit', function () {
        const s = findStore($(this).data('id'));
        const $f = $('#storeForm');
        clearFieldErrors($f);
        $('#storeId').val(s.id);
        $f.find('[name=name]').val(s.name);
        $f.find('[name=code]').val(s.code);
        $f.find('[name=address]').val(s.address);
        $f.find('[name=phone]').val(s.phone);
        $('#isActive').prop('checked', !!s.is_active);
        $('#storeModalTitle').text('Edit store');
        storeModal.show();
    });

    $('#storesBody').on('click', '.btn-delete', function () {
        const s = findStore($(this).data('id'));
        if (!confirm('Delete store "' + s.name + '"?')) return;

        api('DELETE', '/admin/stores/' + s.id)
            .done(function (res) { toast(res.message); loadStores(); })
            .fail(showError);
    });

    $('#storeForm').on('submit', function (e) {
        e.preventDefault();
        const $f = $(this);
        const id = $('#storeId').val();
        clearFieldErrors($f);

        const payload = {
            name: $f.find('[name=name]').val(),
            code: $f.find('[name=code]').val(),
            address: $f.find('[name=address]').val(),
            phone: $f.find('[name=phone]').val(),
            is_active: $('#isActive').is(':checked')
        };

        api(id ? 'PUT' : 'POST', id ? '/admin/stores/' + id : '/admin/stores', payload)
            .done(function (res) { storeModal.hide(); toast(res.message); loadStores(); })
            .fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON.errors) {
                    showFieldErrors($f, xhr.responseJSON.errors);
                } else {
                    showError(xhr);
                }
            });
    });
});
</script>
@endpush