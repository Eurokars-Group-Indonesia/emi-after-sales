<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Master UIO (tbluio). Idempotent: kd_uio yang sudah ada dilewati (data tidak ditimpa),
 * supaya `php artisan db:seed` bisa dijalankan ulang tanpa error duplicate key.
 */
class UioSeeder extends Seeder
{
    /** [kd_uio, deskripsi, overall, nilai] */
    private const ROWS = [
        ['1styears',      '1st Years',       false, 1],
        ['2ndyears',      '2nd Years',       false, 2],
        ['3rdyears',      '3rd Years',       false, 3],
        ['4thyears',      '4th Years',       false, 4],
        ['5thyears',      '5th Years',       false, 5],
        ['6thyears',      '6th Years',       false, 6],
        ['7thyears',      '7th Years',       false, 7],
        ['overall3years', 'Overall 3 years', true,  3],
        ['overall7years', 'Overall 7 years', true,  7],
    ];

    public function run(): void
    {
        foreach (self::ROWS as [$kd, $deskripsi, $overall, $nilai]) {
            DB::table('tbluio')->insertOrIgnore([
                'kd_uio'    => $kd,
                'deskripsi' => $deskripsi,
                'overall'   => $overall,
                'nilai'     => $nilai,
                'is_active' => true,
            ]);
        }
    }
}
