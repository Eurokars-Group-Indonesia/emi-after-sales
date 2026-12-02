<?php

namespace App\Services\Afsel;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Angka ringkasan untuk halaman Home After Sales (ATPM & Dealer).
 * Service = baris tblkpi (tanggal service = tblkpi.tanggal_faktur), dibatasi s/d hari ini
 * karena ada data dengan tanggal di masa depan (salah input).
 * Hasil di-cache 10 menit (key memuat tanggal hari ini) → query berat (count tblcustomer) tidak jalan tiap buka Home.
 * Jika query gagal, Home tetap tampil tanpa angka (null), error dicatat di log.
 */
class AfselHomeStatsService
{
    private const TTL = 600;
    private const MONTHS = 12;
    /** Periode "terkini" untuk kartu service & top dealer (rolling, tidak kosong di awal bulan). */
    public const RECENT_DAYS = 30;

    /** Ringkasan seluruh dealer untuk Home ATPM. */
    public function atpm(): ?array
    {
        return $this->remember('atpm', function () {
            [$trend, $mtd] = $this->serviceTrend(null);

            $dealers = DB::table('tbldealer')->selectRaw('count(*) as total, sum(is_active = 1) as active')->first();

            $top = DB::table('tblkpi')
                ->whereBetween('tanggal_faktur', [now()->subDays(self::RECENT_DAYS - 1)->startOfDay(), now()->endOfDay()])
                ->whereNotNull('fk_dealer')
                ->groupBy('fk_dealer')
                ->orderByDesc('total')
                ->limit(5)
                ->get(['fk_dealer', DB::raw('count(*) as total')]);
            $names = DB::table('tbldealer')->whereIn('kd_dealer', $top->pluck('fk_dealer'))->pluck('nm_dealer', 'kd_dealer');

            return [
                'trend'          => $trend,
                'mtd'            => $mtd,
                'service_12m'    => array_sum(array_column($trend, 'total')),
                'customers'      => DB::table('tblcustomer')->count(),
                'dealers_active' => (int) $dealers->active,
                'dealers_total'  => (int) $dealers->total,
                'top_dealers'    => $top->map(fn ($r) => [
                    'kd_dealer' => (string) $r->fk_dealer,
                    'nm_dealer' => $names[$r->fk_dealer] ?? (string) $r->fk_dealer,
                    'total'     => (int) $r->total,
                ])->all(),
            ];
        });
    }

    /** Ringkasan satu dealer untuk Home Dealer. */
    public function dealer(string $kdDealer): ?array
    {
        return $this->remember('dealer_' . md5($kdDealer), function () use ($kdDealer) {
            [$trend, $mtd] = $this->serviceTrend($kdDealer);

            $personel = DB::table('afsel_dealer_personel')->where('fk_dealer', $kdDealer)
                ->selectRaw('count(*) as total, sum(is_active = 1) as active')->first();

            return [
                'trend'           => $trend,
                'mtd'             => $mtd,
                'service_12m'     => array_sum(array_column($trend, 'total')),
                'customers'       => DB::table('tblcustomer')->where('fk_dealer', $kdDealer)->count(),
                'personel_active' => (int) $personel->active,
                'personel_total'  => (int) $personel->total,
                'last_service'    => DB::table('tblkpi')->where('fk_dealer', $kdDealer)
                    ->where('tanggal_faktur', '<=', now()->endOfDay())->max('tanggal_faktur'),
                'recent'          => DB::table('tblkpi as k')
                    ->leftJoin('tblcustomer as c', 'c.kd_customer', '=', 'k.fk_customer')
                    ->leftJoin('tblmodel as m', 'm.kd_model', '=', 'c.fk_model')
                    ->where('k.fk_dealer', $kdDealer)
                    ->where('k.tanggal_faktur', '<=', now()->endOfDay())
                    ->orderByDesc('k.tanggal_faktur')
                    ->limit(6)
                    ->get(['k.tanggal_faktur', 'k.service_type', 'c.nomor_polisi', 'c.nama_customer', 'm.nm_model'])
                    ->map(fn ($r) => (array) $r)->all(),
            ];
        });
    }

    /**
     * Status sinkronisasi terakhir per job (hanya yang boleh dilihat user). Tidak di-cache: harus selalu terbaru.
     * @param array<string, bool> $allowed  key job => boleh dilihat
     */
    public function syncStatus(array $allowed): array
    {
        $jobs = [
            'wrs_inventory' => ['label' => 'WRS Sales · Inventory', 'route' => 'aftersales.atpm.sync_wrs.inventory',
                'query' => fn () => DB::table('tr_sync_wrs_log')->where('job_code', 'inventory')],
            'wrs_faktur'    => ['label' => 'WRS Sales · Faktur', 'route' => 'aftersales.atpm.sync_wrs.faktur',
                'query' => fn () => DB::table('tr_sync_wrs_log')->where('job_code', 'faktur')],
            'msi'           => ['label' => 'MSI (CSI)', 'route' => 'aftersales.atpm.sync_msi',
                'query' => fn () => DB::table('tr_sync_msi_log')],
            'initial'       => ['label' => 'Initial After Sales', 'route' => 'aftersales.atpm.sync_initial_aftersales',
                'query' => fn () => DB::table('tr_sync_initial_afsel_log')],
        ];

        $rows = [];
        foreach ($jobs as $key => $job) {
            if (empty($allowed[$key])) {
                continue;
            }
            try {
                $last = ($job['query'])()->orderByDesc('id')->first(['status', 'started_at', 'finished_at', 'date_created']);
            } catch (\Throwable $e) {
                Log::warning('[AfselHome] gagal membaca log sync ' . $key . ': ' . $e->getMessage());
                $last = null;
            }
            $at = $last ? ($last->finished_at ?? $last->started_at ?? $last->date_created) : null;

            $rows[] = [
                'label'  => $job['label'],
                'route'  => $job['route'],
                'status' => $last ? strtoupper((string) $last->status) : null,
                'at'     => $at ? Carbon::parse($at) : null,
            ];
        }

        return $rows;
    }

    /**
     * Jumlah service per bulan (12 bulan terakhir termasuk bulan berjalan) + perbandingan RECENT_DAYS hari terakhir
     * dengan RECENT_DAYS hari sebelumnya.
     * @return array{0: array<int, array{month: string, label: string, total: int}>, 1: array{current: int, previous: int, delta: ?float}}
     */
    private function serviceTrend(?string $kdDealer): array
    {
        $today = now();
        $from  = $today->copy()->startOfMonth()->subMonths(self::MONTHS - 1);

        $counts = DB::table('tblkpi')
            ->whereBetween('tanggal_faktur', [$from, $today->copy()->endOfDay()])
            ->when($kdDealer !== null, fn ($q) => $q->where('fk_dealer', $kdDealer))
            ->selectRaw("date_format(tanggal_faktur, '%Y-%m') as ym, count(*) as total")
            ->groupBy('ym')
            ->pluck('total', 'ym');

        $trend = [];
        for ($m = $from->copy(); $m <= $today; $m->addMonth()) {
            $trend[] = [
                'month' => $m->format('Y-m'),
                'label' => $m->locale('id')->translatedFormat('M y'),
                'total' => (int) ($counts[$m->format('Y-m')] ?? 0),
            ];
        }

        $count = fn (Carbon $start, Carbon $end) => DB::table('tblkpi')
            ->whereBetween('tanggal_faktur', [$start, $end])
            ->when($kdDealer !== null, fn ($q) => $q->where('fk_dealer', $kdDealer))
            ->count();
        $start    = $today->copy()->subDays(self::RECENT_DAYS - 1)->startOfDay();
        $current  = $count($start, $today->copy()->endOfDay());
        $previous = $count($start->copy()->subDays(self::RECENT_DAYS), $start->copy()->subSecond());

        return [$trend, [
            'current'  => $current,
            'previous' => $previous,
            'delta'    => $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null,
        ]];
    }

    private function remember(string $key, \Closure $callback): ?array
    {
        try {
            return Cache::remember('afsel_home_' . $key . '_' . now()->format('Ymd'), self::TTL, $callback);
        } catch (\Throwable $e) {
            Log::error('[AfselHome] gagal memuat ringkasan ' . $key . ': ' . $e->getMessage());

            return null;
        }
    }
}
