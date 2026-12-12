@extends('layouts.panel', ['role' => 'store'])
@section('title', 'My Stock')
@section('heading', 'My Stock')

@section('content')
    <div class="card shadow-sm">
        <div class="card-header bg-white">
            <div class="row g-2 align-items-center">
                <div class="col-md-5">
                    <input id="search" type="search" class="form-control form-control-sm"
                        placeholder="Search name or SKU...">
                </div>
                <div class="col-6 col-md-3">
                    <select id="filterLevel" class="form-select form-select-sm">
                        <option value="">All stock levels</option>
                        <option value="in">In stock</option>
                        <option value="low">Low stock</option>
                        <option value="out">Out of stock</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <button id="clearBtn" class="btn btn-outline-secondary btn-sm w-100" disabled>Clear</button>
                </div>
            </div>
        </div>
        <div class="card-header bg-white d-flex justify-content-end gap-2 py-2">
            <button id="xlsxBtn" class="btn btn-outline-success btn-sm"><i
                    class="bi bi-file-earmark-excel me-1"></i>CSV (Excel)</button>
            <button id="pdfBtn" class="btn btn-outline-danger btn-sm"><i
                    class="bi bi-file-earmark-pdf me-1"></i>PDF</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Product</th>
                        <th class="d-none d-md-table-cell">Category</th>
                        <th>Quantity</th>
                        <th class="d-none d-sm-table-cell">Price</th>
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

    <!-- Stock out -->
    <div class="modal fade" id="outModal" tabindex="-1">
        <div class="modal-dialog">
            <form id="outForm" class="modal-content" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title">Stock out (sold or used)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-2 mb-3 bg-light">
                        <div class="fw-semibold" id="outProduct"></div>
                        <div class="small text-muted" id="outCurrent"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Quantity</label>
                        <input type="number" name="quantity" class="form-control" min="1" step="1">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason</label>
                        <select name="reason" class="form-select">
                            <option value="sold">Sold</option>
                            <option value="used">Used internally</option>
                            <option value="other">Other</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Note (optional)</label>
                        <input type="text" name="note" class="form-control" maxlength="255">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div id="outPreview" class="small"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Record stock out</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Damage / expiry -->
    <div class="modal fade" id="damageModal" tabindex="-1">
        <div class="modal-dialog">
            <form id="damageForm" class="modal-content" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title">Report damaged or expired items</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-2 mb-3 bg-light">
                        <div class="fw-semibold" id="damageProduct"></div>
                        <div class="small text-muted" id="damageCurrent"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">What happened?</label>
                        <select name="type" class="form-select">
                            <option value="damaged">Damaged</option>
                            <option value="expired">Expired</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Quantity affected</label>
                        <input type="number" name="quantity" class="form-control" min="1" step="1">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Note (optional)</label>
                        <textarea name="note" class="form-control" rows="2" maxlength="500"></textarea>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div id="damagePreview" class="small"></div>
                    <div class="alert alert-warning py-2 small mt-2 mb-0">
                        These items are written off and removed from your stock. The admin can see this report.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Submit report</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        const state = { page: 1 };
        let rowsByProduct = {};
        let selected = null;
        let searchTimer = null, listRequest = null;

        const outModal = new bootstrap.Modal(document.getElementById('outModal'));
        const damageModal = new bootstrap.Modal(document.getElementById('damageModal'));

        function filters() {
            const p = new URLSearchParams(window.location.search);
            return { q: $('#search').val().trim(), level: $('#filterLevel').val() };
        }

        function levelBadge(qty, reorder) {
            if (qty === 0) return '<span class="badge bg-danger">Out of stock</span>';
            if (qty <= reorder) return '<span class="badge bg-warning text-dark">Low</span>';
            return '<span class="badge bg-success">In stock</span>';
        }

        function stockRow(s) {
            const p = s.product, qty = Number(s.quantity);
            const off = qty === 0 ? ' disabled' : '';

            return '<tr>' +
                '<td><div class="fw-semibold">' + esc(p.name) + '</div><div class="small text-muted"><code>' + esc(p.sku) + '</code></div></td>' +
                '<td class="d-none d-md-table-cell">' + esc(p.category ? p.category.name : '-') + '</td>' +
                '<td><span class="fw-bold">' + qty + '</span> ' + esc(p.unit) + '<div>' + levelBadge(qty, p.reorder_level) + '</div></td>' +
                '<td class="d-none d-sm-table-cell">' + formatMoney(p.price) + '</td>' +
                '<td class="text-end text-nowrap">' +
                '<button class="btn btn-primary btn-sm btn-out" data-id="' + s.product_id + '"' + off + '>Stock out</button> ' +
                '<button class="btn btn-outline-danger btn-sm btn-damage" data-id="' + s.product_id + '"' + off + '>Damage</button>' +
                '</td>' +
                '</tr>';
        }

        function loadStock() {
            const f = filters();
            $('#clearBtn').prop('disabled', !(f.q || f.level));

            if (listRequest) listRequest.abort();
            $('#stockBody').css('opacity', 0.5);

            const req = listRequest = api('GET', '/store/stock', $.extend({}, f, { page: state.page }));

            req.done(function (res) {
                if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadStock(); return; }

                rowsByProduct = {};
                $('#stockBody').html(res.data.length
                    ? res.data.map(function (s) { rowsByProduct[s.product_id] = s; return stockRow(s); }).join('')
                    : '<tr><td colspan="5" class="text-center text-muted py-4">No stock found. Confirm an incoming allocation to see items here.</td></tr>');

                $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 products');
                $('#prevBtn').prop('disabled', res.current_page <= 1);
                $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
            })
                .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
                .always(function () { if (req === listRequest) $('#stockBody').css('opacity', 1); });
        }

        /* shows "Remaining after: X" and blocks quantities above what is available */
        function preview($form, $box) {
            const qty = parseInt($form.find('[name=quantity]').val(), 10);
            const $btn = $form.find('button[type=submit]');

            if (!qty || qty < 1) { $box.text(''); $btn.prop('disabled', false); return; }

            const left = Number(selected.quantity) - qty;
            if (left < 0) {
                $box.html('<span class="text-danger">Not enough stock. Only ' + selected.quantity + ' available.</span>');
                $btn.prop('disabled', true);
            } else {
                $box.html('Remaining after this: <strong>' + left + '</strong>');
                $btn.prop('disabled', false);
            }
        }

        function send($form, url, payload, modal) {
            clearFieldErrors($form);
            const $btn = $form.find('button[type=submit]').prop('disabled', true);

            api('POST', url, payload)
                .done(function (res) { modal.hide(); toast(res.message); loadStock(); })
                .fail(function (xhr) {
                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) showFieldErrors($form, xhr.responseJSON.errors);
                    else showError(xhr);
                })
                .always(function () { $btn.prop('disabled', false); });
        }

        function openFor(id, $form, $name, $current, $box, modal) {
            selected = rowsByProduct[id];
            clearFieldErrors($form);
            $form[0].reset();
            $name.text(selected.product.name + ' (' + selected.product.sku + ')');
            $current.text('In your store now: ' + selected.quantity + ' ' + selected.product.unit);
            $box.text('');
            $form.find('button[type=submit]').prop('disabled', false);
            modal.show();
        }

        Auth.guard('store', function () {
            $('#xlsxBtn, #pdfBtn').on('click', function () {
                const format = this.id === 'pdfBtn' ? 'pdf' : 'csv';
                exportFile('/store/reports/export/stock', $.extend({}, filters(), { format: format }), 'my-stock.' + format, $(this));
            });
            const p = new URLSearchParams(window.location.search);
            if (['in', 'low', 'out'].includes(p.get('level'))) $('#filterLevel').val(p.get('level'));
            loadStock();

            $('#search').on('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function () { state.page = 1; loadStock(); }, 300);
            });
            $('#filterLevel').on('change', function () { state.page = 1; loadStock(); });
            $('#clearBtn').on('click', function () {
                $('#search').val('');
                $('#filterLevel').val('');
                state.page = 1;
                loadStock();
            });
            $('#prevBtn').on('click', function () { state.page--; loadStock(); });
            $('#nextBtn').on('click', function () { state.page++; loadStock(); });

            /* stock out */
            $('#stockBody').on('click', '.btn-out', function () {
                openFor($(this).data('id'), $('#outForm'), $('#outProduct'), $('#outCurrent'), $('#outPreview'), outModal);
            });
            $('#outForm [name=quantity]').on('input', function () { preview($('#outForm'), $('#outPreview')); });
            $('#outForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this);
                send($f, '/store/stock-out', {
                    product_id: selected.product_id,
                    quantity: parseInt($f.find('[name=quantity]').val(), 10) || '',
                    reason: $f.find('[name=reason]').val(),
                    note: $f.find('[name=note]').val()
                }, outModal);
            });

            /* damage and expiry */
            $('#stockBody').on('click', '.btn-damage', function () {
                openFor($(this).data('id'), $('#damageForm'), $('#damageProduct'), $('#damageCurrent'), $('#damagePreview'), damageModal);
            });
            $('#damageForm [name=quantity]').on('input', function () { preview($('#damageForm'), $('#damagePreview')); });
            $('#damageForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this);
                if (!confirm('Write off these items? This cannot be undone.')) return;
                send($f, '/store/damage-reports', {
                    product_id: selected.product_id,
                    type: $f.find('[name=type]').val(),
                    quantity: parseInt($f.find('[name=quantity]').val(), 10) || '',
                    note: $f.find('[name=note]').val()
                }, damageModal);
            });
        });
    </script>
@endpush