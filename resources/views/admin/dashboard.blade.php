@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'Dashboard')
@section('heading', 'Admin Dashboard')

@section('content')
@php
    $cards = [
        ['key' => 'units',            'label' => 'Units in warehouse', 'icon' => 'boxes',               'link' => '/admin/warehouse'],
        ['key' => 'value',            'label' => 'Warehouse value',    'icon' => 'currency-rupee',      'link' => '/admin/reports'],
        ['key' => 'stores',           'label' => 'Active stores',      'icon' => 'shop',                'link' => '/admin/stores'],
        ['key' => 'products',         'label' => 'Products',           'icon' => 'box',                 'link' => '/admin/products'],
        ['key' => 'pending_users',    'label' => 'Pending approvals',  'icon' => 'hourglass-split',     'link' => '/admin/users?status=pending'],
        ['key' => 'pending_requests', 'label' => 'Pending requests',   'icon' => 'inbox',               'link' => '/admin/requests'],
        ['key' => 'low',              'label' => 'Low stock',          'icon' => 'exclamation-triangle', 'link' => '/admin/warehouse?stock=low'],
        ['key' => 'out',              'label' => 'Out of stock',       'icon' => 'x-octagon',           'link' => '/admin/warehouse?stock=out'],
    ];
@endphp

<div class="d-flex justify-content-between align-items-center mb-3">
    <span class="text-muted small" id="updatedAt">Loading...</span>
    <button id="refreshBtn" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
</div>

<div class="row g-3 mb-4">
    @foreach ($cards as $c)
        <div class="col-6 col-lg-3">
            <a href="{{ $c['link'] }}" class="text-decoration-none text-dark">
                <div class="card stat-card shadow-sm h-100" id="card-{{ $c['key'] }}">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small">{{ $c['label'] }}</div>
                            <div class="stat-number" id="stat-{{ $c['key'] }}">-</div>
                        </div>
                        <i class="bi bi-{{ $c['icon'] }} fs-2 text-primary"></i>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Stock by category</div>
            <div class="card-body">
                <div id="catWrap" class="chart-box"><canvas id="catChart"></canvas></div>
                <div id="catEmpty" class="text-center text-muted py-5 d-none">No data yet.</div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Allocations over time</span>
                <select id="allocDays" class="form-select form-select-sm w-auto">
                    <option value="7">Last 7 days</option>
                    <option value="30" selected>Last 30 days</option>
                    <option value="90">Last 90 days</option>
                </select>
            </div>
            <div class="card-body">
                <div id="allocWrap" class="chart-box"><canvas id="allocChart"></canvas></div>
                <div id="allocEmpty" class="text-center text-muted py-5 d-none">No allocations in this period.</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <span class="fw-semibold">Top moving products</span>
                <div class="d-flex gap-2">
                    <select id="topMetric" class="form-select form-select-sm w-auto">
                        <option value="allocated">Allocated to stores</option>
                        <option value="sold">Sold or used in stores</option>
                    </select>
                    <select id="topDays" class="form-select form-select-sm w-auto">
                        <option value="7">7 days</option>
                        <option value="30" selected>30 days</option>
                        <option value="90">90 days</option>
                    </select>
                </div>
            </div>
            <div class="card-body">
                <div id="topWrap" class="chart-box"><canvas id="topChart"></canvas></div>
                <div id="topEmpty" class="text-center text-muted py-5 d-none">No movement in this period.</div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Low stock alerts</div>
            <div class="card-body p-0">
                <div class="px-3 pt-3 small fw-semibold text-uppercase text-muted">
                    Warehouse <span id="whTotal" class="badge bg-secondary ms-1">0</span>
                </div>
                <ul class="list-group list-group-flush" id="whAlerts"></ul>

                <div class="px-3 pt-3 small fw-semibold text-uppercase text-muted">
                    Stores <span id="stTotal" class="badge bg-secondary ms-1">0</span>
                </div>
                <ul class="list-group list-group-flush" id="stAlerts"></ul>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
const charts = {};

function drawChart(id, config) {
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(document.getElementById(id + 'Chart'), config);
}

function setEmpty(id, empty) {
    $('#' + id + 'Wrap').toggleClass('d-none', empty);
    $('#' + id + 'Empty').toggleClass('d-none', !empty);
}

function dayLabel(iso) {
    return new Date(iso + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

function setCard(key, value, level) {
    $('#stat-' + key).text(value);
    $('#card-' + key).removeClass('stat-warning stat-danger');
    if (level) $('#card-' + key).addClass('stat-' + level);
}

function loadCards() {
    api('GET', '/admin/dashboard').done(function (s) {
        setCard('stores', s.active_stores);
        setCard('products', s.products);
        setCard('pending_users', s.pending_users, s.pending_users ? 'warning' : '');
        setCard('pending_requests', s.pending_requests, s.pending_requests ? 'warning' : '');
    }).fail(showError);

    api('GET', '/admin/warehouse/summary').done(function (s) {
        setCard('units', s.units.toLocaleString('en-IN'));
        setCard('value', formatMoney(s.value));
        setCard('low', s.low, s.low ? 'warning' : '');
        setCard('out', s.out, s.out ? 'danger' : '');
    }).fail(showError);
}

function loadCategoryChart() {
    api('GET', '/admin/reports/charts/stock-by-category').done(function (d) {
        const empty = !d.labels.length || (d.warehouse.concat(d.stores).every(function (v) { return v === 0; }));
        setEmpty('cat', empty);
        if (empty) return;

        drawChart('cat', {
            type: 'bar',
            data: {
                labels: d.labels,
                datasets: [
                    { label: 'Warehouse', data: d.warehouse, backgroundColor: '#0d6efd' },
                    { label: 'In stores', data: d.stores, backgroundColor: '#20c997' }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } }
            }
        });
    }).fail(showError);
}

function loadAllocChart() {
    api('GET', '/admin/reports/charts/allocations', { days: $('#allocDays').val() }).done(function (d) {
        const empty = d.units.every(function (v) { return v === 0; });
        setEmpty('alloc', empty);
        if (empty) return;

        drawChart('alloc', {
            type: 'line',
            data: {
                labels: d.labels.map(dayLabel),
                datasets: [
                    { label: 'Units allocated', data: d.units, borderColor: '#0d6efd', backgroundColor: 'rgba(13,110,253,.12)',
                      fill: true, tension: 0.3, yAxisID: 'y' },
                    { label: 'Allocations', data: d.allocations, borderColor: '#fd7e14', tension: 0.3, yAxisID: 'y1' }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                scales: {
                    y:  { beginAtZero: true, title: { display: true, text: 'Units' } },
                    y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false },
                          ticks: { precision: 0 }, title: { display: true, text: 'Allocations' } }
                }
            }
        });
    }).fail(showError);
}

function loadTopChart() {
    api('GET', '/admin/reports/charts/top-products', { days: $('#topDays').val(), metric: $('#topMetric').val() }).done(function (d) {
        setEmpty('top', !d.labels.length);
        if (!d.labels.length) return;

        drawChart('top', {
            type: 'bar',
            data: { labels: d.labels, datasets: [{ label: 'Units', data: d.units, backgroundColor: '#6f42c1' }] },
            options: {
                indexAxis: 'y', responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true } }
            }
        });
    }).fail(showError);
}

function alertItem(title, sub, qty, unit, reorder) {
    const cls = qty === 0 ? 'danger' : 'warning text-dark';
    return '<li class="list-group-item d-flex justify-content-between align-items-center">' +
        '<div>' + esc(title) + (sub ? '<div class="small text-muted">' + esc(sub) + '</div>' : '') + '</div>' +
        '<div class="text-end"><span class="badge bg-' + cls + '">' + qty + ' ' + esc(unit) + '</span>' +
        '<div class="small text-muted">reorder at ' + reorder + '</div></div></li>';
}

function loadAlerts() {
    api('GET', '/admin/reports/alerts').done(function (d) {
        $('#whTotal').text(d.warehouse_total);
        $('#stTotal').text(d.stores_total);

        $('#whAlerts').html(d.warehouse.length
            ? d.warehouse.map(function (i) { return alertItem(i.name, '', i.quantity, i.unit, i.reorder_level); }).join('')
            : '<li class="list-group-item text-muted">Nothing to worry about.</li>');

        $('#stAlerts').html(d.stores.length
            ? d.stores.map(function (i) { return alertItem(i.product, i.store, i.quantity, i.unit, i.reorder_level); }).join('')
            : '<li class="list-group-item text-muted">All stores are fine.</li>');
    }).fail(showError);
}

function loadAll() {
    loadCards();
    loadCategoryChart();
    loadAllocChart();
    loadTopChart();
    loadAlerts();
    $('#updatedAt').text('Updated at ' + new Date().toLocaleTimeString());
}

Auth.guard('admin', function () {
    loadAll();

    $('#refreshBtn').on('click', loadAll);
    $('#allocDays').on('change', loadAllocChart);
    $('#topDays, #topMetric').on('change', loadTopChart);
});
</script>
@endpush