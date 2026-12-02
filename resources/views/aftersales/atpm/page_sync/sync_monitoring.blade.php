@extends('aftersales.atpm.layouts.app')

@section('title', 'Sync Monitoring')

@section('navtop')
    {{ view('aftersales.atpm.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.atpm.layouts.sidebar') }}
@endsection

@php
    $last        = $summary['last'];
    $lastSuccess = $summary['lastSuccess'];
    $last7       = $summary['last7'];
@endphp

@section('content')
<div class="content afsel-ui">
    <div class="page-header flex-wrap gap-2">
        <div class="page-title">Sync Monitoring</div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('aftersales.atpm.home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">Administration</a></li>
                <li class="breadcrumb-item active" aria-current="page">Sync Monitoring</li>
            </ol>
        </nav>
    </div>

    <div class="afsel-stats">
        <div class="afsel-stat">
            <span class="afsel-stat-num">{{ number_format($summary['total'], 0, ',', '.') }}</span>
            <span class="afsel-stat-label">Total riwayat</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num">{!! $last ? '<span class="sw-badge sw-' . strtolower(e($last->status)) . '">' . e($last->status) . '</span>' : '-' !!}</span>
            <span class="afsel-stat-label">Status terakhir{{ $last ? ' · ' . $last->job_name : '' }}</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num sw-stat-sm">{{ $lastSuccess?->end_time ? \Carbon\Carbon::parse($lastSuccess->end_time)->format('d-m-Y H:i') : '-' }}</span>
            <span class="afsel-stat-label">Sukses terakhir</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num">{{ $summary['running'] }}</span>
            <span class="afsel-stat-label">Sedang berjalan</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num sw-stat-sm">
                <span class="text-success">{{ (int) ($last7['SUCCESS'] ?? 0) }}</span> /
                <span class="sw-text-fail">{{ (int) ($last7['FAILED'] ?? 0) }}</span>
            </span>
            <span class="afsel-stat-label">7 hari: sukses / gagal</span>
        </div>
    </div>

    <div class="card">
        <div class="afsel-toolbar">
            <span class="afsel-section-title me-auto">Riwayat Eksekusi</span>
            <label class="visually-hidden" for="filter-job">Filter job</label>
            <select id="filter-job" class="form-select form-select-sm" style="width:auto">
                <option value="">Semua job</option>
                @foreach ($jobs as $job)
                    <option value="{{ $job }}">{{ $job }}</option>
                @endforeach
            </select>
            <div class="d-flex align-items-center gap-1">
                <label class="small afsel-muted text-nowrap" for="filter-date-from">Tanggal mulai</label>
                <input type="date" id="filter-date-from" class="form-control form-control-sm" style="width:auto" aria-label="Tanggal mulai dari">
                <span class="small afsel-muted">s/d</span>
                <input type="date" id="filter-date-to" class="form-control form-control-sm" style="width:auto" aria-label="Tanggal mulai sampai">
                <button type="button" class="btn btn-sm btn-link px-1" id="filter-date-reset" title="Reset tanggal" aria-label="Reset tanggal"><i class="bi bi-x-circle"></i></button>
            </div>
            <label class="visually-hidden" for="filter-status">Filter status</label>
            <select id="filter-status" class="form-select form-select-sm" style="width:auto">
                <option value="">Semua status</option>
                @foreach (['SUCCESS', 'FAILED', 'RUNNING'] as $s)
                    <option value="{{ $s }}">{{ $s }}</option>
                @endforeach
            </select>
        </div>
        <div class="card-body">
            <table id="table-log" class="table table-hover nowrap" style="width:100%">
                <thead>
                    <tr>
                        <th style="width:60px">ID</th>
                        <th>Job</th>
                        <th>Status</th>
                        <th class="sw-col-dt">Mulai</th>
                        <th class="sw-col-dt">Selesai</th>
                        <th>Durasi</th>
                        <th>Pesan</th>
                    </tr>
                </thead>
            </table>
            <div class="form-text mt-2">
                <i class="bi bi-info-circle"></i>
                Klik baris untuk melihat pesan lengkap. Status <strong>RUNNING</strong> = job masih berjalan / belum melapor selesai.
            </div>
        </div>
    </div>
</div>

<div class="modal fade afsel-ui" id="modal-detail" tabindex="-1" aria-labelledby="modal-detail-title">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <div class="afsel-eyebrow">Sync Monitoring</div>
                    <h6 class="modal-title" id="modal-detail-title">Detail Sync</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="detail-body"></div>
        </div>
    </div>
</div>

<style>
    .afsel-ui .sw-badge { display: inline-block; font-size: 11px; font-weight: 700; letter-spacing: .04em; padding: 2px 9px; border-radius: 999px; background: #eef0f3; color: #4b535c; }
    .afsel-ui .sw-badge.sw-success { background: var(--mz-ok-tint); color: var(--mz-ok); }
    .afsel-ui .sw-badge.sw-failed { background: var(--mz-red-tint); color: var(--mz-red); }
    .afsel-ui .sw-badge.sw-running { background: #e6f0ff; color: #1f5fbf; }
    .afsel-ui .sw-stat-sm { font-size: 16px; }
    .afsel-ui .sw-text-fail { color: var(--mz-red); }
    .afsel-ui .afsel-toolbar { flex-wrap: wrap; gap: 8px; }
    .afsel-ui .sw-message { white-space: pre-wrap; word-break: break-word; font-size: 12px; background: var(--mz-bg-soft); border-radius: 6px; padding: 8px 10px; max-height: 50vh; overflow: auto; }
    #table-log tbody tr { cursor: pointer; }
    #table-log td { font-size: 12.5px; }
    #table-log th, #table-log td { white-space: nowrap; }
    .sw-col-dt { min-width: 150px; }
    .sw-msg { max-width: 360px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
</style>

<script>
    $(function () {
        const esc = s => $('<div>').text(s ?? '').html();
        const badge = s => s ? `<span class="sw-badge sw-${esc(String(s).toLowerCase())}">${esc(s)}</span>` : '-';

        const table = $('#table-log').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 10,
            order: [[3, 'desc']],
            scrollX: true,
            autoWidth: false,
            ajax: { url: '{{ route('aftersales.atpm.utility.sync_logs_datatable') }}', data: d => Object.assign(d, {
                job_name: $('#filter-job').val(),
                status: $('#filter-status').val(),
                date_from: $('#filter-date-from').val(),
                date_to: $('#filter-date-to').val(),
            }) },
            columns: [
                { data: 'id', name: 'id', width: '60px' },
                { data: 'job_name', name: 'job_name', render: v => `<strong>${esc(v)}</strong>` },
                { data: 'status', name: 'status', render: v => badge(v) },
                { data: 'start_time', name: 'start_time', className: 'sw-col-dt', searchable: false },
                { data: 'end_time', name: 'end_time', className: 'sw-col-dt', searchable: false },
                { data: 'duration', name: 'duration', orderable: false, searchable: false },
                { data: 'message', name: 'message', orderable: false, render: v => `<div class="sw-msg" title="${esc(v)}">${esc(v || '-')}</div>` },
            ],
            language: { search: 'Cari:', zeroRecords: 'Data tidak ditemukan', emptyTable: 'Belum ada riwayat sync', processing: 'Memuat ...' },
        });

        $('#filter-job, #filter-status').on('change', () => table.ajax.reload());
        $('#filter-date-from, #filter-date-to').on('change', function () {
            const from = $('#filter-date-from').val(), to = $('#filter-date-to').val();
            $('#filter-date-to').attr('min', from || null);
            $('#filter-date-from').attr('max', to || null);
            if (from && to && to < from) $(this).is('#filter-date-from') ? $('#filter-date-to').val(from) : $('#filter-date-from').val(to);
            table.ajax.reload();
        });
        $('#filter-date-reset').on('click', () => {
            $('#filter-date-from, #filter-date-to').val('').removeAttr('min max');
            table.ajax.reload();
        });

        // ---------- Detail ----------
        const modal = new bootstrap.Modal(document.getElementById('modal-detail'));
        $('#table-log tbody').on('click', 'tr', function () {
            const row = table.row(this).data();
            if (!row) return;
            $('#modal-detail-title').text(`Detail Sync #${row.id}`);
            $('#detail-body').html(`
                <div class="d-flex flex-wrap gap-3 mb-3 small">
                    <div>Job: <strong>${esc(row.job_name)}</strong></div>
                    <div>Status: ${badge(row.status)}</div>
                    <div>Mulai: <strong>${esc(row.start_time)}</strong></div>
                    <div>Selesai: <strong>${esc(row.end_time)}</strong></div>
                    <div>Durasi: <strong>${esc(row.duration)}</strong></div>
                </div>
                ${row.message ? `<div class="sw-message">${esc(row.message)}</div>` : '<div class="afsel-muted small">Tidak ada pesan.</div>'}
            `);
            modal.show();
        });
    });
</script>
@endsection
