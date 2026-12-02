@extends('aftersales.atpm.layouts.app')

@section('title', $cfg['label'])

@section('navtop')
    {{ view('aftersales.atpm.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.atpm.layouts.sidebar') }}
@endsection

@php
    $last        = $summary['last'];
    $lastSuccess = $summary['lastSuccess'];
    $active      = $summary['active'];
@endphp

@section('content')
<div class="content afsel-ui">
    <div class="page-header flex-wrap gap-2">
        <div class="page-title">{{ $cfg['label'] }}</div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('aftersales.atpm.home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">System Setup</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">Monitoring Sync</a></li>
                <li class="breadcrumb-item active" aria-current="page">Sync Initial After Sales</li>
            </ol>
        </nav>
    </div>

    <div class="afsel-stats">
        <div class="afsel-stat">
            <span class="afsel-stat-num" id="stat-last-status">{!! $last ? '<span class="sw-badge sw-' . strtolower($last->status) . '">' . e($last->status) . '</span>' : '-' !!}</span>
            <span class="afsel-stat-label">Status terakhir</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num sw-stat-sm" id="stat-last-success">{{ $lastSuccess?->finished_at ? \Carbon\Carbon::parse($lastSuccess->finished_at)->format('d-m-Y H:i') : '-' }}</span>
            <span class="afsel-stat-label">Sukses terakhir</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num sw-stat-sm">{{ count($steps) }} tabel</span>
            <span class="afsel-stat-label">Truncate + insert</span>
        </div>
        <div class="afsel-stat">
            <span class="afsel-stat-num sw-stat-sm">Manual</span>
            <span class="afsel-stat-label">Tanpa jadwal otomatis</span>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="{{ $canRun ? 'col-xl-8' : 'col-12' }}">
            <div class="card h-100">
                <div class="card-header"><span class="afsel-section-title">Tabel yang Di-sync</span></div>
                <div class="card-body">
                    <dl class="sw-dl">
                        <dt>Sumber (WRS After Sales, PostgreSQL)</dt>
                        <dd>
                            <strong>{{ $source['name'] }}</strong>
                            @if ($source['host'])
                                — {{ $source['host'] }} / {{ $source['database'] }}
                            @else
                                <span class="sw-text-fail small ms-1">Host belum diatur (.env DB_WRSAFTERSALES_*)</span>
                            @endif
                        </dd>
                        <dt>Tujuan (WRS Connect, MySQL)</dt>
                        <dd class="mb-0"><strong>{{ $targetDb }}</strong></dd>
                    </dl>
                    <div class="table-responsive">
                        <table class="table table-sm sw-steps mb-0">
                            <thead>
                                <tr>
                                    <th style="width:36px">#</th>
                                    <th>Sumber</th>
                                    <th>Tujuan</th>
                                    <th class="text-end">Baris di WRS Connect</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($steps as $i => $s)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>
                                            <code>{{ $s['source'] }}</code>
                                            @if ($s['filter'])
                                                <div class="afsel-muted small">hanya {{ $s['filter'] }}</div>
                                            @endif
                                        </td>
                                        <td><code>{{ $s['target'] }}</code></td>
                                        <td class="text-end" data-count="{{ $s['target'] }}">{{ $s['count'] === null ? '-' : number_format($s['count'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        @if ($canRun)
            <div class="col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><span class="afsel-section-title">Jalankan Sync</span></div>
                    <div class="card-body d-flex flex-column">
                        <div class="sw-warn small mb-3">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                            Sync ini akan <strong>TRUNCATE</strong> (mengosongkan) {{ count($steps) }} tabel di database
                            <strong>{{ $targetDb }}</strong>, lalu mengisi ulang seluruh datanya dari WRS After Sales.
                            Cukup dijalankan <strong>sekali</strong> untuk load awal.
                        </div>
                        @if ($lastSuccess)
                            <div class="sw-done small mb-3">
                                <i class="bi bi-check-circle-fill"></i>
                                Sudah pernah sukses dijalankan pada
                                <strong>{{ \Carbon\Carbon::parse($lastSuccess->finished_at)->format('d-m-Y H:i') }}</strong>
                                oleh {{ $lastSuccess->triggered_by ?? '-' }}.
                            </div>
                        @endif
                        <ul class="small afsel-muted ps-3 mb-3">
                            <li>Proses berjalan di background lewat scheduler (±1 menit setelah tombol ditekan).</li>
                            <li>Koneksi & semua tabel dicek dulu; jika gagal, tidak ada tabel yang di-truncate.</li>
                            <li>Selama berjalan, jadwal Sync WRS Sales & Sync MSI dilewati (SKIPPED).</li>
                        </ul>
                        <button type="button" class="btn-fi btn-fi-primary btn-fi-sm mt-auto align-self-start" id="btn-run" @disabled($active)>
                            <i class="bi bi-play-fill"></i> Jalankan Sync Initial
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="card mb-3 {{ $active ? '' : 'd-none' }}" id="active-card">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-arrow-repeat sw-spin"></i>
            <span class="afsel-section-title" id="active-text" role="status" aria-live="polite">
                @if ($active)
                    {{ $active->status === 'QUEUED' ? 'Menunggu scheduler menjalankan antrean #' . $active->id . ' ...' : 'Sync #' . $active->id . ' sedang berjalan ...' }}
                @endif
            </span>
        </div>
        <div class="card-body">
            <div class="small afsel-muted mb-2" id="active-message"></div>
            <div id="active-steps"></div>
        </div>
    </div>

    <div class="card">
        <div class="afsel-toolbar">
            <span class="afsel-section-title me-auto">Riwayat Eksekusi</span>
            <label class="visually-hidden" for="filter-status">Filter status</label>
            <select id="filter-status" class="form-select form-select-sm" style="width:auto">
                <option value="">Semua status</option>
                @foreach (['SUCCESS', 'PARTIAL', 'FAILED', 'RUNNING', 'QUEUED'] as $s)
                    <option value="{{ $s }}">{{ $s }}</option>
                @endforeach
            </select>
        </div>
        <div class="card-body">
            <table id="table-log" class="table table-hover nowrap" style="width:100%">
                <thead>
                    <tr>
                        <th style="width:60px">ID</th>
                        <th class="sw-col-dt">Mulai</th>
                        <th class="sw-col-dt">Selesai</th>
                        <th>Durasi</th>
                        <th>Pemicu</th>
                        <th>Status</th>
                        <th class="text-end">Baris sumber</th>
                        <th class="text-end">Insert</th>
                        <th class="text-end">Gagal</th>
                        <th>Pesan</th>
                    </tr>
                </thead>
            </table>
            <div class="form-text mt-2">
                <i class="bi bi-info-circle"></i>
                Klik baris untuk melihat detail per tabel. <strong>PARTIAL</strong> = semua tabel diproses tetapi ada baris yang gagal di-insert
                (contoh error ada di detail). <strong>FAILED</strong> = proses berhenti; tabel setelah step yang gagal tidak di-truncate.
            </div>
        </div>
    </div>
</div>

<div class="modal fade afsel-ui" id="modal-detail" tabindex="-1" aria-labelledby="modal-detail-title">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <div class="afsel-eyebrow">{{ $cfg['label'] }}</div>
                    <h6 class="modal-title" id="modal-detail-title">Detail Sync</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="detail-body">
                <div class="afsel-muted">Memuat ...</div>
            </div>
        </div>
    </div>
</div>

<style>
    .afsel-ui .sw-badge { display: inline-block; font-size: 11px; font-weight: 700; letter-spacing: .04em; padding: 2px 9px; border-radius: 999px; background: #eef0f3; color: #4b535c; }
    .afsel-ui .sw-badge.sw-success { background: var(--mz-ok-tint); color: var(--mz-ok); }
    .afsel-ui .sw-badge.sw-failed { background: var(--mz-red-tint); color: var(--mz-red); }
    .afsel-ui .sw-badge.sw-partial, .afsel-ui .sw-badge.sw-skipped { background: #fff4e0; color: #9a5b00; }
    .afsel-ui .sw-badge.sw-running, .afsel-ui .sw-badge.sw-queued { background: #e6f0ff; color: #1f5fbf; }
    .afsel-ui .sw-stat-sm { font-size: 16px; }
    .afsel-ui .sw-text-fail { color: var(--mz-red); }
    .afsel-ui .sw-text-warn { color: #9a5b00; }
    .afsel-ui .sw-dl dt { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--mz-muted); font-weight: 600; }
    .afsel-ui .sw-dl dd { margin-bottom: 10px; }
    .afsel-ui .sw-warn { background: var(--mz-red-tint); color: var(--mz-red); border-radius: 8px; padding: 10px 12px; }
    .afsel-ui .sw-done { background: var(--mz-ok-tint); color: var(--mz-ok); border-radius: 8px; padding: 8px 12px; }
    .afsel-ui .sw-steps td, .afsel-ui .sw-steps th { font-size: 12.5px; vertical-align: middle; }
    .afsel-ui .sw-progress { height: 6px; min-width: 120px; background: #eef0f3; border-radius: 999px; overflow: hidden; }
    .afsel-ui .sw-progress > span { display: block; height: 100%; background: #1f5fbf; transition: width .4s; }
    .afsel-ui .sw-spin { display: inline-block; animation: sw-spin 1.2s linear infinite; }
    @keyframes sw-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .afsel-ui .sw-spin { animation: none; } .afsel-ui .sw-progress > span { transition: none; } }
    #table-log tbody tr { cursor: pointer; }
    #table-log td { font-size: 12.5px; }
    #table-log th, #table-log td { white-space: nowrap; }
    .sw-col-dt { min-width: 150px; }
    .afsel-ui .afsel-toolbar { flex-wrap: wrap; gap: 8px; }
    .sw-msg { max-width: 360px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sw-samples { font-size: 11.5px; margin: 4px 0 0; padding-left: 16px; }
    .swal2-html-container .sw-swal-list { text-align: left; font-size: 13px; margin: 8px 0 0; }
    .swal2-html-container .sw-swal-list code { font-size: 12.5px; }
</style>

@include('aftersales.atpm.page_access._scripts')
<script>
    $(function () {
        const esc = s => $('<div>').text(s ?? '').html();
        const num = n => (n === null || n === undefined) ? '-' : Number(n).toLocaleString('id-ID');
        const badge = s => s ? `<span class="sw-badge sw-${esc(String(s).toLowerCase())}">${esc(s)}</span>` : '-';
        const urls = {
            datatable: '{{ route('aftersales.atpm.sync_initial_aftersales.datatable') }}',
            status: '{{ route('aftersales.atpm.sync_initial_aftersales.status') }}',
            run: '{{ route('aftersales.atpm.sync_initial_aftersales.run') }}',
            show: '{{ url('aftersales/atpm/utility/sync-initial-aftersales/log') }}',
        };
        const targetDb = @json($targetDb);
        const stepList = @json(collect($steps)->map(fn ($s) => ['source' => $s['source'], 'target' => $s['target'], 'filter' => $s['filter']])->values());
        const lastSuccess = @json($lastSuccess ? \Carbon\Carbon::parse($lastSuccess->finished_at)->format('d-m-Y H:i') : null);

        const table = $('#table-log').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 10,
            order: [[0, 'desc']],
            scrollX: true,
            autoWidth: false,
            searching: false,
            ajax: { url: urls.datatable, data: d => Object.assign(d, { status: $('#filter-status').val() }) },
            columns: [
                { data: 'id', name: 'id', width: '60px' },
                { data: 'started_at', name: 'started_at', className: 'sw-col-dt', render: v => esc(v || '-') },
                { data: 'finished_at', name: 'finished_at', className: 'sw-col-dt', render: v => esc(v || '-') },
                { data: 'duration', name: 'duration_sec', orderable: false },
                { data: 'trigger_type', name: 'trigger_type', render: (v, t, r) => esc(v) + `<div class="afsel-muted small">${esc(r.triggered_by)}</div>` },
                { data: 'status', name: 'status', render: v => badge(v) },
                { data: 'total_source', name: 'total_source', className: 'text-end', render: v => num(v) },
                { data: 'total_inserted', name: 'total_inserted', className: 'text-end', render: v => num(v) },
                { data: 'total_failed', name: 'total_failed', className: 'text-end', render: v => v > 0 ? `<span class="sw-text-fail fw-bold">${num(v)}</span>` : num(v) },
                { data: 'message', name: 'message', orderable: false, render: v => `<div class="sw-msg" title="${esc(v)}">${esc(v || '-')}</div>` },
            ],
            language: { zeroRecords: 'Data tidak ditemukan', emptyTable: 'Belum pernah dijalankan', processing: 'Memuat ...' },
        });
        $('#filter-status').on('change', () => table.ajax.reload());

        // ---------- Tabel progres per step ----------
        function stepsTable(steps, withSamples) {
            if (!steps.length) return '<div class="afsel-muted small">Belum ada detail step.</div>';
            let html = `<div class="table-responsive"><table class="table table-sm sw-steps mb-0"><thead><tr>
                <th>#</th><th>Sumber → Tujuan</th><th>Status</th><th>Progres</th><th class="text-end">Sumber</th>
                <th class="text-end">Sebelum</th><th class="text-end">Insert</th><th class="text-end">Gagal</th><th class="text-end">Sesudah</th>
                <th>Durasi</th><th>Keterangan</th></tr></thead><tbody>`;
            steps.forEach(s => {
                const pct = s.source_count > 0 ? Math.min(100, Math.round(s.total_read * 100 / s.source_count)) : (s.status === 'SUCCESS' ? 100 : 0);
                let note = esc(s.message || '');
                if (withSamples && s.error_samples && s.error_samples.length) {
                    note += '<ul class="sw-samples sw-text-fail">' + s.error_samples.map(e => `<li><code>${esc(e.key)}</code>: ${esc(e.error)}</li>`).join('') + '</ul>';
                }
                html += `<tr>
                    <td>${s.step_no}</td>
                    <td><code>${esc(s.source_table)}</code> → <code>${esc(s.target_table)}</code></td>
                    <td>${badge(s.status)}</td>
                    <td><div class="sw-progress" title="${pct}%"><span style="width:${pct}%"></span></div><div class="afsel-muted small">${pct}%</div></td>
                    <td class="text-end">${num(s.source_count)}</td>
                    <td class="text-end">${num(s.target_before)}</td>
                    <td class="text-end">${num(s.total_inserted)}</td>
                    <td class="text-end">${s.total_failed > 0 ? `<span class="sw-text-fail fw-bold">${num(s.total_failed)}</span>` : num(s.total_failed)}</td>
                    <td class="text-end">${num(s.target_after)}</td>
                    <td>${esc(s.duration)}</td>
                    <td style="white-space:normal;min-width:220px">${note}</td>
                </tr>`;
            });
            return html + '</tbody></table></div>';
        }

        // ---------- Detail ----------
        const modal = new bootstrap.Modal(document.getElementById('modal-detail'));
        $('#table-log tbody').on('click', 'tr', function () {
            const row = table.row(this).data();
            if (!row) return;
            $('#modal-detail-title').text(`Detail Sync Initial #${row.id}`);
            $('#detail-body').html('<div class="afsel-muted">Memuat ...</div>');
            modal.show();

            axios.get(`${urls.show}/${row.id}`).then(res => {
                const log = res.data.log;
                let html = `<div class="d-flex flex-wrap gap-3 mb-3 small">
                    <div>Status: ${badge(log.status)}</div>
                    <div>Antre: <strong>${esc(log.queued_at || '-')}</strong></div>
                    <div>Mulai: <strong>${esc(log.started_at || '-')}</strong></div>
                    <div>Selesai: <strong>${esc(log.finished_at || '-')}</strong></div>
                    <div>Durasi: <strong>${esc(log.duration)}</strong></div>
                    <div>Pemicu: <strong>${esc(log.trigger_type)}</strong>${log.triggered_by ? ' (' + esc(log.triggered_by) + ')' : ''}</div>
                    <div>Host: <strong>${esc(log.host || '-')}</strong></div>
                </div>`;
                if (log.message) html += `<div class="alert alert-light border small py-2">${esc(log.message)}</div>`;
                html += stepsTable(res.data.steps || [], true);
                $('#detail-body').html(html);
            }).catch(() => $('#detail-body').html('<div class="sw-text-fail">Gagal memuat detail.</div>'));
        });

        // ---------- Jalankan (popup konfirmasi TRUNCATE) ----------
        $('#btn-run').on('click', function () {
            const list = stepList.map(s => `<li><code>${esc(s.target)}</code> ← <code>${esc(s.source)}</code>${s.filter ? ` <small>(hanya ${esc(s.filter)})</small>` : ''}</li>`).join('');
            const again = lastSuccess
                ? `<div class="sw-text-warn mt-2"><strong>Perhatian:</strong> sync ini sudah pernah sukses pada ${esc(lastSuccess)}. Data yang ada sekarang akan dihapus dan diisi ulang.</div>`
                : '';

            Swal.fire({
                title: 'Jalankan Sync Initial After Sales?',
                icon: 'warning',
                html: `<div class="text-start">Sync akan menjalankan <strong>TRUNCATE</strong> (menghapus seluruh isi) tabel berikut di database
                       <strong>${esc(targetDb)}</strong> (WRS Connect After Sales), lalu mengisi ulang dari WRS After Sales:</div>
                       <ul class="sw-swal-list">${list}</ul>${again}
                       <div class="text-start mt-2">Data yang sudah di-truncate <strong>tidak bisa dikembalikan</strong>. Ketik <strong>TRUNCATE</strong> untuk melanjutkan.</div>`,
                input: 'text',
                inputPlaceholder: 'TRUNCATE',
                inputAttributes: { autocapitalize: 'characters', autocomplete: 'off', 'aria-label': 'Ketik TRUNCATE untuk konfirmasi' },
                showCancelButton: true,
                confirmButtonText: 'Ya, jalankan',
                cancelButtonText: 'Batal',
                confirmButtonColor: getComputedStyle(document.body).getPropertyValue('--mz-red').trim() || '#a6192e',
                focusCancel: true,
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: value => {
                    if (String(value || '').trim().toUpperCase() !== 'TRUNCATE') {
                        Swal.showValidationMessage('Ketik TRUNCATE untuk konfirmasi.');
                        return false;
                    }
                    return axios.post(urls.run, { confirm_text: value }, {
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    }).then(res => {
                        if (res.data && res.data.status === false) {
                            Swal.showValidationMessage(res.data.message || 'Gagal.');
                            return false;
                        }
                        return res.data;
                    }).catch(err => {
                        Swal.showValidationMessage(err.response?.data?.message || 'Terjadi kesalahan. Silakan coba lagi.');
                        return false;
                    });
                },
            }).then(result => {
                if (!result.isConfirmed || !result.value) return;
                Swal.fire({ title: 'Masuk antrean', text: result.value.message, icon: 'success' });
                poll();
                table.ajax.reload(null, false);
            });
        });

        // ---------- Polling status saat ada proses aktif ----------
        let timer = null;
        function poll() {
            clearTimeout(timer);
            axios.get(urls.status).then(res => {
                const d = res.data;
                const active = d.active;

                $('#active-card').toggleClass('d-none', !active);
                $('#btn-run').prop('disabled', !!active);
                if (active) {
                    $('#active-text').text(active.status === 'QUEUED'
                        ? `Menunggu scheduler menjalankan antrean #${active.id} ...`
                        : `Sync #${active.id} sedang berjalan${active.current_step ? ' — ' + active.current_step : ''} (${num(active.total_inserted)} baris di-insert)`);
                    $('#active-message').text(active.message || '');
                    $('#active-steps').html(stepsTable(d.steps || [], false));
                }
                if (d.last_status) $('#stat-last-status').html(badge(d.last_status));
                $('#stat-last-success').text(d.last_success ? d.last_success.slice(0, 16) : '-');
                Object.entries(d.counts || {}).forEach(([t, n]) => $(`[data-count="${t}"]`).text(num(n)));

                if (active) {
                    timer = setTimeout(poll, 5000);
                } else if (poll.wasActive) {
                    table.ajax.reload(null, false);
                }
                poll.wasActive = !!active;
            }).catch(() => { timer = setTimeout(poll, 15000); });
        }
        poll();
    });
</script>
@endsection
