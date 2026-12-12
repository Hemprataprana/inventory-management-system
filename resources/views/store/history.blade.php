@extends('layouts.panel', ['role' => 'store'])
@section('title', 'History')
@section('heading', 'Stock History')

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
                        <option value="receive">Received</option>
                        <option value="sale">Stock out</option>
                        <option value="damage">Damaged / expired</option>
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
                        <th class="d-none d-md-table-cell">By</th>
                        <th class="d-none d-md-table-cell">Details</th>
                    </tr>
                </thead>
                <tbody id="historyBody"></tbody>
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
        const state = { page: 1 };
        let searchTimer = null, listRequest = null;

        const typeInfo = {
            receive: { label: 'Received', cls: 'info text-dark' },
            sale: { label: 'Stock out', cls: 'warning text-dark' },
            damage: { label: 'Damaged / expired', cls: 'danger' },
            adjust: { label: 'Adjustment', cls: 'secondary' },
            return: { label: 'Return', cls: 'dark' }
        };

        function filters() {
            return {
                q: $('#search').val().trim(),
                type: $('#filterType').val(),
                direction: $('#filterDirection').val(),
                from: $('#fromDate').val(),
                to: $('#toDate').val()
            };
        }

        function historyRow(m) {
            const t = typeInfo[m.type] || { label: m.type, cls: 'secondary' };
            const sign = m.direction === 'in'
                ? '<span class="text-success fw-semibold">+' + m.quantity + '</span>'
                : '<span class="text-danger fw-semibold">-' + m.quantity + '</span>';

            return '<tr>' +
                '<td class="text-nowrap small">' + new Date(m.created_at).toLocaleString() + '</td>' +
                '<td>' + esc(m.product ? m.product.name : '-') + '<div class="small text-muted"><code>' + esc(m.product ? m.product.sku : '') + '</code></div></td>' +
                '<td><span class="badge bg-' + t.cls + '">' + esc(t.label) + '</span></td>' +
                '<td class="text-end">' + sign + ' ' + esc(m.product ? m.product.unit : '') + '</td>' +
                '<td class="text-end">' + m.balance_after + '</td>' +
                '<td class="d-none d-md-table-cell">' + esc(m.creator ? m.creator.name : '-') + '</td>' +
                '<td class="d-none d-md-table-cell small">' + (m.note ? esc(m.note) : '<span class="text-muted">-</span>') + '</td>' +
                '</tr>';
        }

        function loadHistory() {
            const f = filters();
            $('#clearBtn').prop('disabled', !(f.q || f.type || f.direction || f.from || f.to));

            if (listRequest) listRequest.abort();
            $('#historyBody').css('opacity', 0.5);

            const req = listRequest = api('GET', '/store/movements', $.extend({}, f, { page: state.page }));

            req.done(function (res) {
                if (!res.data.length && res.current_page > 1) { state.page = res.last_page; loadHistory(); return; }

                $('#historyBody').html(res.data.length
                    ? res.data.map(historyRow).join('')
                    : '<tr><td colspan="7" class="text-center text-muted py-4">No stock movements found.</td></tr>');

                $('#pageInfo').text(res.total ? 'Showing ' + res.from + '-' + res.to + ' of ' + res.total : '0 movements');
                $('#prevBtn').prop('disabled', res.current_page <= 1);
                $('#nextBtn').prop('disabled', res.current_page >= res.last_page);
            })
                .fail(function (xhr, textStatus) { if (textStatus !== 'abort') showError(xhr); })
                .always(function () { if (req === listRequest) $('#historyBody').css('opacity', 1); });
        }

        Auth.guard('store', function () {
            $('#xlsxBtn, #pdfBtn').on('click', function () {
                const format = this.id === 'pdfBtn' ? 'pdf' : 'csv';
                exportFile('/store/reports/export/movements', $.extend({}, filters(), { format: format }), 'stock-history.' + format, $(this));
            });
            loadHistory();

            $('#search').on('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function () { state.page = 1; loadHistory(); }, 300);
            });
            $('#filterType, #filterDirection, #fromDate, #toDate').on('change', function () { state.page = 1; loadHistory(); });
            $('#clearBtn').on('click', function () {
                $('#search, #fromDate, #toDate').val('');
                $('#filterType, #filterDirection').val('');
                state.page = 1;
                loadHistory();
            });
            $('#prevBtn').on('click', function () { state.page--; loadHistory(); });
            $('#nextBtn').on('click', function () { state.page++; loadHistory(); });
        });
    </script>
@endpush