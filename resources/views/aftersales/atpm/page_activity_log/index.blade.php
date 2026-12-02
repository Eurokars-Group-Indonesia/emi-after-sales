@extends('aftersales.atpm.layouts.app')

{{--
    System Setup > Activity Log (AfselActivityLogController).
    Log login & proses seluruh user ATPM dan Dealer After Sales (tr_afsel_activity_log), hanya lihat.
--}}

@section('title', 'Activity Log')

@section('navtop')
    {{ view('aftersales.atpm.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.atpm.layouts.sidebar') }}
@endsection

@section('content')
<div class="content afsel-ui al">
    <div class="page-header flex-wrap gap-2">
        <div>
            <div class="page-title">Activity Log</div>
            <div class="afsel-sub">Aktivitas login &amp; proses seluruh user ATPM dan Dealer After Sales</div>
        </div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('aftersales.atpm.home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">System Setup</a></li>
                <li class="breadcrumb-item active" aria-current="page">Activity Log</li>
            </ol>
        </nav>
    </div>

    <div class="afsel-stats">
        <div class="afsel-stat"><span class="afsel-stat-num">{{ number_format($stats['today'], 0, ',', '.') }}</span><span class="afsel-stat-label">Aktivitas hari ini</span></div>
        <div class="afsel-stat"><span class="afsel-stat-num">{{ number_format($stats['users_today'], 0, ',', '.') }}</span><span class="afsel-stat-label">User aktif hari ini</span></div>
        <div class="afsel-stat"><span class="afsel-stat-num {{ $stats['failed_login'] ? 'al-text-fail' : '' }}">{{ number_format($stats['failed_login'], 0, ',', '.') }}</span><span class="afsel-stat-label">Gagal login hari ini</span></div>
        <div class="afsel-stat"><span class="afsel-stat-num {{ $stats['failed_today'] ? 'al-text-warn' : '' }}">{{ number_format($stats['failed_today'], 0, ',', '.') }}</span><span class="afsel-stat-label">Proses gagal / ditolak hari ini</span></div>
    </div>

    <div class="card">
        <div class="afsel-toolbar flex-wrap">
            <div class="d-flex align-items-center gap-1">
                <label class="small afsel-muted text-nowrap" for="al-from">Tanggal</label>
                <input type="date" id="al-from" class="form-control form-control-sm" style="width:auto" value="{{ $defaultFrom }}" aria-label="Tanggal dari">
                <span class="small afsel-muted">s/d</span>
                <input type="date" id="al-to" class="form-control form-control-sm" style="width:auto" value="{{ $defaultTo }}" aria-label="Tanggal sampai">
            </div>
            <input type="search" id="al-user" class="form-control form-control-sm" style="max-width:190px" placeholder="User (nama / username)" aria-label="Filter user">
            <select id="al-type" class="form-select form-select-sm" style="width:auto" aria-label="Filter tipe user">
                <option value="">ATPM &amp; Dealer</option>
                <option value="atpm">ATPM</option>
                <option value="dealer">Dealer</option>
            </select>
            <select id="al-action" class="form-select form-select-sm" style="width:auto" aria-label="Filter aksi">
                <option value="">Semua aksi</option>
                @foreach ($actions as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
            <select id="al-result" class="form-select form-select-sm" style="width:auto" aria-label="Filter hasil">
                <option value="">Semua hasil</option>
                <option value="ok">Berhasil</option>
                <option value="fail">Gagal / ditolak</option>
            </select>
            <input type="search" id="al-search" class="form-control form-control-sm afsel-grow" placeholder="Cari modul, pesan, IP..." aria-label="Cari">
            <button type="button" id="al-reset" class="btn-fi btn-fi-secondary btn-fi-sm">Reset</button>
        </div>
        <div class="card-body">
            <table id="al-table" class="table table-hover nowrap" style="width:100%">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Aksi</th>
                        <th>Modul</th>
                        <th>Keterangan</th>
                        <th class="text-center">Hasil</th>
                        <th>IP</th>
                    </tr>
                </thead>
            </table>
            <div class="form-text mt-2">
                <i class="bi bi-info-circle"></i>
                Yang tercatat: login, gagal login, logout, ganti role, serta setiap proses (tambah, ubah, hapus, sync / upload / jalankan, simpan akses, export).
                Membuka halaman tidak dicatat. Password &amp; token tidak pernah disimpan. Klik baris untuk melihat detail.
            </div>
        </div>
    </div>
</div>

<div class="modal fade afsel-ui" id="al-modal" tabindex="-1" aria-labelledby="al-modal-title">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <div class="afsel-eyebrow">Activity Log</div>
                    <h6 class="modal-title" id="al-modal-title">Detail Aktivitas</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="al-detail"><div class="afsel-muted">Memuat ...</div></div>
        </div>
    </div>
</div>

<style>
    .al #al-table tbody tr { cursor: pointer; }
    .al .al-text-fail { color: #b42318; }
    .al .al-text-warn { color: #b54708; }
    .al .al-msg { max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
    .al .al-module { max-width: 280px; overflow: hidden; text-overflow: ellipsis; }
    .al .al-act { display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 9px; border-radius: 999px; background: #eef0f3; color: #344054; }
    .al .al-act.a-LOGIN { background: #e7f6ec; color: #067647; }
    .al .al-act.a-LOGIN_FAILED { background: #fee4e2; color: #b42318; }
    .al .al-act.a-LOGOUT, .al .al-act.a-SWITCH_ROLE { background: #eef4ff; color: #3538cd; }
    .al .al-act.a-CREATE { background: #ecfdf3; color: #027a48; }
    .al .al-act.a-UPDATE { background: #fffaeb; color: #b54708; }
    .al .al-act.a-DELETE { background: #fef3f2; color: #b42318; }
    .al .al-act.a-PROCESS { background: #f4f3ff; color: #5925dc; }
    .al .al-act.a-EXPORT { background: #f0f9ff; color: #026aa2; }
    .al .dataTables_wrapper .dataTables_filter { display: none; }
    #al-modal pre { background: #f6f7f9; border-radius: 8px; padding: 10px 12px; font-size: 12px; max-height: 360px; overflow: auto; white-space: pre-wrap; word-break: break-word; }
    #al-modal .afsel-dl { grid-template-columns: 140px 1fr; }
    #al-modal .afsel-dl dd { text-align: left; font-weight: 500; }
</style>

<script>
    $(function () {
        const urls = {
            datatable: @json(route('aftersales.atpm.activity_log.datatable')),
            show: @json(url('aftersales/atpm/system-setup/activity-log')) + '/',
        };
        const defaults = { from: @json($defaultFrom), to: @json($defaultTo) };
        const esc = s => $('<div>').text(s ?? '').html();
        const dash = '<span class="afsel-muted">-</span>';

        const isFail = r => r.action === 'LOGIN_FAILED' || Number(r.status_code) >= 400;
        const result = r => isFail(r)
            ? `<span class="afsel-status is-off" title="HTTP ${esc(r.status_code || '')}">Gagal${r.status_code ? ' ' + esc(r.status_code) : ''}</span>`
            : '<span class="afsel-status is-on">Berhasil</span>';
        const user = r => {
            const type = r.user_type ? `<span class="afsel-tag ${r.user_type === 'atpm' ? 'is-dark' : 'is-soft-red'}">${esc(r.user_type.toUpperCase())}</span>` : '';
            const sub = [r.username, r.kd_dealer].filter(Boolean).map(esc).join(' · ');
            return `${type}<span class="fw-semibold">${esc(r.user_name || r.username || '-')}</span>` + (sub ? `<div class="afsel-muted small">${sub}</div>` : '');
        };

        const table = $('#al-table').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            order: [[0, 'desc']],
            scrollX: true,
            autoWidth: false,
            dom: 'rt<"d-flex flex-wrap align-items-center gap-3 mt-3"l i<"ms-auto"p>>',
            ajax: { url: urls.datatable, data: d => Object.assign(d, {
                date_from: $('#al-from').val(),
                date_to: $('#al-to').val(),
                user: $('#al-user').val(),
                user_type: $('#al-type').val(),
                action: $('#al-action').val(),
                result: $('#al-result').val(),
            }) },
            columns: [
                { data: 'date_created', name: 'date_created' },
                { data: 'user_name', name: 'user_name', render: (v, t, r) => user(r) },
                { data: 'role_name', name: 'role_name', render: v => v ? esc(v) : dash },
                { data: 'action', name: 'action', render: (v, t, r) => `<span class="al-act a-${esc(v)}">${esc(r.action_label)}</span>` },
                { data: 'module', name: 'module', render: (v, t, r) => `<div class="al-module" title="${esc(r.route_name || '')}">${v ? esc(v) : (r.route_name ? `<code>${esc(r.route_name)}</code>` : dash)}</div>`
                    + (r.subject_id ? `<div class="afsel-muted small">ID: ${esc(r.subject_id)}</div>` : '') },
                { data: 'description', name: 'description', orderable: false, render: v => `<div class="al-msg" title="${esc(v)}">${v ? esc(v) : dash}</div>` },
                { data: 'status_code', name: 'status_code', className: 'text-center', render: (v, t, r) => result(r) },
                { data: 'ip_address', name: 'ip_address', render: v => v ? esc(v) : dash },
            ],
            language: {
                lengthMenu: '_MENU_ per halaman',
                info: '_START_–_END_ dari _TOTAL_ aktivitas',
                infoEmpty: 'Tidak ada data',
                infoFiltered: '(difilter dari _MAX_)',
                zeroRecords: 'Aktivitas tidak ditemukan',
                emptyTable: 'Belum ada aktivitas pada rentang ini',
                processing: 'Memuat ...',
                paginate: { previous: '‹', next: '›' },
            },
        });

        const reload = () => table.ajax.reload();
        $('#al-from, #al-to, #al-type, #al-action, #al-result').on('change', reload);
        let timer;
        $('#al-user').on('input', () => { clearTimeout(timer); timer = setTimeout(reload, 350); });
        $('#al-search').on('input', function () { clearTimeout(timer); timer = setTimeout(() => table.search(this.value).draw(), 350); });
        $('#al-reset').on('click', () => {
            $('#al-from').val(defaults.from);
            $('#al-to').val(defaults.to);
            $('#al-user, #al-search').val('');
            $('#al-type, #al-action, #al-result').val('');
            table.search('').draw();
        });

        // Detail
        const modal = new bootstrap.Modal(document.getElementById('al-modal'));
        $('#al-table tbody').on('click', 'tr', function () {
            const row = table.row(this).data();
            if (!row) return;
            $('#al-detail').html('<div class="afsel-muted">Memuat ...</div>');
            modal.show();

            $.getJSON(urls.show + row.id).done(res => {
                const d = res.data;
                const item = (label, value) => `<dt>${label}</dt><dd>${value === null || value === undefined || value === '' ? dash : value}</dd>`;
                const data = d.request_data === null ? '' : (typeof d.request_data === 'string' ? d.request_data : JSON.stringify(d.request_data, null, 2));

                $('#al-detail').html(`
                    <dl class="afsel-dl mb-3">
                        ${item('Waktu', esc(d.date_created))}
                        ${item('User', user(d))}
                        ${item('Role aktif', esc(d.role_name))}
                        ${item('Aksi', `<span class="al-act a-${esc(d.action)}">${esc(d.action_label)}</span> ${result(d)}`)}
                        ${item('Modul', esc(d.module))}
                        ${item('ID data', d.subject_id ? `<code>${esc(d.subject_id)}</code>` : '')}
                        ${item('Keterangan', esc(d.description))}
                        ${item('Request', d.method ? `<code>${esc(d.method)}</code> ${esc(d.url)}` : esc(d.url))}
                        ${item('Route', d.route_name ? `<code>${esc(d.route_name)}</code>` : '')}
                        ${item('IP', esc(d.ip_address))}
                        ${item('Browser', `<span class="small">${esc(d.user_agent)}</span>`)}
                    </dl>
                    <div class="afsel-section-title mb-1">Data yang dikirim</div>
                    ${data ? `<pre>${esc(data)}</pre>` : '<div class="afsel-muted small">Tidak ada data input.</div>'}
                `);
            }).fail(() => $('#al-detail').html('<div class="text-danger">Gagal memuat detail.</div>'));
        });
    });
</script>
@endsection
