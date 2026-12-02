{{--
    Isi halaman Retention Report After Sales, dipakai bersama:
      - ATPM  : Retention Report & Retention Report Old (aftersales.atpm.report_retention.report_retention_index)
      - Dealer: Retention Report dealer sendiri (aftersales.dealer.report_retention.index)
    Param:
      $pageTitle, $retrieveUrl, $homeUrl, $dataModel, $dataUio, $dataSuccessSyncLogs, $isSyncRunning
      $dataDealer : daftar dealer untuk filter (ATPM). null = tanpa filter dealer (Dealer: server memakai dealer user login)
      $dealerName : (Dealer) nama dealer yang ditampilkan di judul & ringkasan filter
    Respons $retrieveUrl: reportRetention.{resultSummaryReport, resultDetailUio, resultDetailCustomerVisit, resultDetailGap}.
--}}
@php
    $lastSync = $dataSuccessSyncLogs && $dataSuccessSyncLogs->end_time
        ? \Carbon\Carbon::parse($dataSuccessSyncLogs->end_time)->translatedFormat('d M Y, H:i')
        : null;
    $years = range((int) date('Y'), 2023);
    $hasDealerFilter = isset($dataDealer);
    $dealerName = $dealerName ?? null;
@endphp

<div class="content afsel-ui rr">
    <div class="page-header flex-wrap gap-2">
        <div>
            <div class="page-title">{{ $pageTitle }}</div>
            <div class="rr-subtitle">
                Customer visit, UIO, service retention, dan GAP per bulan
                @if ($dealerName)
                    <span class="rr-dealer"><i class="bi bi-buildings" aria-hidden="true"></i>{{ $dealerName }}</span>
                @endif
            </div>
        </div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ $homeUrl }}">Home</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0)">Reports</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $pageTitle }}</li>
            </ol>
        </nav>
    </div>

    @if ($isSyncRunning)
        {{-- ===================== Sync sedang berjalan ===================== --}}
        <div class="card">
            <div class="card-body rr-sync-running">
                <span class="rr-sync-icon" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>
                <div>
                    <div class="rr-sync-title">Sinkronisasi data sedang berjalan</div>
                    <div class="rr-sync-desc">Laporan belum bisa dibuka sampai sinkronisasi selesai. Muat ulang halaman ini beberapa saat lagi.</div>
                </div>
                <button type="button" class="btn-fi btn-fi-secondary btn-fi-sm ms-md-auto" onclick="location.reload()">
                    <i class="bi bi-arrow-clockwise"></i> Muat ulang
                </button>
            </div>
        </div>
    @else
        {{-- ===================== Filter ===================== --}}
        <div class="card rr-filter">
            <div class="card-header rr-card-head">
                <span class="afsel-section-title"><i class="bi bi-funnel"></i> Filter laporan</span>
                <span class="rr-sync {{ $lastSync ? 'is-ok' : 'is-none' }}" title="Sinkronisasi data terakhir yang berhasil">
                    <i class="bi {{ $lastSync ? 'bi-cloud-check' : 'bi-cloud-slash' }}" aria-hidden="true"></i>
                    {{ $lastSync ? 'Data per ' . $lastSync : 'Belum ada sinkronisasi' }}
                </span>
            </div>

            <form id="parameterSearch" class="card-body" novalidate onsubmit="return false">
                @csrf
                <div class="rr-grid">
                    @if ($hasDealerFilter)
                        <div class="rr-field rr-span-2" data-field="kd_dealer">
                            <label class="form-label" id="lbl-dealer">Dealer</label>
                            <div class="rr-mp" data-unit="dealer" aria-labelledby="lbl-dealer">
                                <select name="kd_dealer[]" id="kd_dealer" multiple hidden>
                                    @foreach ($dataDealer as $dealer)
                                        <option value="{{ $dealer->kd_dealer }}">{{ $dealer->nm_dealer }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endif

                    <div class="rr-field rr-span-2" data-field="kd_model">
                        <label class="form-label" id="lbl-model">Model</label>
                        <div class="rr-mp" data-unit="model" aria-labelledby="lbl-model">
                            <select name="kd_model[]" id="kd_model" multiple hidden>
                                @foreach ($dataModel as $model)
                                    <option value="{{ $model->kd_model }}">{{ $model->nm_model }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="rr-field" data-field="tahun">
                        <label class="form-label" for="tahun">Tahun</label>
                        <select name="tahun" id="tahun" class="form-select form-select-sm">
                            <option value="">Pilih tahun</option>
                            @foreach ($years as $year)
                                <option value="{{ $year }}">{{ $year }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="rr-field" data-field="uio">
                        <label class="form-label" for="uio">UIO</label>
                        <select name="uio" id="uio" class="form-select form-select-sm">
                            <option value="">Pilih UIO</option>
                            @foreach ($dataUio as $row)
                                <option value="{{ $row->kd_uio }}">{{ $row->deskripsi }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="rr-field" data-field="category_customer">
                        <label class="form-label" for="category_customer">Category customer</label>
                        <select name="category_customer" id="category_customer" class="form-select form-select-sm">
                            <option value="">Pilih category</option>
                            <option value="without">Customer Paid (Without 1.000km Check)</option>
                            <option value="with">Customer Paid (With 1.000km Check)</option>
                        </select>
                    </div>

                    <div class="rr-field" data-field="including_vin">
                        <label class="form-label" id="lbl-vin">Termasuk VIN dijual dealer lain</label>
                        <div class="rr-seg" role="radiogroup" aria-labelledby="lbl-vin">
                            <input type="radio" name="including_vin" id="vin-yes" value="yes">
                            <label for="vin-yes">Ya</label>
                            <input type="radio" name="including_vin" id="vin-no" value="no">
                            <label for="vin-no">Tidak</label>
                        </div>
                    </div>
                </div>

                <div class="afsel-note is-red mt-3 mb-0" id="rr-error" role="alert" hidden></div>

                <div class="rr-actions">
                    <span class="rr-hint"><i class="bi bi-info-circle" aria-hidden="true"></i> Semua filter wajib diisi.</span>
                    <button type="button" class="btn-fi btn-fi-secondary btn-fi-sm" id="btn-reset">Reset</button>
                    <button type="submit" class="btn-fi btn-fi-primary btn-fi-sm" id="search-report">
                        <i class="bi bi-bar-chart-line" aria-hidden="true"></i> Tampilkan laporan
                    </button>
                </div>
            </form>
        </div>

        {{-- ===================== Hasil ===================== --}}
        <div class="card rr-result">
            <div class="card-header rr-card-head">
                <span class="afsel-section-title"><i class="bi bi-table"></i> Hasil</span>
                <div class="rr-chips" id="rr-chips"></div>
            </div>

            <div id="rr-state" class="rr-state">
                <span class="rr-state-icon" aria-hidden="true"><i class="bi bi-bar-chart"></i></span>
                <strong>Belum ada laporan</strong>
                <span>Atur filter di atas, lalu klik <b>Tampilkan laporan</b>.</span>
            </div>

            <div id="rr-output" hidden>
                <div class="rr-table-wrap">
                    <table class="rr-table">
                        <thead><tr id="rr-head"></tr></thead>
                        <tbody id="report-body"></tbody>
                    </table>
                </div>
                <div class="rr-legend">
                    <i class="bi bi-hand-index" aria-hidden="true"></i>
                    Klik angka <span class="rr-legend-link">Customer Visit</span>, <span class="rr-legend-link">UIO</span>, atau
                    <span class="rr-legend-link">GAP</span> untuk melihat daftar VIN-nya.
                </div>
            </div>
        </div>

        {{-- ===================== Modal detail (Customer Visit / UIO / GAP) ===================== --}}
        <div class="modal fade afsel-ui rr-modal" id="rr-detail-modal" tabindex="-1" aria-labelledby="rr-detail-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <div class="min-w-0">
                            <div class="afsel-eyebrow" id="rr-detail-eyebrow">Detail</div>
                            <h6 class="modal-title" id="rr-detail-title"></h6>
                            <div class="afsel-hero-sub" id="rr-detail-sub"></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body" id="rr-detail-body"></div>
                </div>
            </div>
        </div>
    @endif
</div>

<style>
    .rr .rr-subtitle { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; font-size: 12px; color: var(--mz-muted); margin-top: 2px; }
    .rr .rr-dealer { display: inline-flex; align-items: center; gap: 5px; padding: 1px 9px; border-radius: 999px; background: var(--mz-red-tint); color: var(--mz-red); font-weight: 700; }
    .rr .card + .card { margin-top: 16px; }
    /* Card filter tidak boleh memotong panel dropdown Dealer/Model (.card bawaan afsel-ui: overflow hidden),
       dan berada di atas card Hasil agar panel bisa menutupinya */
    .rr .rr-filter { overflow: visible; position: relative; z-index: 5; }
    .rr .rr-filter > .card-header { border-radius: 12px 12px 0 0; }
    .rr .rr-card-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
    .rr .afsel-section-title .bi { color: var(--mz-red); margin-right: 4px; }

    /* Status sync */
    .rr .rr-sync { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 999px; }
    .rr .rr-sync.is-ok { color: var(--mz-ok); background: var(--mz-ok-tint); }
    .rr .rr-sync.is-none { color: #6c757d; background: #eef0f3; }
    .rr .rr-sync-running { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; padding: 22px 20px; }
    .rr .rr-sync-icon { width: 48px; height: 48px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: var(--mz-red-tint); color: var(--mz-red); font-size: 22px; }
    .rr .rr-sync-icon .bi { animation: rr-spin 1.6s linear infinite; }
    .rr .rr-sync-title { font-size: 15px; font-weight: 700; color: var(--mz-ink); }
    .rr .rr-sync-desc { font-size: 13px; color: var(--mz-muted); }
    @keyframes rr-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .rr .rr-sync-icon .bi { animation: none; } }

    /* Grid filter */
    .rr .rr-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px 16px; }
    .rr .rr-span-2 { grid-column: span 2; }
    .rr .rr-field .form-label { margin-bottom: 4px; }
    .rr .rr-field.has-error .form-label { color: var(--mz-red); }
    .rr .rr-field.has-error .form-select,
    .rr .rr-field.has-error .rr-mp-toggle,
    .rr .rr-field.has-error .rr-seg { border-color: var(--mz-red); box-shadow: 0 0 0 .15rem rgba(166, 25, 46, .12); }
    .rr .rr-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 8px; margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--mz-line-soft); }
    .rr .rr-hint { margin-right: auto; font-size: 12px; color: var(--mz-muted); }
    .rr .btn-fi[disabled] { opacity: .65; cursor: progress; }

    /* Segmented Ya / Tidak */
    .rr .rr-seg { display: grid; grid-template-columns: 1fr 1fr; padding: 2px; background: var(--mz-bg-soft); border: 1px solid #cfd4da; border-radius: 6px; height: 31px; }
    .rr .rr-seg input { position: absolute; opacity: 0; pointer-events: none; }
    .rr .rr-seg label { display: flex; align-items: center; justify-content: center; margin: 0; border-radius: 4px; font-size: 13px; font-weight: 600; color: var(--mz-ink-2); cursor: pointer; }
    .rr .rr-seg input:checked + label { background: var(--mz-ink); color: #fff; box-shadow: inset 0 -2px 0 var(--mz-red); }
    .rr .rr-seg input:focus-visible + label { outline: 2px solid var(--mz-red); outline-offset: 1px; }

    /* Multi-select dropdown (Dealer / Model) */
    .rr .rr-mp { position: relative; }
    .rr .rr-mp-toggle { display: flex; align-items: center; gap: 8px; width: 100%; text-align: left; background-color: #fff; cursor: pointer; }
    .rr .rr-mp-text { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .rr .rr-mp-text.is-placeholder { color: var(--mz-off); }
    .rr .rr-mp-badge { flex: 0 0 auto; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 999px; background: var(--mz-ink); color: #fff; }
    .rr .rr-mp-panel { position: absolute; z-index: 30; top: calc(100% + 4px); left: 0; right: 0; background: #fff; border: 1px solid var(--mz-line); border-radius: 10px; box-shadow: 0 12px 32px rgba(16, 24, 40, .16); overflow: hidden; }
    .rr .rr-mp-search { position: relative; padding: 8px; border-bottom: 1px solid var(--mz-line-soft); }
    .rr .rr-mp-search .bi { position: absolute; left: 18px; top: 50%; transform: translateY(-50%); font-size: 12px; color: var(--mz-muted); pointer-events: none; }
    .rr .rr-mp-search input { padding-left: 30px; }
    .rr .rr-mp-tools { display: flex; align-items: center; gap: 4px; padding: 6px 10px; font-size: 12px; border-bottom: 1px solid var(--mz-line-soft); background: var(--mz-bg-soft); }
    .rr .rr-mp-tools button { border: 0; background: none; padding: 2px 6px; border-radius: 4px; font-size: 12px; font-weight: 600; color: var(--mz-ink); }
    .rr .rr-mp-tools button:hover { background: #e9ecef; }
    .rr .rr-mp-tools .rr-mp-sel { margin-left: auto; color: var(--mz-muted); }
    .rr .rr-mp-list { max-height: 260px; overflow-y: auto; padding: 4px; }
    .rr .rr-mp-opt { display: flex; align-items: center; gap: 8px; margin: 0; padding: 6px 8px; border-radius: 6px; font-size: 13px; color: var(--mz-ink); cursor: pointer; }
    .rr .rr-mp-opt:hover { background: var(--mz-bg-soft); }
    .rr .rr-mp-opt .form-check-input { margin: 0; flex: 0 0 auto; }
    .rr .rr-mp-opt.is-hidden { display: none; }
    .rr .rr-mp-empty { padding: 14px; text-align: center; font-size: 12px; color: var(--mz-muted); }

    /* Hasil */
    .rr .rr-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .rr .rr-chip { font-size: 11px; font-weight: 600; padding: 2px 9px; border-radius: 999px; background: #eef0f3; color: var(--mz-ink-2); white-space: nowrap; }
    .rr .rr-state { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 40px 16px; text-align: center; font-size: 13px; color: var(--mz-muted); }
    .rr .rr-state strong { color: var(--mz-ink); font-size: 14px; }
    .rr .rr-state-icon { width: 48px; height: 48px; margin-bottom: 6px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: var(--mz-bg-soft); color: var(--mz-ink-2); font-size: 20px; }
    .rr .rr-state.is-error .rr-state-icon { background: var(--mz-red-tint); color: var(--mz-red); }

    .rr .rr-table-wrap { overflow-x: auto; }
    .rr .rr-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13px; }
    .rr .rr-table th, .rr .rr-table td { padding: 8px 10px; text-align: center; white-space: nowrap; border-bottom: 1px solid var(--mz-line-soft); }
    .rr .rr-table thead th { position: sticky; top: 0; background: var(--mz-ink); color: #fff; font-size: 12px; font-weight: 700; letter-spacing: .02em; }
    .rr .rr-table thead th:first-child { box-shadow: inset 0 -3px 0 var(--mz-red); }
    .rr .rr-table th[scope="row"], .rr .rr-table thead th:first-child {
        position: sticky; left: 0; z-index: 1; text-align: left; min-width: 150px;
    }
    .rr .rr-table tbody th[scope="row"] { background: var(--mz-bg-soft); color: var(--mz-ink); font-weight: 700; border-right: 1px solid var(--mz-line); }
    .rr .rr-table tbody th .bi { color: var(--mz-muted); margin-right: 6px; }
    .rr .rr-table tbody tr:hover td { background: #fafbfc; }
    .rr .rr-table tbody tr.is-retention td { background: #fcfcfd; }
    .rr .rr-num { font-variant-numeric: tabular-nums; }
    .rr .rr-link {
        border: 0; background: none; padding: 1px 4px; border-radius: 4px; font: inherit; font-weight: 600; font-variant-numeric: tabular-nums;
        color: var(--mz-ink); text-decoration: underline dotted; text-underline-offset: 3px; text-decoration-color: var(--mz-silver); cursor: pointer;
    }
    .rr .rr-link:hover { color: var(--mz-red); text-decoration-color: var(--mz-red); background: var(--mz-red-tint); }
    .rr .rr-link:focus-visible { outline: 2px solid var(--mz-red); outline-offset: 1px; }
    .rr .rr-ret { display: inline-flex; flex-direction: column; align-items: stretch; gap: 3px; min-width: 58px; }
    .rr .rr-ret b { font-variant-numeric: tabular-nums; color: var(--mz-ink); }
    .rr .rr-bar { height: 4px; border-radius: 2px; background: #e9ecef; overflow: hidden; }
    .rr .rr-bar > span { display: block; height: 100%; background: var(--mz-red); border-radius: 2px; }
    .rr .rr-legend { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; padding: 10px 16px; font-size: 12px; color: var(--mz-muted); border-top: 1px solid var(--mz-line-soft); }
    .rr .rr-legend-link { color: var(--mz-ink); font-weight: 600; text-decoration: underline dotted; text-underline-offset: 3px; }

    /* Modal detail */
    .rr-modal .modal-dialog { max-width: min(1280px, 96vw); }
    .rr-modal .modal-body { padding: 12px 16px; background: #fff; }
    .rr-modal table.dataTable thead th, .rr-modal table.dataTable tbody td { padding: 5px 8px !important; font-size: 12.5px; }
    .rr-modal table.dataTable thead th { white-space: nowrap; }
    .rr-modal .dt-buttons { gap: 6px; }
    .rr-modal .dt-buttons .btn { padding: 2px 10px; font-size: 12px; border-radius: 6px !important; }
    .rr-modal .dataTables_wrapper .dataTables_filter input { margin-left: 6px; }

    @media (max-width: 992px) {
        .rr .rr-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 576px) {
        .rr .rr-grid { grid-template-columns: 1fr; }
        .rr .rr-span-2 { grid-column: auto; }
        .rr .rr-hint { flex-basis: 100%; }
    }
</style>

@unless ($isSyncRunning)
<script>
(function () {
    const RETRIEVE_URL = @json($retrieveUrl);
    const DEALER_NAME = @json($dealerName);   // Dealer: tanpa filter dealer (server memakai dealer user login)
    const esc = s => $('<div>').text(s ?? '').html();
    const fmtNum = v => (v === null || v === undefined || v === '') ? '0' : Number(v).toLocaleString('id-ID');
    /** Tanggal dari database (YYYY-MM-DD ...) → MM/DD/YYYY, tanpa konversi zona waktu. */
    const fmtDate = v => {
        const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');
        return m ? `${m[2]}/${m[3]}/${m[1]}` : (v || '');
    };

    // ───────────── Multi-select dropdown (Dealer / Model) ─────────────
    const pickers = {};
    document.querySelectorAll('.rr-mp').forEach(root => {
        const select = root.querySelector('select');
        const unit = root.dataset.unit;
        const opts = Array.from(select.options);

        root.insertAdjacentHTML('beforeend', `
            <button type="button" class="form-select form-select-sm rr-mp-toggle" aria-haspopup="listbox" aria-expanded="false">
                <span class="rr-mp-text"></span><span class="rr-mp-badge" hidden></span>
            </button>
            <div class="rr-mp-panel" hidden>
                <div class="rr-mp-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" class="form-control form-control-sm" placeholder="Cari ${unit}..." aria-label="Cari ${unit}">
                </div>
                <div class="rr-mp-tools">
                    <button type="button" data-act="all">Pilih semua</button>
                    <button type="button" data-act="none">Kosongkan</button>
                    <span class="rr-mp-sel"></span>
                </div>
                <div class="rr-mp-list" role="listbox" aria-multiselectable="true">
                    ${opts.length ? opts.map((o, i) => `
                        <label class="rr-mp-opt" data-i="${i}">
                            <input type="checkbox" class="form-check-input" value="${esc(o.value)}">
                            <span>${esc(o.text)}</span>
                        </label>`).join('') : `<div class="rr-mp-empty">Belum ada data ${unit}.</div>`}
                    <div class="rr-mp-empty rr-mp-nomatch" hidden>Tidak ada ${unit} yang cocok.</div>
                </div>
            </div>`);

        const toggle = root.querySelector('.rr-mp-toggle');
        const panel = root.querySelector('.rr-mp-panel');
        const search = root.querySelector('.rr-mp-search input');
        const rows = Array.from(root.querySelectorAll('.rr-mp-opt'));
        const allBtn = root.querySelector('[data-act="all"]');

        const render = () => {
            const chosen = opts.filter(o => o.selected);
            rows.forEach(r => { r.querySelector('input').checked = opts[r.dataset.i].selected; });
            const text = root.querySelector('.rr-mp-text');
            const badge = root.querySelector('.rr-mp-badge');
            text.classList.toggle('is-placeholder', !chosen.length);
            text.textContent = !chosen.length ? `Pilih ${unit}`
                : chosen.length === opts.length ? `Semua ${unit}`
                : chosen.length === 1 ? chosen[0].text
                : chosen.slice(0, 2).map(o => o.text).join(', ') + (chosen.length > 2 ? ', ...' : '');
            badge.hidden = chosen.length < 2;
            badge.textContent = chosen.length === opts.length ? `${chosen.length} (semua)` : chosen.length;
            root.querySelector('.rr-mp-sel').textContent = `${chosen.length} dari ${opts.length} dipilih`;
            root.closest('.rr-field')?.classList.remove('has-error');
        };
        const visibleRows = () => rows.filter(r => !r.classList.contains('is-hidden'));
        const filter = () => {
            const q = search.value.trim().toLowerCase();
            rows.forEach(r => r.classList.toggle('is-hidden', !!q && !opts[r.dataset.i].text.toLowerCase().includes(q)));
            root.querySelector('.rr-mp-nomatch').hidden = !opts.length || visibleRows().length > 0;
            allBtn.textContent = q ? 'Pilih hasil cari' : 'Pilih semua';
        };
        const open = show => {
            panel.hidden = !show;
            toggle.setAttribute('aria-expanded', show ? 'true' : 'false');
            if (show) {
                Object.values(pickers).forEach(p => p !== api && p.open(false));
                search.value = ''; filter();
                setTimeout(() => search.focus(), 0);
            }
        };

        toggle.addEventListener('click', () => open(panel.hidden));
        search.addEventListener('input', filter);
        search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); }); // jangan kirim form
        rows.forEach(r => r.querySelector('input').addEventListener('change', e => { opts[r.dataset.i].selected = e.target.checked; render(); }));
        allBtn.addEventListener('click', () => { visibleRows().forEach(r => { opts[r.dataset.i].selected = true; }); render(); });
        root.querySelector('[data-act="none"]').addEventListener('click', () => { opts.forEach(o => { o.selected = false; }); render(); });
        root.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) { open(false); toggle.focus(); } });
        document.addEventListener('click', e => { if (!root.contains(e.target)) open(false); });

        const api = { open, render, clear: () => { opts.forEach(o => { o.selected = false; }); render(); }, count: () => opts.filter(o => o.selected).length, total: opts.length, unit };
        pickers[select.id] = api;
        render();
    });

    // ───────────── Validasi & filter ─────────────
    const form = document.getElementById('parameterSearch');
    const HAS_DEALER = !!pickers.kd_dealer;
    const LABELS = { ...(HAS_DEALER ? { kd_dealer: 'Dealer' } : {}), kd_model: 'Model', tahun: 'Tahun', uio: 'UIO', category_customer: 'Category customer', including_vin: 'Termasuk VIN dijual dealer lain' };
    const valueOf = name => ({
        kd_dealer: HAS_DEALER ? pickers.kd_dealer.count() : 0,
        kd_model: pickers.kd_model.count(),
        including_vin: form.querySelector('input[name="including_vin"]:checked')?.value || '',
    })[name] ?? form.elements[name]?.value;

    const showError = html => { $('#rr-error').html(html).prop('hidden', !html); };
    const markErrors = fields => {
        document.querySelectorAll('.rr-field').forEach(f => f.classList.toggle('has-error', fields.includes(f.dataset.field)));
        if (!fields.length) { showError(''); return; }
        showError(`<i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>Lengkapi filter: <strong>${fields.map(f => esc(LABELS[f] || f)).join(', ')}</strong>.</span>`);
    };
    $(form).on('change', 'select, input[type=radio]', function () { this.closest('.rr-field')?.classList.remove('has-error'); });

    const selectedText = id => $(`#${id} option:selected`).text();
    const renderChips = () => {
        const p = pickers;
        const chip = t => `<span class="rr-chip">${esc(t)}</span>`;
        const many = (k) => p[k].count() === p[k].total ? `Semua ${p[k].unit}` : `${p[k].count()} ${p[k].unit}`;
        $('#rr-chips').html([
            HAS_DEALER ? many('kd_dealer') : DEALER_NAME, many('kd_model'), 'Tahun ' + valueOf('tahun'), selectedText('uio'),
            selectedText('category_customer'), 'VIN dealer lain: ' + (valueOf('including_vin') === 'yes' ? 'Ya' : 'Tidak'),
        ].filter(Boolean).map(chip).join(''));
    };

    const setState = (kind, title, desc) => {
        const icon = { empty: 'bi-bar-chart', loading: '', error: 'bi-exclamation-triangle', nodata: 'bi-inbox' }[kind];
        $('#rr-output').prop('hidden', true);
        $('#rr-state').prop('hidden', false).toggleClass('is-error', kind === 'error').html(`
            <span class="rr-state-icon" aria-hidden="true">${kind === 'loading'
                ? '<span class="spinner-border spinner-border-sm"></span>' : `<i class="bi ${icon}"></i>`}</span>
            <strong>${esc(title)}</strong><span>${desc}</span>`);
    };

    $('#btn-reset').on('click', () => {
        form.reset();
        Object.values(pickers).forEach(p => p.clear());
        markErrors([]);
        $('#rr-chips').empty();
        setState('empty', 'Belum ada laporan', 'Atur filter di atas, lalu klik <b>Tampilkan laporan</b>.');
    });

    // ───────────── Ambil laporan ─────────────
    let detail = { visit: [], uio: [], gap: [] };
    const btn = $('#search-report');
    const btnHtml = btn.html();

    form.addEventListener('submit', () => {
        const missing = Object.keys(LABELS).filter(f => !valueOf(f));
        markErrors(missing);
        if (missing.length) return;

        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Memuat...');
        setState('loading', 'Menyiapkan laporan', 'Mohon tunggu, data sedang dihitung.');
        detail = { visit: [], uio: [], gap: [] };

        axios.post(RETRIEVE_URL, new FormData(form), { headers: { 'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value } })
            .then(res => {
                if (!res.data.status) {
                    const errs = res.data.errors || {};
                    const fields = Object.keys(errs).map(k => k.replace(/\[\]$/, ''));
                    markErrors(fields.length ? fields : []);
                    if (!fields.length) showError('<i class="bi bi-exclamation-circle"></i><span>' + esc(res.data.message || 'Laporan gagal dimuat.') + '</span>');
                    setState('empty', 'Belum ada laporan', 'Perbaiki filter yang ditandai, lalu coba lagi.');
                    return;
                }

                const r = res.data.reportRetention || {};
                detail = { visit: r.resultDetailCustomerVisit || [], uio: r.resultDetailUio || [], gap: r.resultDetailGap || [] };
                renderChips();
                renderReport(r.resultSummaryReport || []);
            })
            .catch(() => {
                setState('error', 'Laporan gagal dimuat', 'Terjadi kesalahan atau koneksi terputus. Silakan coba lagi.');
            })
            .finally(() => btn.prop('disabled', false).html(btnHtml));
    });

    // ───────────── Tabel hasil (baris = metrik, kolom = bulan) ─────────────
    const METRICS = [
        { key: 'customer_visit', label: 'Customer Visit', icon: 'bi-person-check', detail: 'visit' },
        { key: 'uio', label: 'UIO', icon: 'bi-car-front', detail: 'uio' },
        { key: 'service_retention', label: 'Service Retention', icon: 'bi-graph-up-arrow' },
        { key: 'gap', label: 'GAP', icon: 'bi-dash-circle', detail: 'gap' },
    ];

    function renderReport(rows) {
        if (!rows.length) {
            setState('nodata', 'Tidak ada data', 'Tidak ada data untuk filter ini. Coba ubah filter.');
            return;
        }

        $('#rr-head').html('<th scope="col">Metrik</th>' + rows.map(item => {
            const range = (item.rangePeriode || '').replace(/\r?\n/g, ' ');
            return `<th scope="col" title="${esc(range)}">${esc(item.bulan)}</th>`;
        }).join(''));

        $('#report-body').html(METRICS.map(m => `
            <tr class="${m.key === 'service_retention' ? 'is-retention' : ''}">
                <th scope="row"><i class="bi ${m.icon}" aria-hidden="true"></i>${m.label}</th>
                ${rows.map(item => `<td>${cell(m, item)}</td>`).join('')}
            </tr>`).join(''));

        $('#rr-state').prop('hidden', true);
        $('#rr-output').prop('hidden', false);
    }

    function cell(m, item) {
        if (m.key === 'service_retention') {
            const pct = Number(item.service_retention ?? 0);
            const val = pct.toLocaleString('id-ID', { maximumFractionDigits: 2 });
            return `<span class="rr-ret"><b>${val}%</b><span class="rr-bar" aria-hidden="true"><span style="width:${Math.max(0, Math.min(100, pct))}%"></span></span></span>`;
        }
        const range = (item.rangePeriode || '').replace(/\r?\n/g, ' ');
        return `<button type="button" class="rr-link" data-detail="${m.detail}" data-bulan="${esc(item.bulan)}"
                    title="Lihat detail ${esc(m.label)} ${esc(item.bulan)}${m.key === 'uio' && range ? ' (' + esc(range) + ')' : ''}">${fmtNum(item[m.key])}</button>`;
    }

    // ───────────── Modal detail ─────────────
    const DETAIL = {
        visit: {
            title: 'Customer Visit', match: (it, b) => it.rangePeriode === b, sortBy: 'tanggal_service', descending: true, order: [],
            columns: ['#', 'VIN', 'Dealer Sold', 'Tanggal Service', 'Dealer Service', 'Category 1', 'Permintaan Pelanggan'],
            center: [0, 1, 3, 5],
            row: (it, i) => [i + 1, `<code>${esc(it.no_vin)}</code>`, esc(it.dealer_sold), fmtDate(it.tanggal_service), esc(it.dealer_service), esc(it.category_1), esc(it.permintaan_pelanggan)],
        },
        uio: {
            title: 'UIO', match: (it, b) => it.periode === b, sortBy: 'tanggal_faktur', order: [],
            columns: ['#', 'VIN', 'Tanggal Handover', 'Model', 'Dealer'],
            center: [0, 1, 2, 3],
            row: (it, i) => [i + 1, `<code>${esc(it.fk_vin)}</code>`, fmtDate(it.tanggal_faktur), esc(it.nm_model), esc(it.nm_dealer)],
        },
        gap: {
            title: 'GAP', match: (it, b) => it.rangePeriode === b, sortBy: 'tanggal_faktur', order: [[1, 'asc']],
            columns: ['#', 'VIN', 'Tanggal Faktur', 'Model', 'Dealer (Sold)', 'Tanggal Last Service', 'Dealer (Service)'],
            center: [0, 1, 2, 3, 5],
            row: (it, i) => [i + 1, `<code>${esc(it.fk_vin)}</code>`, fmtDate(it.tanggal_faktur), esc(it.nm_model), esc(it.nm_dealer), fmtDate(it.tgl_last_service), esc(it.nm_dealer_service)],
        },
    };

    const modalEl = document.getElementById('rr-detail-modal');
    // bootstrap.bundle dimuat layout setelah konten halaman → instance modal dibuat saat dibutuhkan
    const modal = { show: () => bootstrap.Modal.getOrCreateInstance(modalEl).show() };
    let dt = null, pending = null;

    $('#report-body').on('click', '.rr-link', function () {
        const cfg = DETAIL[this.dataset.detail];
        const bulan = this.dataset.bulan;
        const items = detail[this.dataset.detail]
            .filter(it => cfg.match(it, bulan))
            .sort((a, b) => String(a[cfg.sortBy] || '').localeCompare(String(b[cfg.sortBy] || '')));
        if (cfg.descending) items.reverse();

        $('#rr-detail-eyebrow').text('Detail ' + cfg.title);
        $('#rr-detail-title').text(bulan);
        $('#rr-detail-sub').text(items.length.toLocaleString('id-ID') + ' VIN');
        $('#rr-detail-body').html('<table class="table table-sm table-hover w-100"></table>');
        pending = { cfg, bulan, rows: items.map(cfg.row) };
        modal.show();
    });

    // DataTables dibuat setelah modal tampil agar lebar kolom benar
    modalEl.addEventListener('shown.bs.modal', () => {
        if (!pending) return;
        const { cfg, bulan, rows } = pending;
        pending = null;
        dt = $('#rr-detail-body table').DataTable({
            data: rows,
            columns: cfg.columns.map((t, i) => ({ title: t, className: cfg.center.includes(i) ? 'text-center' : '' })),
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            order: cfg.order,
            // Kolom "#" = nomor urut tampilan (1..N), bukan nilai tetap, jadi selalu berurutan walau data diurutkan/dicari
            columnDefs: [{ targets: 0, orderable: false, searchable: false }],
            drawCallback: function () {
                const api = this.api();
                const start = api.page.info().start;
                api.column(0, { page: 'current' }).nodes().each((cell, i) => { cell.textContent = start + i + 1; });
            },
            scrollX: true,
            scrollY: Math.max(240, window.innerHeight - 320) + 'px',
            scrollCollapse: true,
            autoWidth: false,
            dom: "<'d-flex flex-wrap align-items-center gap-2 mb-2'l<'ms-auto'B>f>" + 't' +
                 "<'d-flex flex-wrap align-items-center gap-2 mt-2'i<'ms-auto'p>>",
            buttons: {
                // Tanpa class bawaan btn-secondary (latar abu-abu membuat tombol outline tidak terbaca)
                dom: { button: { className: 'btn btn-sm' } },
                buttons: [
                    { extend: 'copy', text: '<i class="bi bi-clipboard"></i> Copy', className: 'btn-outline-secondary' },
                    { extend: 'excel', text: '<i class="bi bi-file-earmark-excel"></i> Excel', className: 'btn-outline-success', title: `Detail ${cfg.title} - ${bulan}` },
                ],
            },
            language: {
                search: 'Cari:', lengthMenu: '_MENU_ per halaman', info: '_START_–_END_ dari _TOTAL_ VIN',
                infoEmpty: 'Tidak ada data', infoFiltered: '(dari _MAX_)', zeroRecords: 'Tidak ada data yang cocok',
                emptyTable: 'Tidak ada VIN untuk periode ini.', paginate: { previous: '&lsaquo;', next: '&rsaquo;' },
            },
        });
        // Samakan lebar header (scrollX) dengan isi setelah tabel tergambar
        requestAnimationFrame(() => dt && dt.columns.adjust());
    });
    window.addEventListener('resize', () => dt && dt.columns.adjust());
    modalEl.addEventListener('hidden.bs.modal', () => { if (dt) { dt.destroy(); dt = null; } $('#rr-detail-body').empty(); });
})();
</script>
@endunless
