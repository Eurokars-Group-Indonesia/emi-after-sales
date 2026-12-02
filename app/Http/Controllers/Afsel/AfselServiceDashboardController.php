<?php

namespace App\Http\Controllers\Afsel;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * Vehicle > Vehicle Service > Dashboard (ATPM).
 * Jumlah service per dealer dari tblkpi (1 baris = 1 service yang diupload dealer / hasil sync WRS After Sales),
 * difilter tanggal service (tblkpi.tanggal_faktur). Klik bar → detail service dealer tersebut.
 */
class AfselServiceDashboardController extends Controller
{
    /** Label untuk service_type kosong / NULL. */
    private const EMPTY_TYPE = '(kosong)';

    public function index()
    {
        return view('aftersales.atpm.page_vehicle.service_dashboard', [
            'defaultFrom' => now()->subMonth()->toDateString(),   // default: 1 bulan terakhir
            'defaultTo'   => now()->toDateString(),
            // Semua dealer (termasuk non-aktif: data service lama tetap bisa dilihat), aktif di atas
            'dealers'     => DB::table('tbldealer')->orderByDesc('is_active')->orderBy('nm_dealer')
                ->get(['kd_dealer', 'nm_dealer', 'is_active']),
        ]);
    }

    /**
     * Data diagram: total service per dealer.
     *  - Tanpa pilihan dealer → hanya dealer yang punya data di rentang.
     *  - Dengan pilihan dealer (dealers[]) → hanya dealer itu, yang belum upload tetap tampil dengan total 0.
     * Memakai covering index tblkpi (tanggal_faktur, fk_dealer) → tidak membaca baris tblkpi.
     */
    public function chart(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $request->validate([
            'dealers'   => ['nullable', 'array', 'max:500'],
            'dealers.*' => ['string', 'max:50'],
        ]);
        $selected = array_values(array_unique(array_filter((array) $request->input('dealers', []), 'strlen')));

        $rows = DB::table('tblkpi')
            ->whereBetween('tanggal_faktur', [$from, $to])
            ->when($selected, fn ($q) => $q->whereIn('fk_dealer', $selected), fn ($q) => $q->whereNotNull('fk_dealer'))
            ->groupBy('fk_dealer')
            ->pluck(DB::raw('count(*) as total'), 'fk_dealer');

        foreach ($selected as $kd) {
            $rows[$kd] ??= 0;   // dealer dipilih tapi belum upload di rentang ini
        }

        $names = DB::table('tbldealer')->whereIn('kd_dealer', $rows->keys()->all())->pluck('nm_dealer', 'kd_dealer');

        $dealers = $rows->map(fn ($total, $kd) => [
            'kd_dealer' => (string) $kd,
            'nm_dealer' => $names[$kd] ?? null,
            'total'     => (int) $total,
        ])->sortBy([['total', 'desc'], ['kd_dealer', 'asc']])->values();

        return response()->json([
            'status'  => true,
            'from'    => substr($from, 0, 10),
            'to'      => substr($to, 0, 10),
            'total'   => $dealers->sum('total'),
            'dealers' => $dealers,
        ]);
    }

    /** Rincian jumlah service per kode service untuk satu dealer (chip filter di modal detail). */
    public function summary(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $dealer = $this->dealer($request);

        $types = DB::table('tblkpi')
            ->where('fk_dealer', $dealer)
            ->whereBetween('tanggal_faktur', [$from, $to])
            ->groupBy('service_type')
            ->get(['service_type', DB::raw('count(*) as total')])
            ->groupBy(fn ($r) => (string) $r->service_type === '' ? self::EMPTY_TYPE : (string) $r->service_type)
            ->map(fn ($items, $type) => ['type' => $type, 'total' => (int) $items->sum('total')])
            ->sortByDesc('total')->values();

        return response()->json(['status' => true, 'types' => $types, 'total' => $types->sum('total')]);
    }

    /** Detail service satu dealer di rentang tanggal (server-side DataTables). */
    public function detail(Request $request)
    {
        [$from, $to] = $this->range($request);
        $dealer = $this->dealer($request);
        $type   = $request->filled('service_type') ? (string) $request->input('service_type') : null;

        // Filter dasar (tanpa join) → dipakai juga untuk hitung total yang murah
        $base = fn ($q, string $p = '') => $q->where("{$p}fk_dealer", $dealer)
            ->whereBetween("{$p}tanggal_faktur", [$from, $to])
            ->when($type === self::EMPTY_TYPE, fn ($q) => $q->where(fn ($w) => $w->whereNull("{$p}service_type")->orWhere("{$p}service_type", '')))
            ->when($type !== null && $type !== self::EMPTY_TYPE, fn ($q) => $q->where("{$p}service_type", $type));

        $total = $base(DB::table('tblkpi'))->count();

        $query = $base(DB::table('tblkpi as k'), 'k.')
            ->leftJoin('tblcustomer as c', 'c.kd_customer', '=', 'k.fk_customer')
            ->leftJoin('tblmodel as m', 'm.kd_model', '=', 'c.fk_model')
            ->select([
                'k.kd_kpi', 'k.tanggal_faktur', 'k.service_type', 'k.customer_request',
                'c.nomor_polisi', 'c.no_vin', 'c.nama_customer', 'c.fk_model', 'm.nm_model',
            ]);

        $table = DataTables::of($query)->setTotalRecords($total);
        if (trim((string) $request->input('search.value', '')) === '') {
            $table->setFilteredRecords($total);   // tanpa pencarian → tidak perlu hitung ulang dengan join
        }

        return $table
            ->escapeColumns([])   // nilai mentah; semua kolom di-escape di JS (render esc()) → tidak dobel "&amp;amp;"
            ->addColumn('tanggal_display', fn ($r) => $r->tanggal_faktur ? Carbon::parse($r->tanggal_faktur)->format('d-m-Y') : null)
            ->make(true);
    }

    private function dealer(Request $request): string
    {
        $request->validate(['dealer' => ['required', 'string', 'max:50']], ['dealer.required' => 'Dealer wajib dipilih.']);

        return (string) $request->input('dealer');
    }

    /** @return array{0: string, 1: string} rentang tanggal_faktur (inklusif s/d 23:59:59) */
    private function range(Request $request): array
    {
        $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ], [
            'date_from.required'     => 'Tanggal mulai wajib diisi.',
            'date_to.required'       => 'Tanggal akhir wajib diisi.',
            'date_from.date_format'  => 'Tanggal mulai tidak valid.',
            'date_to.date_format'    => 'Tanggal akhir tidak valid.',
            'date_to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
        ]);

        return [$request->input('date_from') . ' 00:00:00', $request->input('date_to') . ' 23:59:59'];
    }
}
