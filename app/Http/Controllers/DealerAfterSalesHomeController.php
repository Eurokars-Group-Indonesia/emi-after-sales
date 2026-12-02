<?php

namespace App\Http\Controllers;

use App\Services\Afsel\AfselHomeStatsService;

/**
 * Home After Sales Dealer (semua role). Semua angka hanya untuk dealer user yang login (session user.kd_dealer).
 */
class DealerAfterSalesHomeController
{
    public function index(AfselHomeStatsService $stats)
    {
        $kdDealer = (string) session('user.kd_dealer');
        $can = [
            'service'  => afsel_can('service-data.view'),
            'customer' => afsel_can('customer-data.view'),
            'personel' => afsel_can('personel.view'),
        ];

        return view('aftersales.dealer.page_home.home', [
            'can'   => $can,
            'stats' => $kdDealer !== '' && in_array(true, $can, true) ? $stats->dealer($kdDealer) : null,
        ]);
    }
}
