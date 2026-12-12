@extends('layouts.panel', ['role' => 'store'])
@section('title', 'Dashboard')
@section('heading', 'Store Dashboard')

@section('content')
<div id="incomingAlert" class="alert alert-warning d-none">
    <i class="bi bi-truck me-1"></i><span id="incomingText"></span>
    <a href="/store/incoming" class="alert-link">Review now</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Your store</div>
                <div class="fs-4 fw-bold" id="storeName">-</div>
                <div class="text-muted" id="storeAddress"></div>
            </div>
        </div>
    </div>
    <div class="col-4 col-lg-2">
        <a href="/store/incoming" class="text-decoration-none text-dark">
            <div class="card stat-card shadow-sm h-100" id="cardIncoming">
                <div class="card-body">
                    <div class="text-muted small">Incoming</div>
                    <div class="stat-number" id="statIncoming">-</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-4 col-lg-2">
        <a href="/store/stock" class="text-decoration-none text-dark">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Items in stock</div>
                    <div class="stat-number" id="statItems">-</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-4 col-lg-2">
        <a href="/store/stock?level=low" class="text-decoration-none text-dark">
            <div class="card stat-card shadow-sm h-100" id="cardLow">
                <div class="card-body">
                    <div class="text-muted small">Low stock</div>
                    <div class="stat-number" id="statLow">-</div>
                </div>
            </div>
        </a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Stock movement in my store</span>
                <select id="chartDays" class="form-select form-select-sm w-auto">
                    <option value="7">Last 7 days</option>
                    <option value="30" selected>Last 30 days</option>
                    <option value="90">Last 90 days</option>
                </select>
            </div>
            <div class="card-body">
                <div id="moveWrap" class="chart-box"><canvas id="moveChart"></canvas></div>
                <div id="moveEmpty" class="text-center text-muted py-5 d-none">No stock movement in this period.</div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Running low</span>
                <span id="lowTotal" class="badge bg-secondary">0</span>
            </div>
            <ul class="list-group list-group-flush" id="lowList"></ul>
            <div class="card-footer bg-white">
                <a href="/store/requests" class="btn btn-outline-primary btn-sm">Request restock</a>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
let moveChart = null;

function dayLabel(iso) {
    return new Date(iso + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

function loadChart() {
    api('GET', '/store/reports/charts/movements', { days: $('#chartDays').val() }).done(function (d) {
        const empty = d.received.concat(d.sold, d.written_off).every(function (v) { return v === 0; });
        $('#moveWrap').toggleClass('d-none', empty);
        $('#moveEmpty').toggleClass('d-none', !empty);
        if (empty) return;

        if (moveChart) moveChart.destroy();
        moveChart = new Chart(document.getElementById('moveChart'), {
            type: 'bar',
            data: {
                labels: d.labels.map(dayLabel),
                datasets: [
                    { label: 'Received', data: d.received, backgroundColor: '#198754' },
                    { label: 'Sold or used', data: d.sold, backgroundColor: '#ffc107' },
                    { label: 'Damaged or expired', data: d.written_off, backgroundColor: '#dc3545' }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } }
            }
        });
    }).fail(showError);
}

function loadLow() {
    api('GET', '/store/reports/alerts').done(function (d) {
        $('#lowTotal').text(d.total);
        $('#lowList').html(d.items.length
            ? d.items.map(function (i) {
                const cls = i.quantity === 0 ? 'danger' : 'warning text-dark';
                return '<li class="list-group-item d-flex justify-content-between align-items-center">' +
                    '<span>' + esc(i.product) + '</span>' +
                    '<span><span class="badge bg-' + cls + '">' + i.quantity + ' ' + esc(i.unit) + '</span>' +
                    '<span class="small text-muted ms-2">min ' + i.reorder_level + '</span></span></li>';
            }).join('')
            : '<li class="list-group-item text-muted">Everything is above its reorder level.</li>');
    }).fail(showError);
}

Auth.guard('store', function () {
    api('GET', '/store/dashboard')
        .done(function (res) {
            $('#storeName').text(res.store.name + ' (' + res.store.code + ')');
            $('#storeAddress').text(res.store.address || '');
            $('#statIncoming').text(res.incoming);
            $('#statItems').text(res.items);
            $('#statLow').text(res.low_stock);
            $('#cardIncoming').toggleClass('stat-warning', res.incoming > 0);
            $('#cardLow').toggleClass('stat-danger', res.low_stock > 0);

            if (res.incoming > 0) {
                $('#incomingText').text(res.incoming + (res.incoming === 1
                    ? ' allocation is waiting for your confirmation.'
                    : ' allocations are waiting for your confirmation.'));
                $('#incomingAlert').removeClass('d-none');
            }
        })
        .fail(showError);

    loadChart();
    loadLow();
    $('#chartDays').on('change', loadChart);
});
</script>
@endpush