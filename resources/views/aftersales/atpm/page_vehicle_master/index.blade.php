@extends('aftersales.atpm.layouts.app')

{{--
    Administration > Vehicle > Model / Type / Color (read only).
    Dari AfselVehicleMasterController: $key, $title, $table, $rows, $columns, $filters, $stats, $lastSync.
--}}

@section('title', $title)

@section('navtop')
    {{ view('aftersales.atpm.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.atpm.layouts.sidebar') }}
@endsection

@section('content')
<div class="content afsel-ui vm">
    <div class="page-header flex-wrap gap-2">
        <div>
            <div class="page-title">{{ $title }}</div>
            <div class="afsel-sub">Data master <code>{{ $table }}</code> hasil sync WRS Sales (hanya lihat)</div>
        </div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('aftersales.atpm.home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">Administration</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">Vehicle</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $title }}</li>
            </ol>
        </nav>
    </div>

    <div class="afsel-stats">
        <div class="afsel-stat"><span class="afsel-stat-num">{{ number_format($stats['total'], 0, ',', '.') }}</span><span class="afsel-stat-label">Total {{ strtolower($title) }}</span></div>
        <div class="afsel-stat"><span class="afsel-stat-num">{{ number_format($stats['active'], 0, ',', '.') }}</span><span class="afsel-stat-label">Aktif di WRS Sales</span></div>
        <div class="afsel-stat"><span class="afsel-stat-num">{{ number_format($stats['aftersales'], 0, ',', '.') }}</span><span class="afsel-stat-label">Dipakai After Sales</span></div>
    </div>

    <div class="card">
        <div class="afsel-toolbar">
            <input type="search" id="vm-search" class="form-control form-control-sm afsel-grow" placeholder="Cari {{ strtolower($title) }}..." aria-label="Cari {{ strtolower($title) }}">
            @foreach ($filters as $i => $filter)
                <select class="form-select form-select-sm vm-filter" data-column="{{ $filter['column'] }}" aria-label="{{ $filter['label'] }}">
                    <option value="">{{ $filter['label'] }}</option>
                    @foreach ($filter['options'] as $opt)
                        <option value="{{ $opt }}">{{ $opt }}</option>
                    @endforeach
                </select>
            @endforeach
            <select class="form-select form-select-sm vm-filter" data-column="is_wrs" aria-label="Filter status WRS">
                <option value="">Semua status WRS</option>
                <option value="1">Aktif</option>
                <option value="0">Nonaktif</option>
            </select>
            <button type="button" id="vm-reset" class="btn-fi btn-fi-secondary btn-fi-sm">Reset</button>
            <div class="afsel-push d-flex align-items-center gap-2" id="vm-buttons"></div>
        </div>
        <div class="card-body">
            <table id="vm-table" class="table table-hover w-100"></table>
        </div>
        <div class="vm-foot">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            Data diperbarui otomatis oleh <strong>Sync Inventory</strong> (WRS Sales){{ $lastSync ? ', terakhir ' . $lastSync : '' }}.
            Perubahan data dilakukan di WRS Sales.
        </div>
    </div>
</div>

<style>
    .vm .vm-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; padding: 10px 16px; font-size: 12px; color: var(--mz-muted); border-top: 1px solid var(--mz-line-soft); }
    .vm .vm-yes { color: var(--mz-ok); font-weight: 600; }
    .vm .vm-no { color: var(--mz-off); }
    .vm td.vm-num { font-variant-numeric: tabular-nums; }
    /* Ringkas: satu baris per data, tabel bisa digeser ke samping */
    .vm #vm-table td, .vm .dataTables_scrollHead th { white-space: nowrap; }
    .vm #vm-table td { padding-top: 7px; padding-bottom: 7px; }
    .vm .dt-buttons .btn { padding: 3px 10px; font-size: 12px; border-radius: 6px !important; }
    .vm .dataTables_wrapper .dataTables_filter { display: none; } /* pencarian memakai kotak di toolbar */
</style>

<script>
    $(function () {
        const ROWS    = @json($rows);
        const COLUMNS = @json($columns);
        const TITLE   = @json($title);
        const esc = s => $('<div>').text(s ?? '').html();
        const dash = '<span class="afsel-muted">-</span>';

        const renderers = {
            code:   v => v ? `<code>${esc(v)}</code>` : dash,
            strong: v => v ? `<span class="fw-semibold">${esc(v)}</span>` : dash,
            number: v => Number(v || 0).toLocaleString('id-ID'),
            money:  v => v === null || v === '' ? dash : 'Rp ' + Number(v).toLocaleString('id-ID', { maximumFractionDigits: 0 }),
            active: v => v ? '<span class="afsel-status is-on">Aktif</span>' : '<span class="afsel-status is-off">Nonaktif</span>',
            yesno:  v => v ? '<span class="vm-yes"><i class="bi bi-check-circle-fill"></i> Ya</span>' : '<span class="vm-no">Tidak</span>',
        };

        const table = $('#vm-table').DataTable({
            data: ROWS,
            columns: [{ data: null, title: 'No', orderable: false, searchable: false, className: 'text-center', width: '40px', render: () => '' }]
                .concat(COLUMNS.map(c => ({
                    data: c.data,
                    title: c.title,
                    visible: c.visible !== false,
                    className: [c.class || '', ['number', 'money'].includes(c.type) ? 'vm-num' : ''].join(' ').trim(),
                    defaultContent: '',
                    render: (v, kind) => {
                        // Sort, filter & export memakai nilai asli; tampilan memakai format
                        if (kind === 'sort' || kind === 'type') return v ?? '';
                        if (kind === 'filter') return c.type === 'active' ? (v ? 'aktif' : 'nonaktif') : (v ?? '');
                        if (kind === 'export') return c.type === 'active' ? (v ? 'Aktif' : 'Nonaktif') : c.type === 'yesno' ? (v ? 'Ya' : 'Tidak') : (v ?? '');
                        return renderers[c.type] ? renderers[c.type](v) : (v === null || v === '' ? dash : esc(v));
                    },
                }))),
            order: [[2, 'asc']],
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            autoWidth: false,
            scrollX: true,
            dom: 'rt<"d-flex flex-wrap align-items-center gap-3 mt-3"l i<"ms-auto"p>>',
            buttons: {
                dom: { button: { className: 'btn btn-sm' } },
                buttons: [
                    // Semua kolom kecuali No, termasuk kolom tersembunyi (mis. TPT & SUT di Type)
                    { extend: 'excel', text: '<i class="bi bi-file-earmark-excel"></i> Excel', className: 'btn-outline-success', title: TITLE,
                      exportOptions: { columns: ':not(:first-child)', orthogonal: 'export' } },
                ],
            },
            language: {
                lengthMenu: '_MENU_ per halaman',
                info: '_START_–_END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                infoFiltered: '(difilter dari _MAX_)',
                zeroRecords: 'Data tidak ditemukan',
                emptyTable: 'Belum ada data. Jalankan Sync Inventory di Utility > Monitoring Sync WRS Sales.',
                paginate: { previous: '‹', next: '›' },
            },
        });

        // Tombol Excel di toolbar
        table.buttons().container().appendTo('#vm-buttons');

        // Samakan lebar header (scrollX) dengan isi setelah tergambar / saat ukuran layar berubah
        requestAnimationFrame(() => table.columns.adjust());
        window.addEventListener('resize', () => table.columns.adjust());

        // Nomor urut mengikuti urutan & filter yang tampil
        table.on('draw.dt', () => {
            const start = table.page.info().start;
            table.column(0, { page: 'current' }).nodes().each((cell, i) => { cell.textContent = start + i + 1; });
        }).draw();

        let timer;
        $('#vm-search').on('input', function () { clearTimeout(timer); timer = setTimeout(() => table.search(this.value).draw(), 250); });

        // Filter dropdown: cocok persis dengan nilai kolom
        const colIndex = name => 1 + COLUMNS.findIndex(c => c.data === name);
        $('.vm-filter').on('change', function () {
            const col = this.dataset.column;
            let val = this.value;
            if (col === 'is_wrs' && val !== '') val = val === '1' ? 'aktif' : 'nonaktif';
            table.column(colIndex(col)).search(val ? '^' + $.fn.dataTable.util.escapeRegex(val) + '$' : '', true, false).draw();
        });

        $('#vm-reset').on('click', () => {
            $('#vm-search').val('');
            $('.vm-filter').val('');
            table.search('').columns().search('').draw();
        });
    });
</script>
@endsection
