@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Stock Ledger')
@section('heading', 'Stock Ledger')

@section('content')
    <div class="card shadow-sm">
        <div class="card-header bg-white">
            <div class="row g-2 align-items-center">
                <div class="col-md-3">
                    <input id="search" type="search" class="form-control form-control-sm"
                        placeholder="Search product or SKU...">
                </div>
                <div class="col-6 col-md-2">
                    <select id="filterType" class="form-select form-select-sm">
                        <option value="">All types</option>
                        <option value="purchase">Purchase</option>
                        <option value="adjust">Adjustment</option>
                        <option value="allocate">Allocation</option>
                        <option value="receive">Store receipt</option>
                        <option value="sale">Sale / use</option>
                        <option value="damage">Damage</option>
                        <option value="return">Return</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select id="filterDirection" class="form-select form-select-sm">
                        <option value="">In and out</option>
                        <option value="in">Stock in</option>
                        <option value="out">Stock out</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <input id="fromDate" type="date" class="form-control form-control-sm" title="From date">
                </div>
                <div class="col-6 col-md-2">
                    <input id="toDate" type="date" class="form-control form-control-sm" title="To date">
                </div>
                <div class="col-12 col-md-1">
                    <button id="clearBtn" class="btn btn-outline-secondary btn-sm w-100" title="Clear filters" disabled>
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>
            <div id="productChip" class="mt-2 d-none">
                <span class="badge text-bg-primary">
                    Product: <span id="productChipName"></span>
                    <button type="button" id="chipClose" class="btn-close btn-close-white ms-1" style="font-size:.6rem"
                        aria-label="Remove"></button>
                </span>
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
                        <th>When</th>
                        <th>Product</th>
                        <th>Type</th>
                        <th class="text-end">Quantity</th>
                        <th class="text-end">Balance after</th>
                        <th class="d-none d-md-table-cell">Location</th>
                        <th class="d-none d-lg-table-cell">By</th>
                        <th class="d-none d-lg-table-cell">Details</th>
                    </tr>
                </thead>
                <tbody id="ledgerBody"></tbody>
            </table>
        </div>

        <div class="card-footer bg-white d-flex justify-content-between align-items-center">
            <button id="prevBtn" class="btn btn-outline-secondary btn-sm">Previous</button>
            <span id="pageInfo" class="small text-muted"></span>
            <button id="nextBtn" class="btn btn-outline-secondary btn-sm">Next</button>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        const state = { page: 1, productId: '', productName: '' };
        let searchTimer = null;
        let listRequest = null;

        const typeInfo = {
            purchase: { label: 'Purchase', cls: 'success' },
            adjust: { label: 'Adjustment', cls: 'secondary' },
            allocate: { label: 'Allocation', cls: 'primary' },
            receive: { label: 'Store receipt', cls: 'info text-dark' },
            sale: { label: 'Sale / use', cls: 'warning text-dark' },
            damage: { label: 'Damage', cls: 'danger' },
            return: { label: 'Return', cls: 'dark' }
        };

        function filters() {
            return {
                q: $('#search').val().trim(),
                type: $('#filterType').val(),
                direction: $('#filterDirection').val(),
                from: $('#fromDate').val(),
                to: $('#toDate').val(),
                product_id: state.productId
            };
        }

        function details(m) {
            const parts = [];
            if (m.supplier) parts.push('Supplier: ' + m.supplier);
            if (m.batch_no) parts.push('Batch: ' + m.batch_no);
            if (m.note) parts.push(m.note);
            return parts.length ? esc(parts.join(' \u00b7 ')) : '<span class="text-muted">-</span>';
        }

        function ledgerRow(m) {
            const t = typeInfo[m.type] || { label: m.type, cls: 'secondary' };
            const sign = m.direction === 'in'
                ? '<span class="text-success fw-semibold">+' + m.quantity + '</span>'
                : '<span class="text-danger fw-semibold">-' + m.quantity + '</span>';
            const product = m.product
                ? esc(m.product.name) + (m.product.deleted_at ? ' <span class="badge bg-secondary">deleted</span>' : '') +
                '<div class="small text-muted"><code>' + esc(m.product.sku) + '</code></div>'
                : '-';

            return '<tr>' +
                '<td class="text-nowrap small">' + new Date(m.created_at).toLocaleString() + '</td>' +
                '<td>' + product + '</td>' +
                '<td><span class="badge bg-' + t.cls + '">' + esc(t.label) + '</span></td>' +
                '<td class="text-end">' + sign + '</td>' +
                '<td class="text-end">' + m.balance_after + '</td>' +
                '<td class="d-none d-md-table-cell">' + esc(m.store ? m.store.name : 'Warehouse') + '</td>' +
                '<td class="d-none d-lg-table-cell">' + esc(m.creator ? m.creator.name : '-') + '</td>' +
                '<td class="d-none d-lg-table-cell small">' + details(m) + '</td>' +
                '</tr>';
        }

        function loadLedger() {
            const f = filters();
            $('#clearBtn').prop('disabled', !(f.q || f.type || f.direction || f.from || f.to || f.product_id));

            if (listRequest) listRequest.abort();
            $('#ledgerBody').css('opacity', 0.5);

            const req = listRequest = api('GET', '/admin/movements', $.extend({}, f, { page: state.page }));

            req.done(function (res) {
                if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadLedger(); return; }

                $('#ledgerBody').html(res.data.length
                    ? res.data.map(ledgerRow).join('')
                    : '<tr><td colspan="8" class="text-center text-muted py-4">No stock movements found.</td></tr>');

                $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 movements');
                $('#prevBtn').prop('disabled', res.current_page <= 1);
                $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
            })
                .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
                .always(function () { if (req === listRequest) $('#ledgerBody').css('opacity', 1); });
        }

        function showChip() {
            if (state.productId) {
                $('#productChipName').text(state.productName || ('#' + state.productId));
                $('#productChip').removeClass('d-none');
            } else {
                $('#productChip').addClass('d-none');
            }
        }

        Auth.guard('admin', function () {
            $('#xlsxBtn, #pdfBtn').on('click', function () {
                const format = this.id === 'pdfBtn' ? 'pdf' : 'csv';
                exportFile('/admin/reports/export/movements', $.extend({}, filters(), { format: format }), 'stock-ledger.' + format, $(this));
            });
            const p = new URLSearchParams(window.location.search);
            state.productId = p.get('product_id') || '';
            state.productName = p.get('name') || '';
            showChip();
            loadLedger();

            $('#search').on('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function () { state.page = 1; loadLedger(); }, 300);
            });
            $('#filterType, #filterDirection, #fromDate, #toDate').on('change', function () { state.page = 1; loadLedger(); });

            $('#chipClose').on('click', function () {
                state.productId = '';
                state.productName = '';
                history.replaceState(null, '', window.location.pathname);
                showChip();
                state.page = 1;
                loadLedger();
            });

            $('#clearBtn').on('click', function () {
                $('#search, #fromDate, #toDate').val('');
                $('#filterType, #filterDirection').val('');
                $('#chipClose').trigger('click');
            });

            $('#prevBtn').on('click', function () { state.page--; loadLedger(); });
            $('#nextBtn').on('click', function () { state.page++; loadLedger(); });
        });
    </script>
@endpush