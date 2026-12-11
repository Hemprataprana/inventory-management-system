@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Products')
@section('heading', 'Products')

@section('content')
    <div class="card shadow-sm">
        <div class="card-header bg-white">
            <div class="row g-2 align-items-center">
                <div class="col-md-4">
                    <input id="search" type="search" class="form-control form-control-sm"
                        placeholder="Search name or SKU...">
                </div>
                <div class="col-6 col-md-2">
                    <select id="filterCategory" class="form-select form-select-sm">
                        <option value="">All categories</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select id="filterStatus" class="form-select form-select-sm">
                        <option value="">All status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select id="filterStock" class="form-select form-select-sm">
                        <option value="">All stock</option>
                        <option value="low">Low stock</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <button id="addBtn" class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg me-1"></i>Add
                        product</button>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th></th>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Warehouse stock</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="productsBody"></tbody>
            </table>
        </div>

        <div class="card-footer bg-white d-flex justify-content-between align-items-center">
            <button id="prevBtn" class="btn btn-outline-secondary btn-sm">Previous</button>
            <span id="pageInfo" class="small text-muted"></span>
            <button id="nextBtn" class="btn btn-outline-secondary btn-sm">Next</button>
        </div>
    </div>

    <!-- Create / edit modal -->
    <div class="modal fade" id="productModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <form id="productForm" class="modal-content" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="productModalTitle">Add product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="productId">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Product name</label>
                            <input type="text" name="name" class="form-control">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">SKU</label>
                            <input type="text" name="sku" class="form-control" placeholder="e.g. GRC-001">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Category</label>
                            <select name="category_id" id="formCategory" class="form-select"></select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Unit</label>
                            <input type="text" name="unit" class="form-control" list="unitList" value="pcs">
                            <datalist id="unitList">
                                <option value="pcs">
                                <option value="kg">
                                <option value="g">
                                <option value="ltr">
                                <option value="box">
                                <option value="pkt">
                                <option value="bag">
                                <option value="ream">
                            </datalist>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Price (INR)</label>
                            <input type="number" name="price" class="form-control" min="0" step="0.01" value="0">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Reorder level</label>
                            <input type="number" name="reorder_level" class="form-control" min="0" step="1" value="10">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="2"></textarea>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Image (jpg, png, webp, max 2 MB)</label>
                            <input type="file" name="image" id="imageInput" class="form-control"
                                accept="image/png,image/jpeg,image/webp">
                            <div class="invalid-feedback"></div>
                            <div class="form-check mt-2 d-none" id="removeImageWrap">
                                <input class="form-check-input" type="checkbox" id="removeImage">
                                <label class="form-check-label" for="removeImage">Remove current image</label>
                            </div>
                        </div>
                        <div class="col-md-4 text-center">
                            <img id="imgPreview" class="img-thumbnail preview-img d-none" alt="Preview">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="isActive" checked>
                                <label class="form-check-label" for="isActive">Active</label>
                            </div>
                        </div>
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
        let page = 1;
        let productsById = {};
        let searchTimer = null;
        const productModal = new bootstrap.Modal(document.getElementById('productModal'));

        function productRow(p) {
            const qty = p.warehouse_stock ? p.warehouse_stock.quantity : 0;
            const low = qty <= p.reorder_level;
            const img = p.image_url
                ? '<img src="' + esc(p.image_url) + '" class="thumb" alt="">'
                : '<div class="thumb thumb-empty"><i class="bi bi-image"></i></div>';

            return '<tr>' +
                '<td>' + img + '</td>' +
                '<td><div class="fw-semibold">' + esc(p.name) + '</div>' +
                '<div class="small text-muted"><code>' + esc(p.sku) + '</code> &middot; ' + esc(p.unit) + '</div></td>' +
                '<td>' + esc(p.category ? p.category.name : '-') + '</td>' +
                '<td>' + formatMoney(p.price) + '</td>' +
                '<td><span class="badge bg-' + (low ? 'danger' : 'success') + '">' + qty + '</span>' +
                '<div class="small text-muted">Reorder at ' + p.reorder_level + '</div></td>' +
                '<td>' + (p.is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Inactive</span>') + '</td>' +
                '<td class="text-end">' +
                '<button class="btn btn-outline-primary btn-sm btn-edit" data-id="' + p.id + '">Edit</button> ' +
                '<button class="btn btn-outline-danger btn-sm btn-delete" data-id="' + p.id + '">Delete</button>' +
                '</td>' +
                '</tr>';
        }

        function loadProducts() {
            $('#productsBody').html('<tr><td colspan="7" class="text-center py-4">Loading...</td></tr>');

            api('GET', '/admin/products', {
                q: $('#search').val(),
                category_id: $('#filterCategory').val(),
                status: $('#filterStatus').val(),
                stock: $('#filterStock').val(),
                page: page
            })
                .done(function (res) {
                    // deleted the last row of the last page? step back one page
                    if (!res.data.length && res.current_page > 1) { page = res.last_page; loadProducts(); return; }

                    productsById = {};
                    if (!res.data.length) {
                        $('#productsBody').html('<tr><td colspan="7" class="text-center text-muted py-4">No products found.</td></tr>');
                    } else {
                        $('#productsBody').html(res.data.map(function (p) {
                            productsById[p.id] = p;
                            return productRow(p);
                        }).join(''));
                    }

                    $('#pageInfo').text(res.total
                        ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total
                        : '0 products');
                    $('#prevBtn').prop('disabled', res.current_page <= 1);
                    $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
                })
                .fail(showError);
        }

        function loadCategories(done) {
            api('GET', '/admin/categories').done(function (res) {
                const options = res.data.map(function (c) {
                    return '<option value="' + c.id + '">' + esc(c.name) + '</option>';
                }).join('');

                $('#filterCategory').html('<option value="">All categories</option>' + options);
                $('#formCategory').html(options || '<option value="">Create a category first</option>');
                if (done) done();
            }).fail(showError);
        }

        function resetImageUi(url) {
            $('#imageInput').val('');
            $('#removeImage').prop('checked', false);
            $('#removeImageWrap').toggleClass('d-none', !url);
            if (url) $('#imgPreview').attr('src', url).removeClass('d-none');
            else $('#imgPreview').addClass('d-none').removeAttr('src');
        }

        Auth.guard('admin', function () {
            loadCategories(loadProducts);

            $('#search').on('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function () { page = 1; loadProducts(); }, 300);
            });
            $('#filterCategory, #filterStatus, #filterStock').on('change', function () { page = 1; loadProducts(); });
            $('#prevBtn').on('click', function () { page--; loadProducts(); });
            $('#nextBtn').on('click', function () { page++; loadProducts(); });

            $('#imageInput').on('change', function () {
                const file = this.files[0];
                if (file) $('#imgPreview').attr('src', URL.createObjectURL(file)).removeClass('d-none');
            });

            $('#addBtn').on('click', function () {
                const $f = $('#productForm');
                clearFieldErrors($f);
                $f[0].reset();
                $('#productId').val('');
                $('#isActive').prop('checked', true);
                resetImageUi(null);
                $('#productModalTitle').text('Add product');
                productModal.show();
            });

            $('#productsBody').on('click', '.btn-edit', function () {
                const p = productsById[$(this).data('id')];
                const $f = $('#productForm');
                clearFieldErrors($f);
                $f[0].reset();

                $('#productId').val(p.id);
                $f.find('[name=name]').val(p.name);
                $f.find('[name=sku]').val(p.sku);
                $f.find('[name=category_id]').val(p.category_id);
                $f.find('[name=unit]').val(p.unit);
                $f.find('[name=price]').val(p.price);
                $f.find('[name=reorder_level]').val(p.reorder_level);
                $f.find('[name=description]').val(p.description);
                $('#isActive').prop('checked', !!p.is_active);
                resetImageUi(p.image_url);

                $('#productModalTitle').text('Edit product');
                productModal.show();
            });

            $('#productsBody').on('click', '.btn-delete', function () {
                const p = productsById[$(this).data('id')];
                if (!confirm('Delete product "' + p.name + '"?')) return;

                api('DELETE', '/admin/products/' + p.id)
                    .done(function (res) { toast(res.message); loadProducts(); loadCategories(); })
                    .fail(showError);
            });

            $('#productForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this), id = $('#productId').val();
                clearFieldErrors($f);

                const fd = new FormData(this);
                fd.set('is_active', $('#isActive').is(':checked') ? 1 : 0);
                fd.set('remove_image', $('#removeImage').is(':checked') ? 1 : 0);
                if (id) fd.append('_method', 'PUT');

                const $btn = $f.find('button[type=submit]').prop('disabled', true);

                apiForm(id ? '/admin/products/' + id : '/admin/products', fd)
                    .done(function (res) { productModal.hide(); toast(res.message); loadProducts(); })
                    .fail(function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON.errors) showFieldErrors($f, xhr.responseJSON.errors);
                        else showError(xhr);
                    })
                    .always(function () { $btn.prop('disabled', false); });
            });
        });
    </script>
@endpush