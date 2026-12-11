@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Categories')
@section('heading', 'Categories')

@section('content')
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="text-muted small" id="totalInfo"></span>
            <button id="addBtn" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add category</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:70px">#</th>
                        <th>Name</th>
                        <th>Products</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="catBody"></tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="catModal" tabindex="-1">
        <div class="modal-dialog">
            <form id="catForm" class="modal-content" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="catModalTitle">Add category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="catId">
                    <label class="form-label">Category name</label>
                    <input type="text" name="name" class="form-control">
                    <div class="invalid-feedback"></div>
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
        let categories = [];
        const catModal = new bootstrap.Modal(document.getElementById('catModal'));

        function render() {
            $('#totalInfo').text(categories.length + ' categorie(s)');

            if (!categories.length) {
                $('#catBody').html('<tr><td colspan="4" class="text-center text-muted py-4">No categories yet.</td></tr>');
                return;
            }

            $('#catBody').html(categories.map(function (c, i) {
                return '<tr>' +
                    '<td>' + (i + 1) + '</td>' +
                    '<td>' + esc(c.name) + '</td>' +
                    '<td><span class="badge bg-secondary">' + c.products_count + '</span></td>' +
                    '<td class="text-end">' +
                    '<button class="btn btn-outline-primary btn-sm btn-edit" data-id="' + c.id + '">Edit</button> ' +
                    '<button class="btn btn-outline-danger btn-sm btn-delete" data-id="' + c.id + '">Delete</button>' +
                    '</td>' +
                    '</tr>';
            }).join(''));
        }

        function loadCategories() {
            api('GET', '/admin/categories')
                .done(function (res) { categories = res.data; render(); })
                .fail(showError);
        }

        function findCategory(id) {
            return categories.find(function (c) { return c.id === id; });
        }

        Auth.guard('admin', function () {
            loadCategories();

            $('#addBtn').on('click', function () {
                clearFieldErrors($('#catForm'));
                $('#catForm')[0].reset();
                $('#catId').val('');
                $('#catModalTitle').text('Add category');
                catModal.show();
            });

            $('#catBody').on('click', '.btn-edit', function () {
                const c = findCategory($(this).data('id'));
                clearFieldErrors($('#catForm'));
                $('#catId').val(c.id);
                $('#catForm [name=name]').val(c.name);
                $('#catModalTitle').text('Edit category');
                catModal.show();
            });

            $('#catBody').on('click', '.btn-delete', function () {
                const c = findCategory($(this).data('id'));
                if (!confirm('Delete category "' + c.name + '"?')) return;

                api('DELETE', '/admin/categories/' + c.id)
                    .done(function (res) { toast(res.message); loadCategories(); })
                    .fail(showError);
            });

            $('#catForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this), id = $('#catId').val();
                clearFieldErrors($f);

                api(id ? 'PUT' : 'POST', id ? '/admin/categories/' + id : '/admin/categories', {
                    name: $f.find('[name=name]').val()
                })
                    .done(function (res) { catModal.hide(); toast(res.message); loadCategories(); })
                    .fail(function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON.errors) showFieldErrors($f, xhr.responseJSON.errors);
                        else showError(xhr);
                    });
            });
        });
    </script>
@endpush