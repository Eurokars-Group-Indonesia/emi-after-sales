{{--
    Isi halaman Home WRS Connect After Sales (ATPM & Dealer). Style: .ah-* di assets/css/afsel-ui.css.
    Param:
      $portal : 'ATPM' / 'Dealer'
      $menus  : tree menu RBAC user yang login (akses cepat = semua menu yang punya halaman, selain Home)
      $can    : flag permission (lihat controller Home masing-masing)
      $stats  : AfselHomeStatsService::atpm() / dealer(), null = tidak boleh / gagal dimuat
      $sync   : (ATPM) AfselHomeStatsService::syncStatus()
--}}
@php
    $isDealer = $portal === 'Dealer';
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $link = fn (string $route) => Route::has($route) ? route($route) : null;

    // Akses cepat: dikelompokkan per menu utama; icon menu anak yang kosong ikut icon induk terdekat.
    // Halaman Home sendiri tidak ditampilkan.
    $quickGroups = [];
    $collect = function ($items, ?string $path, ?string $icon, string $groupKey) use (&$collect, &$quickGroups) {
        foreach ($items as $m) {
            $ownIcon = $m->icon ?: $icon;
            $isHome = $m->route_name && (str_ends_with($m->route_name, '.home') || request()->routeIs($m->route_name));
            $url = $m->url ?: (($m->route_name && Route::has($m->route_name)) ? route($m->route_name) : null);
            if ($url && !$isHome) {
                $quickGroups[$groupKey]['items'][] = ['label' => $m->label, 'url' => $url, 'icon' => $ownIcon, 'path' => $path];
            }
            if ($m->children && $m->children->count()) {
                $collect($m->children, $path ? $path . ' › ' . $m->label : $m->label, $ownIcon, $groupKey);
            }
        }
    };
    foreach ($menus ?? collect() as $top) {
        $key = 'm' . $top->id;
        $quickGroups[$key] = ['label' => $top->label, 'icon' => $top->icon, 'items' => []];
        $collect(collect([$top]), null, $top->icon, $key);
        // path tanpa nama grup (sudah jadi judul)
        foreach ($quickGroups[$key]['items'] as &$it) {
            $it['path'] = $it['path'] === $top->label ? null : preg_replace('/^' . preg_quote($top->label, '/') . ' › /', '', (string) $it['path']);
        }
        unset($it);
    }
    $quickGroups = array_values(array_filter($quickGroups, fn ($g) => count($g['items'])));
    $quickCount = array_sum(array_map(fn ($g) => count($g['items']), $quickGroups));

    $role = afsel_role();
    $now = now()->locale('id');
    $hour = (int) $now->format('G');
    $greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));

    $mtd = $stats['mtd'] ?? null;
    $delta = $mtd['delta'] ?? null;
    $days = \App\Services\Afsel\AfselHomeStatsService::RECENT_DAYS;

    // Kartu angka
    $kpis = [];
    if ($stats) {
        $deltaHtml = $delta === null ? null : [
            'class' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat'),
            'icon'  => $delta > 0 ? 'bi-arrow-up-right' : ($delta < 0 ? 'bi-arrow-down-right' : 'bi-dash'),
            'text'  => ($delta > 0 ? '+' : '') . str_replace('.', ',', (string) $delta) . '%',
        ];

        if (!$isDealer || $can['service']) {
            $kpis[] = ['icon' => 'bi-wrench-adjustable', 'label' => 'Service ' . $days . ' hari terakhir', 'value' => $fmt($mtd['current']),
                'delta' => $deltaHtml, 'foot' => 'vs ' . $fmt($mtd['previous']) . ' pada ' . $days . ' hari sebelumnya', 'accent' => true,
                'url' => $isDealer ? $link('aftersales.dealer.service.service-data') : ($can['service_dashboard'] ? $link('aftersales.atpm.vehicle_service_dashboard') : null)];
            $kpis[] = ['icon' => 'bi-graph-up', 'label' => 'Service 12 bulan', 'value' => $fmt($stats['service_12m']),
                'foot' => 'Rata-rata ' . $fmt(round($stats['service_12m'] / max(count($stats['trend']), 1))) . ' / bulan'];
        }
        if (!$isDealer || $can['customer']) {
            $kpis[] = ['icon' => 'bi-people', 'label' => $isDealer ? 'Customer dealer' : 'Total customer', 'value' => $fmt($stats['customers']),
                'foot' => $isDealer ? 'Terdaftar di dealer Anda' : 'Seluruh dealer',
                'url' => $isDealer ? $link('aftersales.dealer.customer.customer-data') : null];
        }
        if ($isDealer && $can['personel']) {
            $kpis[] = ['icon' => 'bi-person-badge', 'label' => 'Personel aktif', 'value' => $fmt($stats['personel_active']),
                'foot' => 'dari ' . $fmt($stats['personel_total']) . ' personel terdaftar', 'url' => $link('aftersales.dealer.personel.dealer-personel')];
        }
        if (!$isDealer) {
            $kpis[] = ['icon' => 'bi-buildings', 'label' => 'Dealer aktif', 'value' => $fmt($stats['dealers_active']),
                'foot' => 'dari ' . $fmt($stats['dealers_total']) . ' dealer terdaftar'];
        }
    }

    $showTrend = $stats && (!$isDealer || $can['service']);
    $syncClass = fn (?string $s) => match (true) {
        $s === null => 'none',
        in_array($s, ['SUCCESS', 'DONE', 'COMPLETED'], true) => 'ok',
        in_array($s, ['RUNNING', 'QUEUED', 'PENDING', 'PROCESSING'], true) => 'run',
        in_array($s, ['FAILED', 'ERROR'], true) => 'fail',
        default => 'warn',
    };
@endphp

<div class="ah">
    {{-- ── Hero ── --}}
    <section class="ah-hero">
        <div class="ah-hero-main">
            <div class="ah-hero-eyebrow">WRS Connect After Sales &middot; {{ $portal }}</div>
            <h1 class="ah-hero-title">{{ $greeting }}, {{ session('user.name') }}</h1>
            <p class="ah-hero-sub">
                @if ($isDealer && session('user.nm_dealer'))
                    <i class="bi bi-buildings"></i> {{ session('user.nm_dealer') }}
                    @if (session('user.kd_dealer') && session('user.kd_dealer') !== session('user.nm_dealer'))
                        <span class="ah-hero-code">{{ session('user.kd_dealer') }}</span>
                    @endif
                @else
                    Ringkasan aktivitas after sales Mazda. Cari menu cepat di sidebar dengan menekan <kbd>/</kbd>.
                @endif
            </p>
            <div class="ah-hero-meta">
                <span class="ah-pill"><i class="bi bi-person"></i>{{ session('user.username') }}</span>
                @if ($role)
                    <span class="ah-pill"><i class="bi bi-shield-check"></i>{{ $role->name }}</span>
                @endif
                <span class="ah-pill"><i class="bi bi-grid"></i>{{ $quickCount }} menu tersedia</span>
            </div>
        </div>
        <div class="ah-hero-date" aria-label="Tanggal hari ini">
            <span class="ah-hero-day">{{ $now->translatedFormat('l') }}</span>
            <span class="ah-hero-num">{{ $now->format('d') }}</span>
            <span class="ah-hero-month">{{ $now->translatedFormat('F Y') }}</span>
        </div>
    </section>

    {{-- ── Kartu angka ── --}}
    @if (count($kpis))
        <section class="ah-kpis" aria-label="Ringkasan">
            @foreach ($kpis as $k)
                @php $tag = !empty($k['url']) ? 'a' : 'div'; @endphp
                <{{ $tag }} @if ($tag === 'a') href="{{ $k['url'] }}" @endif class="ah-kpi {{ !empty($k['accent']) ? 'is-accent' : '' }}">
                    <span class="ah-kpi-icon" aria-hidden="true"><i class="bi {{ $k['icon'] }}"></i></span>
                    <span class="ah-kpi-label">{{ $k['label'] }}</span>
                    <span class="ah-kpi-value">
                        {{ $k['value'] }}
                        @if (!empty($k['delta']))
                            <span class="ah-delta {{ $k['delta']['class'] }}" title="Dibanding {{ $days }} hari sebelumnya">
                                <i class="bi {{ $k['delta']['icon'] }}"></i>{{ $k['delta']['text'] }}
                            </span>
                        @endif
                    </span>
                    <span class="ah-kpi-foot">{{ $k['foot'] }}</span>
                    @if ($tag === 'a')
                        <i class="bi bi-arrow-right ah-kpi-go" aria-hidden="true"></i>
                    @endif
                </{{ $tag }}>
            @endforeach
        </section>
    @elseif ($stats === null && ($can['service'] ?? false))
        <div class="ah-note"><i class="bi bi-exclamation-circle"></i>Ringkasan data belum bisa dimuat. Coba muat ulang halaman beberapa saat lagi.</div>
    @endif

    {{-- ── Tren & panel samping ── --}}
    @if ($showTrend)
        <section class="ah-row">
            <div class="ah-card ah-card-chart">
                <div class="ah-card-head">
                    <div>
                        <h2 class="ah-card-title">Tren service 12 bulan</h2>
                        <div class="ah-card-sub">Jumlah service per bulan{{ $isDealer ? ' di dealer Anda' : ' seluruh dealer' }} &middot; bulan berjalan s/d hari ini</div>
                    </div>
                </div>
                <div class="ah-chart">
                    <canvas id="ah-trend" role="img"
                            aria-label="Diagram batang jumlah service per bulan, {{ $stats['trend'][0]['label'] }} sampai {{ end($stats['trend'])['label'] }}"></canvas>
                </div>
            </div>

            <div class="ah-card ah-card-side">
                @if ($isDealer)
                    <div class="ah-card-head">
                        <div>
                            <h2 class="ah-card-title">Service terakhir</h2>
                            <div class="ah-card-sub">
                                @if ($stats['last_service'])
                                    Update terakhir {{ \Illuminate\Support\Carbon::parse($stats['last_service'])->locale('id')->translatedFormat('d M Y') }}
                                @else
                                    Belum ada data service
                                @endif
                            </div>
                        </div>
                    </div>
                    @if (count($stats['recent']))
                        <ul class="ah-list">
                            @foreach ($stats['recent'] as $r)
                                <li class="ah-list-item">
                                    <span class="ah-list-icon" aria-hidden="true"><i class="bi bi-car-front"></i></span>
                                    <span class="ah-list-text">
                                        <span class="ah-list-title">{{ $r['nomor_polisi'] ?: '-' }}</span>
                                        <span class="ah-list-sub">{{ collect([$r['nm_model'], $r['nama_customer']])->filter()->implode(' · ') ?: '-' }}</span>
                                    </span>
                                    <span class="ah-list-end">
                                        <span class="ah-list-date">{{ \Illuminate\Support\Carbon::parse($r['tanggal_faktur'])->format('d/m/Y') }}</span>
                                        @if ($r['service_type'])
                                            <span class="ah-tag">{{ $r['service_type'] }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="ah-empty-sm"><i class="bi bi-inbox"></i>Belum ada service.</div>
                    @endif
                    @if ($url = $link('aftersales.dealer.service.service-data'))
                        <a href="{{ $url }}" class="ah-card-link">Lihat semua data service <i class="bi bi-arrow-right"></i></a>
                    @endif
                @else
                    <div class="ah-card-head">
                        <div>
                            <h2 class="ah-card-title">Top 5 dealer</h2>
                            <div class="ah-card-sub">Jumlah service {{ $days }} hari terakhir</div>
                        </div>
                    </div>
                    @if (count($stats['top_dealers']))
                        @php $max = max(array_column($stats['top_dealers'], 'total')) ?: 1; @endphp
                        <ol class="ah-rank">
                            @foreach ($stats['top_dealers'] as $i => $d)
                                <li class="ah-rank-item">
                                    <span class="ah-rank-no">{{ $i + 1 }}</span>
                                    <span class="ah-rank-body">
                                        <span class="ah-rank-row">
                                            <span class="ah-rank-name" title="{{ $d['nm_dealer'] }}">{{ $d['nm_dealer'] }}</span>
                                            <span class="ah-rank-val">{{ $fmt($d['total']) }}</span>
                                        </span>
                                        <span class="ah-bar" aria-hidden="true"><span style="width: {{ round($d['total'] / $max * 100) }}%"></span></span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <div class="ah-empty-sm"><i class="bi bi-inbox"></i>Belum ada service {{ $days }} hari terakhir.</div>
                    @endif
                    @if ($can['service_dashboard'] && ($url = $link('aftersales.atpm.vehicle_service_dashboard')))
                        <a href="{{ $url }}" class="ah-card-link">Buka dashboard service <i class="bi bi-arrow-right"></i></a>
                    @endif
                @endif
            </div>
        </section>
    @endif

    {{-- ── Status sinkronisasi (ATPM) ── --}}
    @if (!empty($sync))
        <section class="ah-section">
            <h2 class="ah-section-title"><i class="bi bi-arrow-repeat"></i>Status sinkronisasi</h2>
            <div class="ah-sync-grid">
                @foreach ($sync as $s)
                    @php $cls = $syncClass($s['status']); $url = $link($s['route']); $tag = $url ? 'a' : 'div'; @endphp
                    <{{ $tag }} @if ($url) href="{{ $url }}" @endif class="ah-sync is-{{ $cls }}">
                        <span class="ah-sync-dot" aria-hidden="true"></span>
                        <span class="ah-sync-text">
                            <span class="ah-sync-label">{{ $s['label'] }}</span>
                            <span class="ah-sync-time">
                                @if ($s['at'])
                                    <span title="{{ $s['at']->format('d-m-Y H:i') }}">{{ $s['at']->locale('id')->diffForHumans() }}</span>
                                @else
                                    Belum pernah dijalankan
                                @endif
                            </span>
                        </span>
                        <span class="ah-sync-status">{{ $s['status'] ?? '—' }}</span>
                    </{{ $tag }}>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ── Akses cepat ── --}}
    <section class="ah-section">
        <h2 class="ah-section-title"><i class="bi bi-lightning-charge"></i>Akses cepat</h2>
        @if ($quickCount)
            <div class="ah-quick-groups">
                @foreach ($quickGroups as $g)
                    <div class="ah-quick-block">
                        <h3 class="ah-quick-head">
                            <span class="ah-quick-head-icon" aria-hidden="true"><i class="{{ $g['icon'] ?: 'bi bi-folder2' }}"></i></span>
                            {{ $g['label'] }}
                            <span class="ah-quick-count">{{ count($g['items']) }}</span>
                        </h3>
                        <div class="ah-quick-grid">
                            @foreach ($g['items'] as $q)
                                <a href="{{ $q['url'] }}" class="ah-quick">
                                    <span class="ah-quick-icon" aria-hidden="true"><i class="{{ $q['icon'] ?: 'bi bi-box-arrow-up-right' }}"></i></span>
                                    <span class="ah-quick-text">
                                        <span class="ah-quick-label">{{ $q['label'] }}</span>
                                        @if ($q['path'])
                                            <span class="ah-quick-group">{{ $q['path'] }}</span>
                                        @endif
                                    </span>
                                    <i class="bi bi-chevron-right ah-quick-go" aria-hidden="true"></i>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="ah-empty">
                <i class="bi bi-inbox"></i>
                Belum ada menu untuk role Anda. Hubungi administrator WRS Connect After Sales.
            </div>
        @endif
    </section>
</div>

@if ($showTrend)
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const el = document.getElementById('ah-trend');
            if (!el || typeof Chart === 'undefined') return;

            const trend = @json($stats['trend']);
            const last = trend.length - 1;
            const nf = new Intl.NumberFormat('id-ID');
            const css = getComputedStyle(document.documentElement);
            const ink = (css.getPropertyValue('--mz-ink') || '#1b2027').trim();
            const red = (css.getPropertyValue('--mz-red') || '#a6192e').trim();

            new Chart(el, {
                type: 'bar',
                data: {
                    labels: trend.map(t => t.label),
                    datasets: [{
                        data: trend.map(t => t.total),
                        backgroundColor: trend.map((t, i) => i === last ? red : 'rgba(27, 32, 39, .78)'),
                        hoverBackgroundColor: trend.map((t, i) => i === last ? '#d42a45' : ink),
                        borderRadius: 6,
                        maxBarThickness: 38,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 600 },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#121519', padding: 10, displayColors: false,
                            callbacks: {
                                title: items => items[0].label + (items[0].dataIndex === last ? ' (berjalan)' : ''),
                                label: item => nf.format(item.parsed.y) + ' service',
                            },
                        },
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: '#6b747d', font: { size: 11 } } },
                        y: { beginAtZero: true, grid: { color: '#eef0f2' }, border: { display: false },
                             ticks: { color: '#6b747d', font: { size: 11 }, callback: v => nf.format(v) } },
                    },
                },
            });
        })();
    </script>
@endif
