<?php

namespace App\Http\Controllers\Afsel;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Administration > Vehicle > Model / Type / Color (ATPM After Sales) — daftar read only.
 * Data hasil Sync WRS Sales (Utility > Monitoring Sync WRS Sales > Sync Inventory), tidak diubah dari sini.
 *   Model : tblmodel   (permission vehicle-model.view)
 *   Type  : tbltype    (permission vehicle-type.view)
 *   Color : tblcolor   (permission vehicle-color.view)
 */
class AfselVehicleMasterController extends Controller
{
    public function model()
    {
        $typeCounts = DB::table('tbltype')->select('fk_model', DB::raw('count(*) as total'))
            ->groupBy('fk_model')->pluck('total', 'fk_model');

        $rows = DB::table('tblmodel')->orderBy('nm_model')->get()->map(fn ($m) => [
            'kd_model'        => $m->kd_model,
            'nm_model'        => $m->nm_model,
            'jenis_kendaraan' => $m->jenis_kendaraan,
            'model_year'      => $m->model_year,
            'engine_type'     => $m->engine_type,
            'vehicle_type'    => $m->vehicle_type,
            'wmi'             => $m->wmi,
            'type_count'      => (int) ($typeCounts[$m->kd_model] ?? 0),
            'is_wrs'          => (bool) $m->is_wrs,
            'is_wrs_aftersales' => (bool) $m->is_wrs_aftersales,
        ]);

        return $this->page('model', 'Model', 'tblmodel', $rows, [
            ['data' => 'kd_model', 'title' => 'Kode', 'type' => 'code'],
            ['data' => 'nm_model', 'title' => 'Nama Model', 'type' => 'strong'],
            ['data' => 'jenis_kendaraan', 'title' => 'Jenis Kendaraan'],
            ['data' => 'model_year', 'title' => 'Model Year', 'class' => 'text-center'],
            ['data' => 'engine_type', 'title' => 'Engine Type'],
            ['data' => 'vehicle_type', 'title' => 'Vehicle Type'],
            ['data' => 'wmi', 'title' => 'WMI'],
            ['data' => 'type_count', 'title' => 'Jumlah Type', 'type' => 'number', 'class' => 'text-end'],
        ], [
            ['column' => 'jenis_kendaraan', 'label' => 'Semua jenis kendaraan'],
        ]);
    }

    public function type()
    {
        $rows = DB::table('tbltype as t')
            ->leftJoin('tblmodel as m', 'm.kd_model', '=', 't.fk_model')
            ->leftJoin('tblsamsat_jenis as sj', 'sj.kd_samsat_jenis', '=', 't.fk_samsat_jenis')
            ->leftJoin('tblsamsat_model as sm', 'sm.kd_samsat_model', '=', 't.fk_samsat_model')
            ->leftJoin('tblsamsat_type as st', 'st.kd_samsat_type', '=', 't.fk_samsat_type')
            ->select('t.*', 'm.nm_model', 'sj.nm_samsat_jenis', 'sm.nm_samsat_model', 'st.nm_samsat_type')
            ->orderBy('m.nm_model')->orderBy('t.nm_type')
            ->get()
            ->map(fn ($t) => [
                'kd_type'      => $t->kd_type,
                'nm_type'      => $t->nm_type,
                'msc_code'     => $t->msc_code,
                'nm_model'     => $t->nm_model ?? $t->fk_model,
                'samsat'       => collect([$t->nm_samsat_jenis, $t->nm_samsat_model, $t->nm_samsat_type])->filter()->implode(' / '),
                'isi_silinder' => $t->isi_silinder,
                'fuel'         => $t->fuel,
                'harga'        => $t->harga !== null ? (float) $t->harga : null,
                'tpt'          => $t->tpt,
                'sut'          => $t->sut,
                'is_wrs'       => (bool) $t->is_wrs,
                'is_wrs_aftersales' => (bool) $t->is_wrs_aftersales,
            ]);

        return $this->page('type', 'Type', 'tbltype', $rows, [
            ['data' => 'kd_type', 'title' => 'Kode', 'type' => 'code'],
            ['data' => 'nm_type', 'title' => 'Nama Type', 'type' => 'strong'],
            ['data' => 'msc_code', 'title' => 'MSC Code', 'type' => 'code'],
            ['data' => 'nm_model', 'title' => 'Model'],
            ['data' => 'samsat', 'title' => 'Samsat (Jenis / Model / Type)'],
            ['data' => 'isi_silinder', 'title' => 'CC', 'class' => 'text-end'],
            ['data' => 'fuel', 'title' => 'Fuel'],
            ['data' => 'harga', 'title' => 'Harga', 'type' => 'money', 'class' => 'text-end'],
            ['data' => 'tpt', 'title' => 'TPT', 'visible' => false],
            ['data' => 'sut', 'title' => 'SUT', 'visible' => false],
        ], [
            ['column' => 'nm_model', 'label' => 'Semua model'],
            ['column' => 'fuel', 'label' => 'Semua fuel'],
        ]);
    }

    public function color()
    {
        $rows = DB::table('tblcolor')->orderBy('nm_color_global')->get()->map(fn ($c) => [
            'kd_color'        => $c->kd_color,
            'nm_color_id'     => $c->nm_color_id,
            'nm_color_global' => $c->nm_color_global,
            'is_wrs'          => (bool) $c->is_wrs,
            'is_wrs_aftersales' => (bool) $c->is_wrs_aftersales,
        ]);

        return $this->page('color', 'Color', 'tblcolor', $rows, [
            ['data' => 'kd_color', 'title' => 'Kode', 'type' => 'code'],
            ['data' => 'nm_color_global', 'title' => 'Nama Global', 'type' => 'strong'],
            ['data' => 'nm_color_id', 'title' => 'Nama (Indonesia)'],
        ]);
    }

    /**
     * @param array $columns kolom DataTables: data, title, type (code|strong|number|money), class, visible
     * @param array $filters dropdown filter dari nilai unik kolom: column, label
     */
    private function page(string $key, string $title, string $table, $rows, array $columns, array $filters = [])
    {
        // Status di WRS Sales (is_wrs ← is_active sumber) & dipakai After Sales — selalu di akhir
        $columns[] = ['data' => 'is_wrs', 'title' => 'Status WRS', 'type' => 'active', 'class' => 'text-center'];
        $columns[] = ['data' => 'is_wrs_aftersales', 'title' => 'After Sales', 'type' => 'yesno', 'class' => 'text-center'];

        foreach ($filters as &$f) {
            $f['options'] = $rows->pluck($f['column'])->filter(fn ($v) => $v !== null && $v !== '')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        }

        return view('aftersales.atpm.page_vehicle_master.index', [
            'key'     => $key,
            'title'   => $title,
            'table'   => $table,
            'rows'    => $rows->values(),
            'columns' => $columns,
            'filters' => $filters,
            'stats'   => [
                'total'      => $rows->count(),
                'active'     => $rows->where('is_wrs', true)->count(),
                'aftersales' => $rows->where('is_wrs_aftersales', true)->count(),
            ],
            'lastSync' => $this->lastInventorySync(),
        ]);
    }

    /** Waktu Sync Inventory (WRS Sales) terakhir yang berhasil, untuk info sumber data. */
    private function lastInventorySync(): ?string
    {
        if (!Schema::hasTable('tr_sync_wrs_log')) {
            return null;
        }

        $at = DB::table('tr_sync_wrs_log')->where('job_code', 'inventory')
            ->whereIn('status', ['SUCCESS', 'PARTIAL'])->where('trigger_type', '!=', 'dry-run')
            ->max('finished_at');

        return $at ? \Carbon\Carbon::parse($at)->translatedFormat('d M Y, H:i') : null;
    }
}
