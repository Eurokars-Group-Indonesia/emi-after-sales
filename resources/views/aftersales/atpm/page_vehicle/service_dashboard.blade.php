@extends('aftersales.atpm.layouts.app')

@section('title', 'Dashboard Vehicle Service')

@section('navtop')
    {{ view('aftersales.atpm.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.atpm.layouts.sidebar') }}
@endsection

@section('content')
<div class="content afsel-ui">
    <div class="page-header flex-wrap gap-2">
        <div class="page-title">Dashboard Vehicle Service</div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('aftersales.atpm.home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">Vehicle</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">Vehicle Service</a></li>
                <li class="breadcrumb-item active" aria-current="page">Dashboard</li>
            </ol>
        </nav>
    </div>

    <div class="card mb-3 sd-filter-card">
        <form id="form-search" class="afsel-toolbar" autocomplete="off" role="search" aria-label="Filter dashboard service" novalidate>
            <div class="sd-daterange" role="group" aria-label="Tanggal service">
                <span class="sd-field-label"><i class="bi bi-calendar3" aria-hidden="true"></i> Tgl service</span>
                <input type="date" id="search-from" class="form-control form-control-sm" value="{{ $defaultFrom }}" required aria-label="Tanggal service dari">
                <span class="sd-sep">s/d</span>
                <input type="date" id="search-to" class="form-control form-control-sm" value="{{ $defaultTo }}" required aria-label="Tanggal service sampai">
            </div>
            <div class="sd-dealer" role="group" aria-label="Dealer">
                <span class="sd-field-label"><i class="bi bi-buildings" aria-hidden="true"></i> Dealer</span>
                <select id="search-dealer" multiple data-afsel-multi data-placeholder="Semua dealer" data-unit="dealer" aria-label="Pilih dealer (bisa lebih dari satu)">
                    @foreach ($dealers as $d)
                        <option value="{{ $d->kd_dealer }}" data-label="{{ $d->nm_dealer ?: $d->kd_dealer }}"
                                data-code="{{ $d->kd_dealer }}{{ $d->is_active ? '' : ' · non-aktif' }}">{{ $d->nm_dealer }} ({{ $d->kd_dealer }})</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-fi btn-fi-primary btn-fi-sm" id="btn-search">
                <i class="bi bi-search" aria-hidden="true"></i> Search
            </button>
            <button type="button" id="btn-reset" class="btn-fi btn-fi-secondary btn-fi-sm" title="Kembali ke 1 bulan terakhir" aria-label="Kembali ke 1 bulan terakhir">
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            </button>
        </form>
    </div>

    <div class="afsel-stats">
        <div class="afsel-stat">
            <span class="afsel-stat-num" id="stat-total">-</span>
            <span class="afsel-stat-label">Total service diupload</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num" id="stat-dealer">-</span>
            <span class="afsel-stat-label">Dealer yang upload</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num sd-stat-sm" id="stat-top">-</span>
            <span class="afsel-stat-label">Dealer terbanyak</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num sd-stat-sm" id="stat-range">-</span>
            <span class="afsel-stat-label">Rentang tanggal service</span>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span class="afsel-section-title me-auto">Total Service per Dealer</span>
            <span class="afsel-muted small"><i class="bi bi-hand-index" aria-hidden="true"></i> Klik bar untuk melihat detail</span>
        </div>
        <div class="card-body">
            <div class="sd-state" id="chart-state" role="status" aria-live="polite">
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Memuat data ...
            </div>
            <div class="sd-chart-wrap d-none" id="chart-wrap">
                <canvas id="chart-dealer" role="img" aria-label="Diagram batang total service per dealer"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="modal fade afsel-ui" id="modal-detail" tabindex="-1" aria-labelledby="modal-detail-title">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <div class="afsel-eyebrow" id="modal-detail-sub">Detail Service</div>
                    <h6 class="modal-title" id="modal-detail-title">Detail Service</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-2 mb-3" id="detail-types" role="group" aria-label="Filter kode service"></div>
                <table id="table-detail" class="table table-hover nowrap" style="width:100%">
                    <thead>
                        <tr>
                            <th>Tgl Service</th>
                            <th>Kode Service</th>
                            <th>No. Polisi</th>
                            <th>VIN</th>
                            <th>Model</th>
                            <th>Customer</th>
                            <th>Request Pelanggan</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    .afsel-ui .sd-daterange { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .afsel-ui .sd-daterange input { width: auto; }
    .afsel-ui .sd-field-label { font-size: 12px; font-weight: 600; color: var(--mz-muted); white-space: nowrap; }
    .afsel-ui .sd-sep { font-size: 12px; color: var(--mz-muted); }
    .afsel-ui .afsel-toolbar { flex-wrap: wrap; gap: 8px; }
    .afsel-ui .sd-filter-card { overflow: visible; position: relative; z-index: 5; }   /* daftar dealer melayang keluar card */
    .afsel-ui .sd-dealer { display: flex; align-items: center; gap: 6px; flex: 0 1 300px; min-width: 220px; }
    .afsel-ui .sd-dealer .afsel-ms { flex: 1; min-width: 0; }
    @media (max-width: 575.98px) { .afsel-ui .sd-dealer { flex: 1 1 100%; } }
    .afsel-ui .sd-stat-sm { font-size: 16px; }
    .afsel-ui .sd-chart-wrap { position: relative; width: 100%; }
    .afsel-ui .sd-state { display: flex; align-items: center; justify-content: center; gap: 8px; min-height: 220px; color: var(--mz-muted); font-size: 14px; text-align: center; }
    .afsel-ui .sd-chip { border: 1px solid var(--mz-line); background: #fff; color: var(--mz-ink); border-radius: 999px; padding: 3px 12px; font-size: 12px; font-weight: 600; cursor: pointer; }
    .afsel-ui .sd-chip .sd-chip-n { color: var(--mz-muted); font-weight: 500; margin-left: 4px; }
    .afsel-ui .sd-chip.active { background: var(--mz-ink); border-color: var(--mz-ink); color: #fff; }
    .afsel-ui .sd-chip.active .sd-chip-n { color: var(--mz-silver); }
    .afsel-ui .sd-chip:focus-visible { outline: 2px solid var(--mz-red); outline-offset: 2px; }
    #table-detail td { font-size: 12.5px; }
    .sd-req { max-width: 280px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
</style>

@include('aftersales.atpm.components.searchable-multiselect')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    $(function () {
        const urls = {
            chart: '{{ route('aftersales.atpm.vehicle_service_dashboard.chart') }}',
            detail: '{{ route('aftersales.atpm.vehicle_service_dashboard.detail') }}',
            summary: '{{ route('aftersales.atpm.vehicle_service_dashboard.summary') }}',
        };
        const defaults = { from: '{{ $defaultFrom }}', to: '{{ $defaultTo }}' };
        const css = name => getComputedStyle(document.body).getPropertyValue(name).trim();
        const esc = s => $('<div>').text(s ?? '').html();
        const num = n => Number(n || 0).toLocaleString('id-ID');
        const fmtDate = d => d ? d.split('-').reverse().join('-') : '-';
        const dealerLabel = d => (d.nm_dealer ? `${d.nm_dealer} (${d.kd_dealer})` : d.kd_dealer);
        const short = (s, n = 38) => s.length > n ? s.slice(0, n - 1) + '…' : s;
        // Label sumbu Y ringkas: "155 · Mazda Simprug" (nama PT di dalam kurung dibuang; nama lengkap di tooltip & modal)
        const axisLabel = d => short(d.nm_dealer ? `${d.kd_dealer} · ${d.nm_dealer.replace(/\s*\(.*\)\s*$/, '')}` : d.kd_dealer, 32);

        const $from = $('#search-from'), $to = $('#search-to');
        const dealerSelect = afselMultiSelect(document.getElementById('search-dealer'));
        let current = { dealers: [], from: defaults.from, to: defaults.to };
        let chart = null;

        // ---------- Diagram ----------
        function setState(html) {
            $('#chart-state').html(html).toggleClass('d-none', html === null);
            $('#chart-wrap').toggleClass('d-none', html !== null);
        }

        // Angka total di ujung setiap bar
        const valueLabels = {
            id: 'valueLabels',
            afterDatasetsDraw(c) {
                const { ctx } = c;
                ctx.save();
                ctx.font = '600 11px system-ui, sans-serif';
                ctx.fillStyle = css('--mz-ink') || '#1b2027';
                ctx.textBaseline = 'middle';
                c.getDatasetMeta(0).data.forEach((bar, i) => {
                    ctx.fillText(num(c.data.datasets[0].data[i]), bar.x + 6, bar.y);
                });
                ctx.restore();
            },
        };

        function render(data) {
            current = { dealers: data.dealers, from: data.from, to: data.to };
            const dealers = data.dealers;

            $('#stat-total').text(num(data.total));
            const uploaded = dealers.filter(d => d.total > 0).length;
            $('#stat-dealer').text(dealerSelect.values().length ? `${num(uploaded)} / ${num(dealers.length)}` : num(uploaded));
            $('#stat-top').text(dealers.length ? `${axisLabel(dealers[0])} (${num(dealers[0].total)})` : '-')
                .attr('title', dealers.length ? dealerLabel(dealers[0]) : '');
            $('#stat-range').text(`${fmtDate(data.from)} s/d ${fmtDate(data.to)}`);

            if (!dealers.length) {
                if (chart) { chart.destroy(); chart = null; }
                setState('<i class="bi bi-inbox" aria-hidden="true"></i> Belum ada dealer yang upload data service di rentang tanggal ini.');
                return;
            }
            if (!data.total) {
                if (chart) { chart.destroy(); chart = null; }
                setState('<i class="bi bi-inbox" aria-hidden="true"></i> Dealer yang dipilih belum upload data service di rentang tanggal ini.');
                return;
            }
            setState(null);

            // Tinggi menyesuaikan jumlah dealer supaya label sumbu Y tidak bertumpuk
            $('#chart-wrap').css('height', Math.max(260, dealers.length * 28 + 60) + 'px');

            const red = css('--mz-red') || '#a6192e', redBright = css('--mz-red-bright') || '#d42a45';
            const config = {
                type: 'bar',
                data: {
                    labels: dealers.map(axisLabel),
                    datasets: [{
                        label: 'Total service',
                        data: dealers.map(d => d.total),
                        backgroundColor: red,
                        hoverBackgroundColor: redBright,
                        borderRadius: 4,
                        maxBarThickness: 22,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: 300 },
                    layout: { padding: { right: 56 } },
                    scales: {
                        x: {
                            beginAtZero: true,
                            title: { display: true, text: 'Total service diupload' },
                            ticks: { precision: 0, callback: v => num(v) },
                            grid: { color: css('--mz-line-soft') || '#eef0f2' },
                        },
                        y: {
                            title: { display: true, text: 'Dealer' },
                            ticks: { autoSkip: false, font: { size: 11 } },
                            grid: { display: false },
                        },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: items => dealerLabel(current.dealers[items[0].dataIndex]),
                                label: item => `Total service: ${num(item.raw)}`,
                                footer: () => 'Klik untuk detail',
                            },
                        },
                    },
                    onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                    onClick: (e, els) => { if (els.length && current.dealers[els[0].index].total > 0) openDetail(current.dealers[els[0].index]); },
                },
                plugins: [valueLabels],
            };

            if (chart) chart.destroy();
            chart = new Chart(document.getElementById('chart-dealer'), config);
        }

        function load() {
            if (!$from.val() || !$to.val()) {
                Swal.fire({ icon: 'warning', title: 'Tanggal belum lengkap', text: 'Isi tanggal mulai dan tanggal akhir.' });
                return;
            }
            if ($from.val() > $to.val()) {
                Swal.fire({ icon: 'warning', title: 'Rentang tidak valid', text: 'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.' });
                return;
            }

            const $btn = $('#btn-search').prop('disabled', true);
            setState('<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Memuat data ...');
            axios.get(urls.chart, { params: { date_from: $from.val(), date_to: $to.val(), dealers: dealerSelect.values() } })
                .then(res => render(res.data))
                .catch(err => setState(`<span class="text-danger"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> ${esc(err.response?.data?.message || 'Gagal memuat data dashboard.')}</span>`))
                .finally(() => $btn.prop('disabled', false));
        }

        $from.add($to).on('change', function () {
            $to.attr('min', $from.val() || null);
            $from.attr('max', $to.val() || null);
        }).trigger('change');
        $('#form-search').on('submit', e => { e.preventDefault(); load(); });
        $('#btn-reset').on('click', () => {
            $from.val(defaults.from); $to.val(defaults.to).trigger('change');
            dealerSelect.setValues([]);
            load();
        });
        load();

        // ---------- Modal detail ----------
        const modalEl = document.getElementById('modal-detail');
        const modal = new bootstrap.Modal(modalEl);
        let detail = { dealer: null, type: '', types: [] };

        const table = $('#table-detail').DataTable({
            processing: true,
            serverSide: true,
            deferLoading: 0,
            pageLength: 10,
            order: [[0, 'desc']],
            scrollX: true,
            autoWidth: false,
            ajax: {
                url: urls.detail,
                data: d => Object.assign(d, {
                    dealer: detail.dealer?.kd_dealer,
                    service_type: detail.type,
                    date_from: current.from,
                    date_to: current.to,
                }),
            },
            columns: [
                { data: 'tanggal_faktur', name: 'k.tanggal_faktur', searchable: false, render: (v, t, r) => esc(r.tanggal_display || '-') },
                { data: 'service_type', name: 'k.service_type', render: v => esc(v || '-') },
                { data: 'nomor_polisi', name: 'c.nomor_polisi', render: v => esc(v || '-') },
                { data: 'no_vin', name: 'c.no_vin', render: v => v ? `<code>${esc(v)}</code>` : '-' },
                { data: 'nm_model', name: 'm.nm_model', render: (v, t, r) => esc(v || r.fk_model || '-') },
                { data: 'nama_customer', name: 'c.nama_customer', render: v => esc(v || '-') },
                { data: 'customer_request', name: 'k.customer_request', render: v => `<div class="sd-req" title="${esc(v)}">${esc(v || '-')}</div>` },
            ],
            language: { search: 'Cari:', zeroRecords: 'Data tidak ditemukan', emptyTable: 'Tidak ada data service', processing: 'Memuat ...',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ service', infoEmpty: '0 service', infoFiltered: '(disaring dari _MAX_)',
                lengthMenu: '_MENU_ per halaman', paginate: { previous: '‹', next: '›' } },
        });

        function renderTypes() {
            const d = detail.dealer;
            const chips = [{ type: '', label: 'Semua', total: d.total }].concat(detail.types.map(t => ({ type: t.type, label: t.type, total: t.total })));
            $('#detail-types').html(chips.map(c =>
                `<button type="button" class="sd-chip ${c.type === detail.type ? 'active' : ''}" data-type="${esc(c.type)}" aria-pressed="${c.type === detail.type}">${esc(c.label)}<span class="sd-chip-n">${num(c.total)}</span></button>`
            ).join(''));
        }

        $('#detail-types').on('click', '.sd-chip', function () {
            detail.type = String($(this).data('type') ?? '');
            renderTypes();
            table.ajax.reload();
        });

        function openDetail(dealer) {
            detail = { dealer, type: '', types: [] };
            $('#modal-detail-title').text(`${dealerLabel(dealer)} — ${num(dealer.total)} service`);
            $('#modal-detail-sub').text(`Detail Service · ${fmtDate(current.from)} s/d ${fmtDate(current.to)}`);
            renderTypes();
            table.search('').order([[0, 'desc']]).ajax.reload();
            modal.show();

            const params = { dealer: dealer.kd_dealer, date_from: current.from, date_to: current.to };
            axios.get(urls.summary, { params }).then(res => {
                if (detail.dealer !== dealer) return;   // modal sudah dibuka untuk dealer lain
                detail.types = res.data.types || [];
                renderTypes();
            }).catch(() => {});
        }
        modalEl.addEventListener('shown.bs.modal', () => table.columns.adjust());
    });
</script>
@endsection
