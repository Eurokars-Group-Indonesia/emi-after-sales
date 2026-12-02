<?php

namespace App\Http\Controllers;

use App\Services\Afsel\AfselHomeStatsService;

/**
 * Home After Sales ATPM (semua role).
 * Ringkasan service hanya untuk role yang boleh melihat data service; status sync per job sesuai permission sync.
 */
class AfterSalesAtpmHomeController
{
    public function index(AfselHomeStatsService $stats)
    {
        $can = [
            'service'           => afsel_can('service-dashboard.view') || afsel_can('service-history.view'),
            'service_dashboard' => afsel_can('service-dashboard.view'),
        ];

        return view('aftersales.atpm.page_home.V_home', [
            'can'   => $can,
            'stats' => $can['service'] ? $stats->atpm() : null,
            'sync'  => $stats->syncStatus([
                'wrs_inventory' => afsel_can('sync-wrs.view'),
                'wrs_faktur'    => afsel_can('sync-wrs.view'),
                'msi'           => afsel_can('sync-msi.view'),
                'initial'       => afsel_can('sync-initial-aftersales.view'),
            ]),
        ]);
    }
}
